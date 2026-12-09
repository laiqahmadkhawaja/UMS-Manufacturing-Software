<?php
/**
 * Authentication Engine
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/audit.php';

function is_logged_in() {
    return !empty($_SESSION['user']) 
        && !empty($_SESSION['user']['id']) 
        && !empty($_SESSION['user']['role_slug']);
}

function current_user() {
    return $_SESSION['user'] ?? null;
}

function current_user_id() {
    return $_SESSION['user']['id'] ?? null;
}

function current_company_id() {
    return $_SESSION['user']['company_id'] ?? 1;
}

function require_auth() {
    if (!is_logged_in()) {
        $_SESSION['flash_error'] = "Your session has expired. Please log in.";
        redirect(APP_URL . "/login.php");
    }
}

function attempt_login($username, $password) {
    $db = get_db_connection();

    $stmt = $db->prepare("
        SELECT u.*, r.role_slug, r.role_name, c.company_name, c.company_code, c.currency_code, c.currency_symbol
        FROM users u
        JOIN roles r ON u.role_id = r.id
        JOIN companies c ON u.company_id = c.id
        WHERE (u.username = ? OR u.email = ?) AND u.status = 'active'
        LIMIT 1
    ");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        // Successful login
        session_regenerate_id(true);

        // Fetch user permissions
        $permStmt = $db->prepare("
            SELECT p.module, p.action
            FROM permissions p
            JOIN role_permissions rp ON p.id = rp.permission_id
            WHERE rp.role_id = ?
        ");
        $permStmt->execute([$user['role_id']]);
        $perms = [];
        while ($row = $permStmt->fetch()) {
            $perms[$row['module']][] = $row['action'];
        }

        $_SESSION['user'] = [
            'id'              => $user['id'],
            'username'        => $user['username'],
            'full_name'       => $user['full_name'],
            'email'           => $user['email'],
            'role_id'         => $user['role_id'],
            'role_slug'       => $user['role_slug'],
            'role_name'       => $user['role_name'],
            'company_id'      => $user['company_id'],
            'company_name'    => $user['company_name'],
            'company_code'    => $user['company_code'],
            'currency_code'   => $user['currency_code'],
            'currency_symbol' => $user['currency_symbol'],
            'branch_id'       => $user['branch_id'],
            'permissions'     => $perms
        ];

        // Update last login & reset failed attempts
        $updateStmt = $db->prepare("UPDATE users SET last_login_at = NOW(), failed_login_attempts = 0 WHERE id = ?");
        $updateStmt->execute([$user['id']]);

        log_audit('auth', 'login', $user['id'], 'User logged in successfully');
        return ['success' => true];
    } else {
        // Record failed attempt
        if ($user) {
            $db->prepare("UPDATE users SET failed_login_attempts = failed_login_attempts + 1 WHERE id = ?")->execute([$user['id']]);
        }
        log_audit('auth', 'login_failed', null, "Failed login attempt for user: {$username}");
        return ['success' => false, 'message' => 'Invalid username/email or password.'];
    }
}

function logout_user() {
    if (is_logged_in()) {
        log_audit('auth', 'logout', $_SESSION['user']['id'], 'User logged out');
    }
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}
