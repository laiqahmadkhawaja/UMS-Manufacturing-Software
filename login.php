<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header("Location: " . APP_URL . "/dashboard.php");
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Please enter your username/email and password.';
    } else {
        $result = attempt_login($username, $password);
        if ($result['success']) {
            header("Location: " . APP_URL . "/dashboard.php");
            exit;
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title>Login - <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css">
  <style>
    body {
      background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
    }
    .login-container {
      max-width: 420px;
      width: 100%;
    }
    .login-card {
      background: #ffffff;
      border-radius: var(--radius-lg);
      padding: 2.25rem 2rem;
      box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3), 0 10px 10px -5px rgba(0, 0, 0, 0.2);
    }
    .login-logo {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      margin-bottom: 0.5rem;
      font-size: 1.4rem;
      font-weight: 700;
      color: var(--primary);
    }
    .demo-credentials {
      background: #f1f5f9;
      border: 1px dashed #cbd5e1;
      padding: 0.75rem 1rem;
      border-radius: var(--radius-sm);
      font-size: 0.75rem;
      color: #475569;
      margin-top: 1.25rem;
    }
  </style>
</head>
<body>

<div class="login-container">
  <div class="login-card">
    <div class="login-logo">
      <span>⚙️</span> <?= e(APP_SHORT_NAME) ?>
    </div>
    <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 1.5rem;">
      Universal Manufacturing Management ERP
    </p>

    <?php if (!empty($error)): ?>
      <div class="alert alert-danger" style="margin-bottom: 1rem;">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="<?= APP_URL ?>/login.php">
      <?= csrf_field() ?>

      <div class="form-group">
        <label class="form-label" for="username">Username or Email</label>
        <input type="text" id="username" name="username" class="form-control" placeholder="admin" required autofocus>
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Password</label>
        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
      </div>

      <div style="margin-top: 1.5rem;">
        <button type="submit" class="btn btn-primary" style="width: 100%; height: 42px; font-weight: 600;">
          Sign In to Portal
        </button>
      </div>
    </form>

    <div class="demo-credentials">
      <strong>Default Admin Credentials:</strong><br>
      Username: <code>admin</code> &bull; Password: <code>Admin@123</code>
    </div>
  </div>
</div>

</body>
</html>
