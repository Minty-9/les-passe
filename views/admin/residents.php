<?php
$userModel = new User();
$estateId  = current_estate_id();
$residents = $userModel->allResidents($estateId);
$guards    = $userModel->allByRole($estateId, 'guard');
$error     = null;
$usage     = (new Estate())->residentUsage($estateId);
$pending   = $userModel->pending($estateId);
$estate    = (new Estate())->find($estateId);

// Handle add user (resident or guard)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $name     = trim($_POST['name']  ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $unit     = trim($_POST['unit']  ?? '');
    $phoneRaw = trim($_POST['phone'] ?? '');
    $role     = trim($_POST['role']  ?? 'resident');
    $role     = in_array($role, ['resident', 'guard']) ? $role : 'resident';
    $phone    = $phoneRaw !== '' ? User::normalizePhone($phoneRaw) : null;

    if (!$name || ($role === 'resident' && !$unit)) {
        $error = $role === 'resident'
            ? 'Please fill in name and unit.'
            : 'Please fill in the name.';
    } elseif ($email === '' && $phoneRaw === '') {
        $error = 'Enter an email or a phone number (they sign in with either).';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email.';
    } elseif ($phoneRaw !== '' && $phone === null) {
        $error = 'That phone number does not look right. Use 11 digits, e.g. 08012345678.';
    } elseif ($role === 'resident' && $usage['used'] >= $usage['cap']) {
        $error = 'Your estate has reached its limit of ' . $usage['cap'] . ' residents. Email hello@lespasse.ng to upgrade your plan.';
    } elseif ($email !== '' && $userModel->findByEmail($email)) {
        $error = 'A user with this email already exists.';
    } elseif ($phone !== null && $userModel->findByPhone($phone)) {
        $error = 'A user with this phone number already exists.';
    } else {
        $tempPassword = User::tempPassword();
        try {
            $created = $userModel->create([
                'estate_id' => $estateId,
                'name'      => $name,
                'email'     => $email !== '' ? $email : null,
                'phone'     => $phone,
                'password'  => password_hash($tempPassword, PASSWORD_BCRYPT),
                'role'      => $role,
                'unit'      => $role === 'resident' ? $unit : null,
            ]);
        } catch (Throwable $ex) {
            error_log('Add user failed: ' . $ex->getMessage());
            $created = false;
        }
        if ($created) {
            $label   = $role === 'guard' ? 'Guard' : 'Resident';
            $signIn  = $phone ?? $email;
            set_flash('success', "{$label} added. Sign-in: {$signIn} / temporary password: {$tempPassword} (share it securely).");
            redirect(APP_URL . '/admin/residents');
        } else {
            $error = 'Something went wrong. Please try again.';
        }
    }
}
?>
<?php ob_start(); ?>

<div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:8px;">
  <div>
    <a href="<?= APP_URL ?>/admin" class="btn btn-outline btn-sm" style="margin-bottom:14px;">← Back to dashboard</a>
    <h1 class="page-title">Manage residents & guards</h1>
    <p class="page-sub"><?= (int) $usage['used'] ?> of <?= (int) $usage['cap'] ?> resident slots used &nbsp;·&nbsp; <?= count($guards) ?> guards</p>
  </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
    <a href="<?= APP_URL ?>/admin/import" class="btn btn-outline">Import CSV</a>
    <button onclick="document.getElementById('add-form').style.display='block';this.style.display='none';" id="add-btn" class="btn btn-green">
      + Add user
    </button>
  </div>
</div>

<?php if (!empty($error)): ?>
<div class="flash flash-error"><?= e($error) ?></div>
<?php endif; ?>

<!-- ADD USER FORM (hidden by default) -->
<div id="add-form" class="card" style="display:none;margin-bottom:20px;">
  <div style="font-size:13px;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:16px;">Add new user</div>
  <form method="POST" action="<?= APP_URL ?>/admin/residents">
    <input type="hidden" name="action" value="add" />

    <div class="form-group">
      <label>Account type</label>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:4px;">
        <label style="cursor:pointer;">
          <input type="radio" name="role" value="resident" checked style="display:none;" class="role-radio" />
          <div class="role-option" data-role="resident" style="background:var(--bg3);border:1px solid var(--green);border-radius:var(--r);padding:12px;text-align:center;transition:all 0.2s;">
            <div style="font-weight:500;color:var(--greent);">Resident</div>
            <div style="font-size:11px;color:var(--muted);margin-top:2px;">Generates visitor passes</div>
          </div>
        </label>
        <label style="cursor:pointer;">
          <input type="radio" name="role" value="guard" style="display:none;" class="role-radio" />
          <div class="role-option" data-role="guard" style="background:var(--bg3);border:1px solid rgba(255,255,255,0.09);border-radius:var(--r);padding:12px;text-align:center;transition:all 0.2s;">
            <div style="font-weight:500;">Guard</div>
            <div style="font-size:11px;color:var(--muted);margin-top:2px;">Verifies passes at gate</div>
          </div>
        </label>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
      <div class="form-group">
        <label>Full name</label>
        <input type="text" name="name" class="form-input" placeholder="e.g. Chioma Eze" required />
      </div>
      <div class="form-group" id="unit-field">
        <label>Unit / House no.</label>
        <input type="text" name="unit" class="form-input" placeholder="e.g. D7" />
      </div>
      <div class="form-group">
        <label>Email <span style="color:var(--muted);font-size:11px;">(optional if you add a phone)</span></label>
        <input type="email" name="email" class="form-input" placeholder="user@email.com" />
      </div>
      <div class="form-group">
        <label>Phone <span style="color:var(--muted);font-size:11px;">(optional if you add an email)</span></label>
        <input type="tel" name="phone" class="form-input" placeholder="080XXXXXXXX" />
      </div>
    </div>
    <div style="display:flex;gap:10px;margin-top:8px;">
      <button type="submit" class="btn btn-green">Add user</button>
      <button type="button" onclick="document.getElementById('add-form').style.display='none';document.getElementById('add-btn').style.display='inline-flex';" class="btn btn-outline">Cancel</button>
    </div>
  </form>
</div>

<!-- SIGN-UP CODE -->
<?php $inviteCode = $estate['invite_code'] ?? null; ?>
<div class="card" style="margin-bottom:16px;">
  <div style="font-size:13px;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:12px;">Resident sign-up code</div>
  <?php if ($inviteCode):
    $shown    = substr($inviteCode, 0, 4) . '-' . substr($inviteCode, 4);
    $joinLink = APP_URL . '/auth/register?code=' . $inviteCode;
    $joinMsg  = "Join " . current_estate_name() . " on Les Passe to generate visitor passes.\n\nRegister here: " . $joinLink . "\nSign-up code: " . $shown . "\n\nYour estate admin will approve your account.";
  ?>
  <div style="font-family:monospace;font-size:26px;font-weight:700;letter-spacing:0.12em;margin-bottom:6px;"><?= e($shown) ?></div>
  <p style="font-size:13px;color:var(--muted);margin-bottom:14px;">Share this with residents. They register themselves and you approve each one.</p>
  <div style="display:flex;gap:10px;flex-wrap:wrap;">
    <a href="https://wa.me/?text=<?= rawurlencode($joinMsg) ?>" target="_blank" rel="noopener" class="btn btn-green btn-sm">Share on WhatsApp</a>
    <form method="POST" action="<?= APP_URL ?>/admin/invite" onsubmit="return confirm('Make a new code? The current one will stop working.')">
      <input type="hidden" name="do" value="generate" />
      <button type="submit" class="btn btn-outline btn-sm">New code</button>
    </form>
    <form method="POST" action="<?= APP_URL ?>/admin/invite" onsubmit="return confirm('Turn off resident sign-up?')">
      <input type="hidden" name="do" value="off" />
      <button type="submit" class="btn btn-danger btn-sm">Turn off</button>
    </form>
  </div>
  <?php else: ?>
  <p style="font-size:13px;color:var(--muted);margin-bottom:14px;">Resident sign-up is off. Turn it on to give residents a code so they can request their own accounts.</p>
  <form method="POST" action="<?= APP_URL ?>/admin/invite">
    <input type="hidden" name="do" value="generate" />
    <button type="submit" class="btn btn-green btn-sm">Turn on and create code</button>
  </form>
  <?php endif; ?>
</div>

<!-- WAITING FOR APPROVAL -->
<?php if ($pending): ?>
<div class="card" style="margin-bottom:16px;border-color:rgba(240,136,62,0.35);">
  <div style="font-size:13px;font-weight:500;color:var(--warn);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:12px;">Waiting for approval (<?= count($pending) ?>)</div>
  <div style="overflow-x:auto;">
    <table class="tbl">
      <thead><tr><th>Name</th><th>Unit</th><th class="hide-mobile">Contact</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($pending as $p): ?>
        <tr>
          <td><?= e($p['name']) ?></td>
          <td><?= e($p['unit'] ?? '—') ?></td>
          <td class="hide-mobile" style="color:var(--muted);"><?= e($p['phone'] ?? $p['email'] ?? '—') ?></td>
          <td style="white-space:nowrap;">
            <form method="POST" action="<?= APP_URL ?>/admin/approve" style="display:inline;">
              <input type="hidden" name="user_id" value="<?= (int) $p['id'] ?>" />
              <button type="submit" class="btn btn-green btn-sm">Approve</button>
            </form>
            <form method="POST" action="<?= APP_URL ?>/admin/reject" style="display:inline;" onsubmit="return confirm('Remove this request?')">
              <input type="hidden" name="user_id" value="<?= (int) $p['id'] ?>" />
              <button type="submit" class="btn btn-danger btn-sm">Reject</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- RESIDENTS TABLE -->
<div class="card" style="margin-bottom:16px;">
  <div style="font-size:13px;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:16px;">Residents</div>
  <?php if (empty($residents)): ?>
  <div class="empty"><div class="empty-icon">👥</div>No residents added yet.</div>
  <?php else: ?>
  <div style="overflow-x:auto;">
    <table class="tbl">
      <thead>
        <tr><th>Name</th><th>Unit</th><th class="hide-mobile">Email</th><th class="hide-mobile">Phone</th><th>Status</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($residents as $r): ?>
        <tr>
          <td><?= e($r['name']) ?></td>
          <td><?= e($r['unit'] ?? '—') ?></td>
          <td class="hide-mobile" style="color:var(--muted);"><?= e($r['email'] ?? '—') ?></td>
          <td class="hide-mobile" style="color:var(--muted);"><?= e($r['phone'] ?? '—') ?></td>
          <td><?= $r['status'] === 'active' ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-cancelled">Suspended</span>' ?></td>
          <td>
            <form method="POST" action="<?= APP_URL ?>/admin/suspend" style="display:inline;" onsubmit="return confirm('<?= $r['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> <?= e($r['name']) ?>?')">
              <input type="hidden" name="user_id" value="<?= $r['id'] ?>" />
              <input type="hidden" name="new_status" value="<?= $r['status'] === 'active' ? 'suspended' : 'active' ?>" />
              <button type="submit" class="btn btn-sm <?= $r['status'] === 'active' ? 'btn-danger' : 'btn-outline' ?>"><?= $r['status'] === 'active' ? 'Suspend' : 'Reactivate' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- GUARDS TABLE -->
<div class="card">
  <div style="font-size:13px;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:16px;">Guards</div>
  <?php if (empty($guards)): ?>
  <div class="empty"><div class="empty-icon">🛡️</div>No guards added yet.</div>
  <?php else: ?>
  <div style="overflow-x:auto;">
    <table class="tbl">
      <thead>
        <tr><th>Name</th><th class="hide-mobile">Email</th><th class="hide-mobile">Phone</th><th>Status</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($guards as $g): ?>
        <tr>
          <td><?= e($g['name']) ?></td>
          <td class="hide-mobile" style="color:var(--muted);"><?= e($g['email'] ?? '—') ?></td>
          <td class="hide-mobile" style="color:var(--muted);"><?= e($g['phone'] ?? '—') ?></td>
          <td><?= $g['status'] === 'active' ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-cancelled">Suspended</span>' ?></td>
          <td>
             <form method="POST" action="<?= APP_URL ?>/admin/reset" style="display:inline;" onsubmit="return confirm('Reset the password for this user?')">
              <input type="hidden" name="user_id" value="<?= $r['id'] ?>" />
              <button type="submit" class="btn btn-sm btn-outline">Reset password</button>
            </form>
            <form method="POST" action="<?= APP_URL ?>/admin/suspend" style="display:inline;" onsubmit="return confirm('<?= $g['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> <?= e($g['name']) ?>?')">
              <input type="hidden" name="user_id" value="<?= $g['id'] ?>" />
              <input type="hidden" name="new_status" value="<?= $g['status'] === 'active' ? 'suspended' : 'active' ?>" />
              <button type="submit" class="btn btn-sm <?= $g['status'] === 'active' ? 'btn-danger' : 'btn-outline' ?>"><?= $g['status'] === 'active' ? 'Suspend' : 'Reactivate' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<script>
  document.querySelectorAll('.role-radio').forEach(radio => {
    radio.addEventListener('change', () => {
      document.querySelectorAll('.role-option').forEach(opt => {
        opt.style.borderColor = 'rgba(255,255,255,0.09)';
        opt.querySelector('div').style.color = 'var(--text)';
      });
      const sel = radio.nextElementSibling;
      sel.style.borderColor = 'var(--green)';
      sel.querySelector('div').style.color = 'var(--greent)';

      // Hide unit field for guards
      document.getElementById('unit-field').style.display = radio.value === 'guard' ? 'none' : 'block';
      document.querySelector('[name="unit"]').required = radio.value !== 'guard';
    });
  });
</script>

<?php
$content   = ob_get_clean();
$pageTitle = 'Manage Users';
require_once 'views/layouts/base.php';
?>
