<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    header("Location: " . APP_URL . "/dashboard.php");
} else {
    header("Location: " . APP_URL . "/login.php");
}
exit;
