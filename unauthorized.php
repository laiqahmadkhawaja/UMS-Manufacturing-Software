<?php
$page_title = 'Access Denied';
require_once __DIR__ . '/includes/header.php';
?>

<div class="card" style="max-width: 600px; margin: 3rem auto; text-align: center; padding: 2.5rem 1.5rem;">
  <div style="font-size: 3rem; margin-bottom: 1rem;">🚫</div>
  <h2 style="font-size: 1.5rem; font-weight: 700; color: var(--danger); margin-bottom: 0.5rem;">Access Denied</h2>
  <p style="color: var(--text-muted); margin-bottom: 1.5rem; font-size: 0.9rem;">
    You do not possess the required role permissions to perform this operation or view this module
    <?php if (!empty($_GET['module'])): ?>
      (<code><?= e($_GET['module']) ?>.<?= e($_GET['action'] ?? 'view') ?></code>)
    <?php endif; ?>.
  </p>
  <div style="display:flex; justify-content:center; gap:0.75rem;">
    <a href="<?= APP_URL ?>/dashboard.php" class="btn btn-primary">Return to Dashboard</a>
    <a href="<?= APP_URL ?>/logout.php" class="btn btn-secondary">Log In with Different Account</a>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
