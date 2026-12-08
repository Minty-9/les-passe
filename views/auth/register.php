<?php
$error  = null;
$done   = null;
$codeIn = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['invite_code'] ?? $_GET['code'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name'] ?? '');
    $unit     = trim($_POST['unit'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phoneRaw = trim($_POST['phone'] ?? '');
    $phone    = $phoneRaw !== '' ? User::normalizePhone($phoneRaw) : null;
    $pw       = trim($_POST['password'] ?? '');
    $pw2      = trim($_POST['password2'] ?? '');

    // Light throttle on wrong codes (per browser session)
    if (($_SESSION['reg_fail_at'] ?? 0) < time() - 900) {
        $_SESSION['reg_fails'] = 0;
    }

    $estateModel = new Estate();
    $userModel   = new User();
    $estate      = $codeIn !== '' ? $estateModel->findByInviteCode($codeIn) : null;

    if (($_SESSION['reg_fails'] ?? 0) >= 8) {
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } elseif (!$estate) {
        $_SESSION['reg_fails']   = ($_SESSION['reg_fails'] ?? 0) + 1;
        $_SESSION['reg_fail_at'] = time();
        $error = 'That sign-up code is not valid. Check it with your estate admin.';
    } elseif (!in_array($estate['status'], ['active', 'soft_paused'], true)) {
        $error = 'This estate is not accepting sign-ups right now.';
    } elseif ($name === '' || $unit === '') {
        $error = 'Please enter your name and unit or house number.';
    } elseif (mb_strlen($name) > 120 || mb_strlen($unit) > 40 || strlen($email) > 160) {
        $error = 'Your name, unit or email is too long.';
    } elseif ($email === '' && $phoneRaw === '') {
        $error = 'Enter a phone number or an email (you will sign in with it).';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email.';
    } elseif ($phoneRaw !== '' && $phone === null) {
        $error = 'That phone number does not look right. Use 11 digits, e.g. 08012345678.';
    } elseif (strlen($pw) < 8) {
        $error = 'Choose a password of at least 8 characters.';
    } elseif ($pw !== $pw2) {
        $error = 'The passwords do not match.';
    } elseif ($userModel->countPending((int) $estate['id']) >= 50) {
        $error = 'This estate has too many waiting requests. Ask your estate admin to clear them.';
    } elseif (($email !== '' && $userModel->findByEmail($email)) || ($phone !== null && $userModel->findByPhone($phone))) {
        $error = 'An account with that email or phone already exists. Try signing in.';
    } else {
        try {
            $ok = $userModel->create([
                'estate_id' => (int) $estate['id'],
                'name'      => $name,
                'email'     => $email !== '' ? $email : null,
                'phone'     => $phone,
                'password'  => password_hash($pw, PASSWORD_DEFAULT),
                'role'      => 'resident',
                'unit'      => $unit,
                'status'    => 'pending',
            ]);
        } catch (Throwable $ex) {
            error_log('Register failed: ' . $ex->getMessage());
            $ok = false;
        }
        if ($ok) {
            $done = ['estate' => $estate['name'], 'login' => $phone ?? $email];
        } else {
            $error = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Join your estate — Les Passe</title>
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet" />
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --bg: #0d1117; --bg2: #161b22; --bg3: #1c2330;
      --border: rgba(48,220,128,0.10); --green: #30dc80;
      --greend: #22c55e; --greent: #4ade80;
      --muted: #8b949e; --text: #e6edf3; --danger: #f85149;
      --r: 10px; --rl: 16px;
    }
    body {
      background: var(--bg); color: var(--text);
      font-family: 'DM Sans', sans-serif; font-size: 15px;
      line-height: 1.65; -webkit-font-smoothing: antialiased;
      min-height: 100vh; display: flex; flex-direction: column;
      align-items: center; justify-content: center; padding: 24px;
    }
    body::before {
      content:''; position:fixed; inset:0; pointer-events:none;
      background-image: linear-gradient(rgba(48,220,128,0.03) 1px,transparent 1px),
        linear-gradient(90deg,rgba(48,220,128,0.03) 1px,transparent 1px);
      background-size:48px 48px;
      -webkit-mask-image:radial-gradient(ellipse 80% 80% at 50% 0%,black 30%,transparent 100%);
      mask-image:radial-gradient(ellipse 80% 80% at 50% 0%,black 30%,transparent 100%);
    }
    .brand { font-family:'Syne',sans-serif; font-size:22px; font-weight:800; color:var(--greent); letter-spacing:-0.01em; margin-bottom:4px; text-align:center; }
    .brand-sub { font-size:13px; color:var(--muted); margin-bottom:24px; text-align:center; }
    .box { background:var(--bg2); border:1px solid var(--border); border-radius:var(--rl); padding:32px; width:100%; max-width:420px; position:relative; z-index:1; }
    .box-title { font-family:'Syne',sans-serif; font-size:20px; font-weight:700; margin-bottom:4px; }
    .box-sub { font-size:13px; color:var(--muted); margin-bottom:22px; }
    .form-group { margin-bottom:14px; }
    .form-group label { display:block; font-size:12px; color:var(--muted); margin-bottom:5px; }
    .form-input { width:100%; background:var(--bg3); border:1px solid rgba(255,255,255,0.09); border-radius:var(--r); color:var(--text); font-family:'DM Sans',sans-serif; font-size:14px; padding:10px 13px; outline:none; transition:border-color 0.2s; }
    .form-input:focus { border-color:rgba(74,222,128,0.4); }
    .code-input { font-family:monospace; letter-spacing:0.14em; text-transform:uppercase; font-size:16px; }
    .btn-green { width:100%; background:var(--green); color:#0d1117; font-family:'DM Sans',sans-serif; font-size:14px; font-weight:600; padding:11px; border-radius:var(--r); border:none; cursor:pointer; transition:background 0.2s,transform 0.15s; margin-top:4px; }
    .btn-green:hover { background:var(--greend); transform:translateY(-1px); }
    .error { background:rgba(248,81,73,0.10); border:1px solid rgba(248,81,73,0.25); color:var(--danger); font-size:13px; padding:10px 14px; border-radius:var(--r); margin-bottom:18px; }
    .ok { text-align:center; }
    .ok .icon { font-size:44px; margin-bottom:12px; }
    .ok p { font-size:14px; color:var(--muted); margin-bottom:10px; }
    .back-link { text-align:center; font-size:13px; color:var(--muted); margin-top:16px; position:relative; z-index:1; }
    .back-link a { color:var(--greent); text-decoration:none; }
    .back-link a:hover { text-decoration:underline; }
  </style>
</head>
<body>
  <div class="brand">Les Passe</div>
  <div class="brand-sub">Estate visitor access system</div>

  <div class="box">
  <?php if ($done): ?>
    <div class="ok">
      <div class="icon">✅</div>
      <h1 class="box-title">Request sent</h1>
      <p>Your admin at <strong><?= e($done['estate']) ?></strong> needs to approve your account first.</p>
      <p>Once approved, sign in with <strong><?= e($done['login']) ?></strong> and the password you just chose.</p>
    </div>
  <?php else: ?>
    <h1 class="box-title">Join your estate</h1>
    <p class="box-sub">Use the sign-up code your estate admin gave you.</p>

    <?php if (!empty($error)): ?>
    <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= APP_URL ?>/auth/register">
      <div class="form-group">
        <label for="invite_code">Sign-up code</label>
        <input type="text" id="invite_code" name="invite_code" class="form-input code-input"
               value="<?= e($codeIn) ?>" placeholder="ABCD-EFGH" autocapitalize="characters" autocomplete="off" required />
      </div>
      <div class="form-group">
        <label for="name">Full name</label>
        <input type="text" id="name" name="name" class="form-input" value="<?= e($_POST['name'] ?? '') ?>" required />
      </div>
      <div class="form-group">
        <label for="unit">Unit / house number</label>
        <input type="text" id="unit" name="unit" class="form-input" value="<?= e($_POST['unit'] ?? '') ?>" placeholder="e.g. D7" required />
      </div>
      <div class="form-group">
        <label for="phone">Phone number</label>
        <input type="tel" id="phone" name="phone" class="form-input" value="<?= e($_POST['phone'] ?? '') ?>" placeholder="080XXXXXXXX" />
      </div>
      <div class="form-group">
        <label for="email">Email <span style="font-size:11px;">(optional if you gave a phone)</span></label>
        <input type="email" id="email" name="email" class="form-input" value="<?= e($_POST['email'] ?? '') ?>" />
      </div>
      <div class="form-group">
        <label for="password">Choose a password</label>
        <input type="password" id="password" name="password" class="form-input" minlength="8" autocomplete="new-password" required />
      </div>
      <div class="form-group">
        <label for="password2">Confirm password</label>
        <input type="password" id="password2" name="password2" class="form-input" minlength="8" autocomplete="new-password" required />
      </div>
      <button type="submit" class="btn-green">Request access →</button>
    </form>
  <?php endif; ?>
  </div>

  <div class="back-link">
    Already have an account? <a href="<?= APP_URL ?>/auth/login">Sign in</a>
    <br />
    Estate manager? <a href="https://wa.me/2349052369958?text=Hi%2C%20I%27d%20like%20to%20set%20up%20Les%20Passe%20for%20my%20estate." target="_blank" rel="noopener">WhatsApp us</a>
    or <a href="mailto:hello@lespasse.ng?subject=Les Passe Estate Enquiry">email hello@lespasse.ng</a>
  </div>
</body>
</html>
