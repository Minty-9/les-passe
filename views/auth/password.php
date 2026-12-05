<?php
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // trim() matches login.php, which trims the password too
    $current = trim($_POST['current_password'] ?? '');
    $new     = trim($_POST['new_password'] ?? '');
    $confirm = trim($_POST['confirm_password'] ?? '');

    $userModel = new User();
    $me        = $userModel->findById(current_user_id());

    if (!$me || !password_verify($current, $me['password'])) {
        $error = 'Your current password is incorrect.';
    } elseif (strlen($new) < 8) {
        $error = 'New password must be at least 8 characters.';
    } elseif ($new !== $confirm) {
        $error = 'The new passwords do not match.';
    } elseif ($new === $current) {
        $error = 'Choose a password different from the current one.';
    } else {
        $userModel->setPassword(current_user_id(), password_hash($new, PASSWORD_DEFAULT), session_id());
        set_flash('success', 'Password changed. Your other devices have been signed out.');
        redirect_by_role();
    }
}
?>
<?php ob_start(); ?>

<div style="max-width:440px;">
  <a href="<?= APP_URL ?>" class="btn btn-outline btn-sm" style="margin-bottom:24px;">← Back</a>

  <h1 class="page-title">Change password</h1>
  <p class="page-sub">Use at least 8 characters. Your other devices will be signed out.</p>

  <?php if (!empty($error)): ?>
  <div class="flash flash-error"><?= e($error) ?></div>
  <?php endif; ?>

  <div class="card">
    <form method="POST" action="<?= APP_URL ?>/auth/password">
      <div class="form-group">
        <label for="current_password">Current password</label>
        <input type="password" id="current_password" name="current_password" class="form-input" required autofocus />
      </div>
      <div class="form-group">
        <label for="new_password">New password</label>
        <input type="password" id="new_password" name="new_password" class="form-input" minlength="8" required />
      </div>
      <div class="form-group">
        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" class="form-input" minlength="8" required />
      </div>
      <button type="submit" class="btn btn-green" style="width:100%;justify-content:center;">Update password</button>
    </form>
  </div>
</div>

<?php
$content   = ob_get_clean();
$pageTitle = 'Change Password';
require_once 'views/layouts/base.php';
?>
