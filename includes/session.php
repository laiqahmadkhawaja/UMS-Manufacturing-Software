<?php
/**
 * Session Security Handler
 */

require_once __DIR__ . '/../config/app.php';

if (!ob_get_level()) {
    ob_start();
}

if (session_status() === PHP_SESSION_NONE) {
    // Unique session name to prevent collision with other applications on localhost
    session_name('UMS_ERP_SESS');

    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite', 'Lax');

    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', 1);
    }

    session_start();
}

// Regenerate session periodically to prevent fixation
if (!isset($_SESSION['CREATED'])) {
    $_SESSION['CREATED'] = time();
} elseif (time() - $_SESSION['CREATED'] > 1800) { // 30 minutes
    session_regenerate_id(true);
    $_SESSION['CREATED'] = time();
}

require_once __DIR__ . '/csrf.php';
