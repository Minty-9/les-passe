<?php
$counts = ['ok' => 0, 'invalid' => 0, 'duplicate' => 0, 'over_cap' => 0];
$okRows = [];
foreach ($rows as $r) {
    $counts[$r['status']]++;
    if ($r['status'] === 'ok') {
        $okRows[] = ['name' => $r['name'], 'unit' => $r['unit'], 'phone' => $r['phone'], 'email' => $r['email']];
    }
}
$badge = [
    'ok'        => ['badge-active',    'Ready'],
    'invalid'   => ['badge-cancelled', 'Invalid'],
    'duplicate' => ['badge-warn',      'Duplicate'],
    'over_cap'  => ['badge-expired',   'Over limit'],
];
$slotsLeft  = max(0, (int) $usage['cap'] - (int) $usage['used']);
$estateName = current_estate_name();
?>
<?php ob_start(); ?>

<a href="<?= APP_URL ?>/admin/residents" class="btn btn-outline btn-sm" style="margin-bottom:14px;">← Back to residents</a>
<h1 class="page-title">Import residents</h1>
<p class="page-sub"><?= $slotsLeft ?> of <?= (int) $usage['cap'] ?> resident slots free</p>

<?php if (!empty($error)): ?>
<div class="flash flash-error"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($stage === 'upload'): ?>

<div class="card" style="max-width:560px;">
  <form method="POST" action="<?= APP_URL ?>/admin/import" enctype="multipart/form-data">
    <input type="hidden" name="step" value="preview" />
    <div class="form-group">
      <label for="csv">CSV file</label>
      <input type="file" id="csv" name="csv" class="form-input" accept=".csv,.txt,text/csv" required />
    </div>
    <p style="font-size:12px;color:var(--muted);margin-bottom:14px;">
      Columns: <strong>name, unit, phone, email</strong> (a phone or an email is enough). Format the phone column as text in Excel so the leading 0 is kept. Up to 300 rows per file. You see a preview before anything is saved.
    </p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
      <button type="submit" class="btn btn-green">Preview →</button>
      <a class="btn btn-outline" download="residents-template.csv"
         href="data:text/csv;charset=utf-8,name%2Cunit%2Cphone%2Cemail%0AAdaeze%20Okafor%2CB12%2C08012345678%2C%0A">Download template</a>
    </div>
  </form>
</div>

<?php elseif ($stage === 'preview'): ?>

<div class="stat-grid">
  <div class="stat-card"><div class="stat-num" style="color:var(--greent);"><?= $counts['ok'] ?></div><div class="stat-label">Ready to add</div></div>
  <div class="stat-card"><div class="stat-num"><?= $counts['invalid'] ?></div><div class="stat-label">Invalid</div></div>
  <div class="stat-card"><div class="stat-num"><?= $counts['duplicate'] ?></div><div class="stat-label">Duplicates</div></div>
  <div class="stat-card"><div class="stat-num"><?= $counts['over_cap'] ?></div><div class="stat-label">Over limit</div></div>
</div>

<?php if ($counts['over_cap'] > 0): ?>
<div class="flash flash-warn">Only <?= $slotsLeft ?> slots are free, so the rows marked "Over limit" will be skipped. Email hello@lespasse.ng to upgrade your plan.</div>
<?php endif; ?>

<div class="card">
  <div style="overflow-x:auto;">
    <table class="tbl">
      <thead>
        <tr><th>#</th><th>Name</th><th>Unit</th><th class="hide-mobile">Phone</th><th class="hide-mobile">Email</th><th>Status</th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td style="color:var(--muted);"><?= (int) $r['line'] ?></td>
          <td><?= e($r['name'] !== '' ? $r['name'] : '—') ?></td>
          <td><?= e($r['unit'] !== '' ? $r['unit'] : '—') ?></td>
          <td class="hide-mobile" style="color:var(--muted);"><?= e($r['phone'] !== '' ? $r['phone'] : ($r['raw_phone'] !== '' ? $r['raw_phone'] : '—')) ?></td>
          <td class="hide-mobile" style="color:var(--muted);"><?= e($r['email'] !== '' ? $r['email'] : '—') ?></td>
          <td>
            <span class="badge <?= $badge[$r['status']][0] ?>"><?= $badge[$r['status']][1] ?></span>
            <?php if ($r['reason'] !== ''): ?><div style="font-size:11px;color:var(--muted);margin-top:3px;"><?= e($r['reason']) ?></div><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<form method="POST" action="<?= APP_URL ?>/admin/import" style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;" onsubmit="var b=this.querySelector('button');setTimeout(function(){b.disabled=true;},0);">
  <input type="hidden" name="step" value="confirm" />
  <input type="hidden" name="rows" value="<?= e(json_encode($okRows, JSON_INVALID_UTF8_SUBSTITUTE)) ?>" />
  <?php if ($okRows): ?>
  <button type="submit" class="btn btn-green">Add <?= count($okRows) ?> resident<?= count($okRows) === 1 ? '' : 's' ?></button>
  <?php endif; ?>
  <a href="<?= APP_URL ?>/admin/import" class="btn btn-outline"><?= $okRows ? 'Start over' : 'Try another file' ?></a>
</form>

<?php else: ?>

<div class="flash flash-success">
  Added <?= count($results) ?> resident<?= count($results) === 1 ? '' : 's' ?><?= $failed ? ' · ' . count($failed) . ' skipped' : '' ?>.
  Temporary passwords are shown once on this page. Send them now or download the file before you leave.
</div>

<?php if ($results): ?>
<div class="card">
  <div style="overflow-x:auto;">
    <table class="tbl">
      <thead>
        <tr><th>Name</th><th>Unit</th><th>Sign-in</th><th>Password</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($results as $r):
          $login = $r['phone'] !== '' ? $r['phone'] : $r['email'];
          $msg   = "Hi {$r['name']}, your Les Passe account for {$estateName} is ready.\n\n"
                 . "Sign in: " . APP_URL . "/auth/login\n"
                 . "Login: {$login}\n"
                 . "Temporary password: {$r['password']}\n\n"
                 . "Please change your password after signing in.";
          if ($r['phone'] !== '') {
              $link  = 'https://wa.me/234' . substr($r['phone'], 1) . '?text=' . rawurlencode($msg);
              $label = 'WhatsApp';
              $blank = ' target="_blank" rel="noopener"';
          } else {
              $link  = 'mailto:' . $r['email'] . '?subject=' . rawurlencode('Your Les Passe account') . '&body=' . rawurlencode($msg);
              $label = 'Email';
              $blank = '';
          }
        ?>
        <tr>
          <td><?= e($r['name']) ?></td>
          <td><?= e($r['unit']) ?></td>
          <td style="color:var(--muted);"><?= e($login) ?></td>
          <td style="font-family:monospace;"><?= e($r['password']) ?></td>
          <td><a href="<?= e($link) ?>"<?= $blank ?> class="btn btn-outline btn-sm"><?= $label ?></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;">
  <button type="button" id="dl" class="btn btn-outline">Download credentials (CSV)</button>
  <a href="<?= APP_URL ?>/admin/residents" class="btn btn-green">Done</a>
</div>
<?php endif; ?>

<?php if ($failed): ?>
<div class="card" style="margin-top:16px;">
  <div style="font-size:13px;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:12px;">Skipped</div>
  <?php foreach ($failed as $r): ?>
  <div style="font-size:13px;margin-bottom:6px;"><?= e($r['name'] !== '' ? $r['name'] : '(no name)') ?> <span style="color:var(--muted);">— <?= e($r['reason']) ?></span></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($results): ?>
<script>
  const creds = <?= json_encode($results, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  document.getElementById('dl').addEventListener('click', () => {
    const q = v => '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"';
    const lines = ['Name,Unit,Phone,Email,Temporary password'];
    creds.forEach(r => lines.push([r.name, r.unit, r.phone, r.email, r.password].map(q).join(',')));
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/csv' }));
    a.download = 'new-residents-credentials.csv';
    a.click();
  });
</script>
<?php endif; ?>

<?php endif; ?>

<?php
$content   = ob_get_clean();
$pageTitle = 'Import Residents';
require_once 'views/layouts/base.php';
?>
