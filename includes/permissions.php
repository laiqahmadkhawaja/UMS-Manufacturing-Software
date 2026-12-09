<?php
/**
 * Permission Validation Helper
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

function has_permission($module, $action) {
    if (!is_logged_in()) {
        return false;
    }

    $user = current_user();
    if (($user['role_slug'] ?? '') === 'super_admin') {
        return true;
    }

    $perms = $user['permissions'] ?? [];
    if (!isset($perms[$module]) || !is_array($perms[$module])) {
        return false;
    }

    return in_array($action, $perms[$module], true);
}

function require_permission($module, $action) {
    require_auth();
    if (!has_permission($module, $action)) {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            if (ob_get_level()) ob_clean();
            header('Content-Type: application/json', true, 403);
            echo json_encode(['success' => false, 'message' => "Access denied. Missing permission: {$module}.{$action}"]);
            exit;
        }

        redirect(APP_URL . "/unauthorized.php?module=" . urlencode($module) . "&action=" . urlencode($action));
    }
}
