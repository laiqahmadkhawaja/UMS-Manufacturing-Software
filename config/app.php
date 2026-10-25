<?php
/**
 * Application Global Configuration
 */

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

define('APP_NAME', 'Universal Manufacturing ERP');
define('APP_SHORT_NAME', 'UMS ERP');
define('APP_VERSION', '1.0.0');

// Base URL calculation (automatic for local WAMP or server root)
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$root_path = preg_replace('#/(modules|ajax|database).*#i', '', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
define('APP_URL', rtrim($protocol . $host . $root_path, '/\\'));

// Session and Security Settings
define('SESSION_LIFETIME', 86400); // 24 hours
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 mins in seconds

// Timezone
date_default_timezone_set('Asia/Karachi');
