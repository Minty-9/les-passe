<?php
$trialDefault = date('Y-m-d', strtotime('+45 days'));
$planCaps = [];
foreach (Estate::PLANS as $key => $p) {
    $planCaps[$key] = $p['cap'];
}
$today = date('Y-m-d');
?>
<?php ob_start(); ?>

<div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:8px;">
  <div>
    <a href="<?= APP_URL ?>/admin" class="btn btn-outline btn-sm" style="margin-bottom:14px;">← Back to dashboard</a>
    <h1 class="page-title">Estates</h1>
    <p class="page-sub"><?= count($estates) ?> estate<?= count($estates) === 1 ? '' : 's' ?> on Les Passe</p>
  </div>
  <button onclick="document.getElementById('add-form').style.display='block';this.style.display='none';" id="add-btn" class="btn btn-green">
    + New estate
  </button>
</div>

<!-- NEW ESTATE FORM (hidden by default) -->
<div id="add-form" class="card" style="display:none;margin-bottom:20px;">
  <div style="font-size:13px;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:16px;">New estate</div>
  <form method="POST" action="<?= APP_URL ?>/owner/create">

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
      <div class="form-group">
        <label>Estate name</label>
        <input type="text" name="estate_name" class="form-input" placeholder="e.g. Greenfield Estate" required />
      </div>
      <div class="form-group">
        <label>City</label>
        <input type="text" name="city" class="form-input" value="Lagos" />
      </div>
      <div class="form-group" style="grid-column:1/-1;">
        <label>Address</label>
        <input type="text" name="address" class="form-input" placeholder="Street, area" required />
      </div>
      <div class="form-group">
        <label>Plan</label>
        <select name="plan" id="plan" class="form-input">
          <?php foreach (Estate::PLANS as $key => $p): ?>
          <option value="<?= e($key) ?>"><?= e($p['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Resident cap <span style="font-size:11px;">(blank = plan default)</span></label>
        <input type="number" name="resident_cap" id="cap" class="form-input" min="1" placeholder="<?= (int) Estate::PLANS['starter']['cap'] ?>" />
      </div>
      <div class="form-group">
        <label>Log retention (days)</label>
        <input type="number" name="log_retention_days" class="form-input" min="1" value="90" />
      </div>
      <div class="form-group">
        <label>Trial ends <span style="font-size:11px;">(blank = no trial)</span></label>
        <input type="date" name="trial_ends_at" class="form-input" value="<?= e($trialDefault) ?>" />
      </div>
    </div>

    <hr />
    <div style="font-size:13px;font-weight:500;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:16px;">Estate admin</div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
      <div class="form-group">
        <label>Full name</label>
        <input type="text" name="admin_name" class="form-input" placeholder="e.g. Mr. Adebayo" required />
      </div>
      <div class="form-group">
        <label>Phone <span style="font-size:11px;">(optional)</span></label>
        <input type="tel" name="admin_phone" class="form-input" placeholder="080XXXXXXXX" />
      </div>
      <div class="form-group" style="grid-column:1/-1;">
        <label>Email (their login)</label>
        <input type="email" name="admin_email" class="form-input" placeholder="admin@email.com" required />
      </div>
    </div>
    <p style="font-size:12px;color:var(--muted);margin-bottom:12px;">A temporary password is generated and shown once after you create the estate.</p>

    <div style="display:flex;gap:10px;margin-top:8px;">
      <button type="submit" class="btn btn-green">Create estate</button>
      <button type="button" onclick="document.getElementById('add-form').style.display='none';document.getElementById('add-btn').style.display='inline-flex';" class="btn btn-outline">Cancel</button>
    </div>
  </form>
</div>

<!-- ESTATES TABLE -->
<div class="card">
  <?php if (empty($estates)): ?>
  <div class="empty"><div class="empty-icon">🏘️</div>No estates yet.</div>
  <?php else: ?>
  <div style="overflow-x:auto;">
    <table class="tbl">
      <thead>
        <tr>
          <th>Estate</th>
          <th>Plan</th>
          <th>Residents</th>
          <th class="hide-mobile">Guards</th>
          <th class="hide-mobile">Trial ends</th>
          <th>Status</th>
         <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($estates as $es):
          $planLabel = Estate::PLANS[$es['plan']]['label'] ?? ucfirst($es['plan']);
          $overCap   = (int) $es['residents'] > (int) $es['resident_cap'];
        ?>
        <tr>   
           <td>
            <?php if ($es['status'] === 'active'): ?>
              <span class="badge badge-active">Active</span>
            <?php elseif ($es['status'] === 'soft_paused'): ?>
              <span class="badge badge-warn">Soft paused</span>
            <?php else: ?>
              <span class="badge badge-cancelled">Suspended</span>
            <?php endif; ?>
            <?php if (!empty($es['paused_at'])): ?>
              <div style="font-size:11px;color:var(--muted);margin-top:4px;">
                since <?= e(date('j M Y', strtotime($es['paused_at']))) ?>
                <?php if (!empty($es['pause_notice_at'])): ?> · notice <?= e(date('j M Y', strtotime($es['pause_notice_at']))) ?><?php endif; ?>
              </div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ((int) $es['id'] !== current_estate_id()): ?>
            <details>
              <summary class="btn btn-outline btn-sm" style="cursor:pointer;">Pause / resume</summary>
              <form method="POST" action="<?= APP_URL ?>/owner/pause" style="margin-top:10px;min-width:210px;" onsubmit="return confirm('Apply this change?')">
                <input type="hidden" name="estate_id" value="<?= (int) $es['id'] ?>" />
                <div class="form-group">
                  <select name="mode" class="form-input">
                    <option value="soft">Soft pause (no new passes)</option>
                    <option value="full">Full pause (all locked out)</option>
                    <option value="resume">Resume</option>
                  </select>
                </div>
                <div class="form-group">
                  <label>Notice given on (not needed to resume)</label>
                  <input type="date" name="notice_date" class="form-input" />
                </div>
                <button type="submit" class="btn btn-green btn-sm">Apply</button>
              </form>
            </details>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<script>
  const planCaps = <?= json_encode($planCaps) ?>;
  document.getElementById('plan').addEventListener('change', function () {
    document.getElementById('cap').placeholder = planCaps[this.value] || '';
  });
</script>

<?php
$content   = ob_get_clean();
$pageTitle = 'Estates';
require_once 'views/layouts/base.php';
?>
