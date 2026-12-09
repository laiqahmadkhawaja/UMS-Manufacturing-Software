<?php
/**
 * Shared Header Layout
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/functions.php';

$current_user = current_user();
$page_title = $page_title ?? 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($page_title) ?> - <?= e(APP_SHORT_NAME) ?></title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>">
  <script>window.APP_URL = "<?= APP_URL ?>";</script>
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<div class="app-layout">
  <?php include __DIR__ . '/sidebar.php'; ?>
  <div class="app-main">
    <?php include __DIR__ . '/navbar.php'; ?>
    <main class="app-content">
      <?php foreach (get_flash() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>">
          <span><?= e($flash['message']) ?></span>
          <button type="button" style="background:none;border:none;cursor:pointer;font-size:1.1rem;" onclick="this.parentElement.remove()">×</button>
        </div>
      <?php endforeach; ?>
