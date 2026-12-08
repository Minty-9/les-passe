<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login    = trim($_POST['login']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $error    = null;

    if (!$login || !$password) {
        $error = 'Please fill in all fields.';
    } else {
        $userModel = new User();
        $user      = $userModel->findByLogin($login);
        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Incorrect email/phone or password.';
        } elseif ($user['status'] === 'pending') {
            $error = 'Your account is waiting for approval from your estate admin.';
        } elseif ($user['status'] === 'suspended') {
            $error = 'Your account has been suspended. Contact your estate admin.';
        } elseif (($user['estate_status'] ?? 'active') === 'suspended') {
            $error = 'This estate\'s access is currently paused. Contact your estate admin.';
        } else {
            login_user($user);
            redirect_by_role();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Sign in — Les Passe</title>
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
    .brand-sub { font-size:13px; color:var(--muted); margin-bottom:28px; text-align:center; }
    .box { background:var(--bg2); border:1px solid var(--border); border-radius:var(--rl); padding:32px; width:100%; max-width:400px; position:relative; z-index:1; }
    .box-title { font-family:'Syne',sans-serif; font-size:20px; font-weight:700; margin-bottom:4px; }
    .box-sub { font-size:13px; color:var(--muted); margin-bottom:22px; }
    .form-group { margin-bottom:15px; }
    .form-group label { display:block; font-size:12px; color:var(--muted); margin-bottom:5px; }
    .form-input { width:100%; background:var(--bg3); border:1px solid rgba(255,255,255,0.09); border-radius:var(--r); color:var(--text); font-family:'DM Sans',sans-serif; font-size:14px; padding:10px 13px; outline:none; transition:border-color 0.2s; }
    .form-input:focus { border-color:rgba(74,222,128,0.4); }
    .btn-green { width:100%; background:var(--green); color:#0d1117; font-family:'DM Sans',sans-serif; font-size:14px; font-weight:600; padding:11px; border-radius:var(--r); border:none; cursor:pointer; transition:background 0.2s,transform 0.15s; margin-top:4px; }
    .btn-green:hover { background:var(--greend); transform:translateY(-1px); }
    .error { background:rgba(248,81,73,0.10); border:1px solid rgba(248,81,73,0.25); color:var(--danger); font-size:13px; padding:10px 14px; border-radius:var(--r); margin-bottom:18px; }
    .divider { border:none; border-top:1px solid var(--border); margin:20px 0; }
    .register-link { text-align:center; font-size:13px; color:var(--muted); margin-top:16px; position:relative; z-index:1; }
    .register-link a { color:var(--greent); text-decoration:none; }
    .register-link a:hover { text-decoration:underline; }
  </style>
</head>
<body>
  <div class="brand">Les Passe</div>
  <div class="brand-sub">Estate visitor access system</div>

  <div class="box">
    <h1 class="box-title">Welcome back</h1>
    <p class="box-sub">Sign in to your account</p>

    <?php if (!empty($error)): ?>
    <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= APP_URL ?>/auth/login">
      <div class="form-group">
        <label for="login">Email or phone number</label>
        <input type="text" id="login" name="login" class="form-input"
               placeholder="you@estate.ng or 080XXXXXXXX"
               value="<?= htmlspecialchars($_POST['login'] ?? '') ?>"
               autocomplete="username" required autofocus />
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" class="form-input"
               placeholder="Your password" required />
      </div>
      <button type="submit" class="btn-green">Sign in →</button>
    </form>
  </div>

  <div class="register-link">
    New resident? <a href="<?= APP_URL ?>/auth/register">Create an account</a>
  </div>
</body>
</html>
