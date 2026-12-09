<?php
/**
 * CSRF Protection
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    $token = csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf_token($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals((string)$_SESSION['csrf_token'], (string)$token);
}

function get_csrf_token_from_request() {
    if (!empty($_POST['csrf_token'])) return trim($_POST['csrf_token']);
    if (!empty($_GET['csrf_token'])) return trim($_GET['csrf_token']);
    if (!empty($_REQUEST['csrf_token'])) return trim($_REQUEST['csrf_token']);
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) return trim($_SERVER['HTTP_X_CSRF_TOKEN']);
    if (!empty($_SERVER['HTTP_X_XSRF_TOKEN'])) return trim($_SERVER['HTTP_X_XSRF_TOKEN']);

    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        foreach (['X-CSRF-TOKEN', 'X-CSRF-Token', 'x-csrf-token', 'X-XSRF-TOKEN'] as $h) {
            if (!empty($headers[$h])) return trim($headers[$h]);
        }
    }

    return '';
}

function validate_csrf_request() {
    $token = get_csrf_token_from_request();

    if (!verify_csrf_token($token)) {
        $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($is_ajax) {
            if (function_exists('json_response')) {
                json_response(false, 'Security token expired or CSRF verification failed. Please refresh the page.', [], 403);
            } else {
                header('Content-Type: application/json; charset=utf-8', true, 403);
                echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh.'], JSON_UNESCAPED_SLASHES);
                exit;
            }
        } else {
            // Friendly redirect with flash message instead of raw die()
            if (function_exists('set_flash')) {
                set_flash('error', 'Security token expired or invalid request. Please try again.');
            } else {
                $_SESSION['flash_error'] = 'Security token expired or invalid request. Please try again.';
            }

            // Determine safe redirect target
            $target = '';
            if (!empty($_SERVER['HTTP_REFERER'])) {
                $parsed = parse_url($_SERVER['HTTP_REFERER']);
                $target = $parsed['path'] ?? '';
                if (!empty($parsed['query'])) {
                    parse_str($parsed['query'], $queryParams);
                    unset($queryParams['csrf_token'], $queryParams['delete_id']);
                    if (!empty($queryParams)) {
                        $target .= '?' . http_build_query($queryParams);
                    }
                }
            }

            if (empty($target)) {
                $target = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
            }

            if (empty($target) && defined('APP_URL')) {
                $target = APP_URL . '/dashboard.php';
            }

            if (function_exists('redirect')) {
                redirect($target);
            } else {
                header("Location: " . $target);
                exit;
            }
        }
    }
}

function validate_csrf() {
    validate_csrf_request();
}
