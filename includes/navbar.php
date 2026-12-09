<?php
/**
 * Shared Top Navigation Bar
 */
?>
<header class="app-header">
  <div class="header-left">
    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle Navigation">
      ☰
    </button>
    <div style="font-weight: 600; font-size: 0.95rem; color: var(--text-main);">
      <?= e($current_user['company_name'] ?? APP_NAME) ?>
    </div>
  </div>

  <div class="header-right">
    <div class="user-profile-badge">
      <div class="user-avatar">
        <?= strtoupper(substr($current_user['full_name'] ?? 'U', 0, 1)) ?>
      </div>
      <div class="user-details">
        <span class="user-name"><?= e($current_user['full_name'] ?? 'User') ?></span>
        <span class="user-role"><?= e($current_user['role_name'] ?? 'Role') ?></span>
      </div>
      <a href="<?= APP_URL ?>/change_password.php" class="btn btn-sm btn-secondary" title="Change Password" style="margin-left: 0.5rem; font-size: 0.75rem; padding: 0.25rem 0.6rem;">
        🔑 Password
      </a>
      <a href="<?= APP_URL ?>/logout.php" class="btn btn-sm btn-secondary" title="Logout" style="margin-left: 0.25rem; font-size: 0.75rem; padding: 0.25rem 0.6rem;">
        Logout
      </a>
    </div>
  </div>
</header>
