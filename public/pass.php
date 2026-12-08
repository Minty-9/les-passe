<?php
// Public visitor pass page: /p/{token}. No login needed.
// The unguessable token is the only key, so this page shows no resident name,
// unit or visitor phone, and it is never cached or indexed.
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = (string) ($publicToken ?? '');
$pass  = preg_match('/^[a-f0-9]{24}$/', $token) ? (new Pass())->findByToken($token) : null;

if (!$pass) {
    http_response_code(404);
}

$valid    = $pass && pass_is_valid($pass);
$expiring = $valid && pass_is_expiring($pass);
$state    = 'expired';
$gate     = null;

if ($pass) {
    if ($valid) {
        $state = $expiring ? 'expiring' : 'active';
    } elseif ($pass['status'] === 'used') {
        $state = 'used';
    } elseif ($pass['status'] === 'cancelled') {
        $state = 'cancelled';
    }
    $gate = !empty($pass['gate_phone']) ? User::normalizePhone($pass['gate_phone']) : null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex, nofollow" />
  <meta name="theme-color" content="#0d1117" />
  <title>Visitor pass — Les Passe</title>
  <link rel="icon" type="image/png" sizes="32x32" href="/public/assets/icons/favicon-32.png" />
  <link rel="apple-touch-icon" href="/public/assets/icons/apple-touch-icon.png" />
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet" />
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { background:#0d1117; color:#e6edf3; font-family:'DM Sans',sans-serif; font-size:15px; line-height:1.6; -webkit-font-smoothing:antialiased; min-height:100vh; display:flex; flex-direction:column; align-items:center; padding:20px 16px 32px; }
    .brand { font-family:'Syne',sans-serif; font-size:18px; font-weight:800; color:#4ade80; letter-spacing:-0.01em; margin:6px 0 16px; }
    .card { background:#fff; color:#111827; border-radius:20px; overflow:hidden; width:100%; max-width:420px; box-shadow:0 4px 24px rgba(0,0,0,0.3); }
    .head { background:#0d1117; padding:14px 20px; display:flex; justify-content:space-between; align-items:center; gap:10px; border-bottom:1px solid rgba(48,220,128,0.15); }
    .estate { font-family:'Syne',sans-serif; font-size:14px; font-weight:700; color:#4ade80; }
    .pid { font-family:monospace; font-size:11px; color:rgba(255,255,255,0.35); white-space:nowrap; }
    .body { padding:20px; }
    .pill { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; padding:5px 13px; border-radius:999px; margin-bottom:14px; }
    .pill-active    { background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; }
    .pill-expiring  { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
    .pill-used      { background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; }
    .pill-expired   { background:#f9fafb; color:#6b7280; border:1px solid #e5e7eb; }
    .pill-cancelled { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; }
    .dot { width:7px; height:7px; border-radius:50%; background:currentColor; }
    .label { font-size:10px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.1em; margin-bottom:3px; }
    .vname { font-size:20px; font-weight:600; margin-bottom:16px; word-break:break-word; }
    .code-block { background:#f8fafc; border:1.5px solid #e2e8f0; border-radius:14px; padding:18px; text-align:center; margin-bottom:12px; }
    .digits { font-family:monospace; font-size:38px; font-weight:700; letter-spacing:0.2em; margin:6px 0 14px; }
    .qr-wrap { display:inline-block; background:#fff; border:1.5px solid #e2e8f0; padding:8px; border-radius:10px; }
    .note { font-size:11px; color:#9ca3af; margin-top:8px; }
    .countdown { text-align:center; font-size:13px; color:#6b7280; margin-bottom:6px; }
    .countdown strong, .countdown span { font-family:monospace; color:#111827; }
    .countdown .warn { color:#d97706; }
    .invalid { background:#f9fafb; border:1.5px solid #e5e7eb; border-radius:14px; padding:18px; text-align:center; color:#6b7280; font-size:14px; margin-bottom:6px; }
    .gate { border-top:1px solid #f1f5f9; margin-top:16px; padding-top:14px; text-align:center; }
    .gbtn { display:inline-block; padding:9px 16px; border-radius:10px; border:1.5px solid #e2e8f0; color:#374151; font-size:13px; font-weight:500; text-decoration:none; margin:6px 4px 0; }
    .gbtn.wa { border-color:#25D366; color:#16a34a; }
    .foot { background:#f8fafc; border-top:1px solid #f1f5f9; padding:10px 20px; display:flex; justify-content:space-between; font-size:11px; color:#9ca3af; }
    .nf { text-align:center; padding:10px 0; }
    .nf h1 { font-family:'Syne',sans-serif; font-size:20px; margin-bottom:8px; }
    .nf p { color:#6b7280; font-size:14px; }
  </style>
</head>
<body>
  <div class="brand">Les Passe</div>

  <div class="card">
  <?php if (!$pass): ?>
    <div class="body nf">
      <h1>Pass not found</h1>
      <p>This pass link isn't valid. Ask your host to send it again.</p>
    </div>
  <?php else: ?>
    <div class="head">
      <div class="estate"><?= e($pass['estate_name']) ?></div>
      <div class="pid">PASS-<?= str_pad((string) $pass['id'], 4, '0', STR_PAD_LEFT) ?></div>
    </div>

    <div class="body">
      <?php if ($state === 'expiring'): ?>
        <span class="pill pill-expiring"><span class="dot"></span>Expiring in <?= e(time_remaining($pass['expires_at'])) ?></span>
      <?php elseif ($state === 'active'): ?>
        <span class="pill pill-active"><span class="dot"></span>Pass active</span>
      <?php elseif ($state === 'used'): ?>
        <span class="pill pill-used">Already used at the gate</span>
      <?php elseif ($state === 'cancelled'): ?>
        <span class="pill pill-cancelled">Cancelled</span>
      <?php else: ?>
        <span class="pill pill-expired">Expired</span>
      <?php endif; ?>

      <div class="label">Visitor</div>
      <div class="vname"><?= e($pass['visitor_name']) ?></div>

      <?php if ($valid): ?>
        <div class="code-block">
          <div class="label">Access code</div>
          <div class="digits"><?= e(format_code($pass['code'])) ?></div>
          <div class="qr-wrap"><?= qr_code_img($pass['code'], 200) ?></div>
          <div class="note">Security can scan this QR at the gate</div>
        </div>
        <div class="countdown">
          Valid until <strong><?= e(date('g:i A', strtotime($pass['expires_at']))) ?></strong>
          · expires in <span id="countdown" class="<?= $expiring ? 'warn' : '' ?>"><?= e(time_remaining($pass['expires_at'])) ?></span>
        </div>
      <?php else: ?>
        <div class="invalid">
          <?php if ($state === 'used'): ?>This pass has already been used at the gate.
          <?php elseif ($state === 'cancelled'): ?>This pass was cancelled by your host.
          <?php else: ?>This pass has expired. Ask your host for a new one.
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($gate): ?>
      <div class="gate">
        <div class="label">Need help at the gate?</div>
        <a href="tel:<?= e($gate) ?>" class="gbtn">Call the gate</a>
        <a href="https://wa.me/234<?= e(substr($gate, 1)) ?>" target="_blank" rel="noopener" class="gbtn wa">WhatsApp</a>
      </div>
      <?php endif; ?>
    </div>

    <div class="foot"><span>lespasse.ng</span><span>Show this to security at the gate</span></div>
  <?php endif; ?>
  </div>

<?php if ($valid): ?>
<script>
  (function () {
    var expiresAt = <?= (int) strtotime($pass['expires_at']) ?> * 1000;
    var el = document.getElementById('countdown');
    function tick() {
      var diff = Math.floor((expiresAt - Date.now()) / 1000);
      if (diff <= 0) { location.reload(); return; }
      var h = Math.floor(diff / 3600), m = Math.floor((diff % 3600) / 60), s = diff % 60;
      el.textContent = h > 0 ? h + 'h ' + m + 'm' : (m > 0 ? m + 'm ' + s + 's' : s + 's');
      if (diff < 900) el.className = 'warn';
    }
    tick();
    setInterval(tick, 1000);
  })();
</script>
<?php endif; ?>
</body>
</html>
