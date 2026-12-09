<?php
$page_title = 'Change Password';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/audit.php';

require_auth();

$db = get_db_connection();
$user_id = current_user_id();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $current_password = $_POST['current_password'] ?? '';
    $new_password     = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($current_password)) {
        $errors[] = "Current Password is required.";
    }
    if (empty($new_password)) {
        $errors[] = "New Password is required.";
    } elseif (strlen($new_password) < 6) {
        $errors[] = "New Password must be at least 6 characters long.";
    }
    if ($new_password !== $confirm_password) {
        $errors[] = "New Password and Confirm Password do not match.";
    }

    if (empty($errors)) {
        // Fetch current user from DB
        $stmt = $db->prepare("SELECT id, password_hash, status FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active') {
            $errors[] = "Your account is not active or could not be found.";
        } elseif (!password_verify($current_password, $user['password_hash'])) {
            $errors[] = "The current password you entered is incorrect.";
        } elseif (password_verify($new_password, $user['password_hash'])) {
            $errors[] = "New password must be different from your current password.";
        } else {
            // Update password
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $upd = $db->prepare("UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$new_hash, $user_id]);

            log_audit('auth', 'password_change', $user_id, 'User changed own password successfully');
            set_flash('success', "Your password has been changed successfully.");
            redirect(APP_URL . "/change_password.php");
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Change Password</h1>
    <p class="page-subtitle">Update your personal account login credentials securely</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/dashboard.php" class="btn btn-secondary">
      <span>⬅ Back to Dashboard</span>
    </a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul style="margin:0; padding-left:1.25rem;">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="card" style="max-width: 540px; margin: 1.5rem auto;">
  <div class="card-header">
    <h3 class="card-title">🔒 Password Security</h3>
  </div>
  <form method="POST">
    <?= csrf_field() ?>
    <div class="card-body">
      <div class="form-group" style="margin-bottom: 1.25rem;">
        <label class="form-label" for="current_password">Current Password *</label>
        <input type="password" name="current_password" id="current_password" class="form-control" required autocomplete="current-password" placeholder="Enter your current password">
      </div>

      <div class="form-group" style="margin-bottom: 1.25rem;">
        <label class="form-label" for="new_password">New Password *</label>
        <input type="password" name="new_password" id="new_password" class="form-control" required minlength="6" autocomplete="new-password" placeholder="Minimum 6 characters">
        <small class="form-text" style="color:var(--text-muted);">Use a strong combination of letters, numbers, and symbols.</small>
      </div>

      <div class="form-group">
        <label class="form-label" for="confirm_password">Confirm New Password *</label>
        <input type="password" name="confirm_password" id="confirm_password" class="form-control" required minlength="6" autocomplete="new-password" placeholder="Re-type your new password">
      </div>
    </div>
    <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.75rem;">
      <a href="<?= APP_URL ?>/dashboard.php" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary">
        💾 Update Password
      </button>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
