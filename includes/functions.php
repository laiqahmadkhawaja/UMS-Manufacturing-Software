<?php
/**
 * Global Utility Functions
 */

function e($string) {
    return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
}

function format_currency($amount, $symbol = null) {
    if ($symbol === null) {
        $symbol = $_SESSION['user']['currency_symbol'] ?? 'Rs';
    }
    return $symbol . ' ' . number_format((float)$amount, 2);
}

function format_qty($qty, $decimals = 2) {
    return number_format((float)$qty, $decimals);
}

function format_date($date_str, $include_time = false) {
    if (empty($date_str)) return '-';
    $time = strtotime($date_str);
    if (!$time) return '-';
    return date($include_time ? 'd M Y, h:i A' : 'd M Y', $time);
}

function json_response($success, $message, $data = [], $http_code = 200) {
    http_response_code($http_code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => (bool)$success,
        'message' => $message,
        'data'    => $data
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function get_flash() {
    $flash = [];
    if (!empty($_SESSION['flash_success'])) {
        $flash[] = ['type' => 'success', 'message' => $_SESSION['flash_success']];
        unset($_SESSION['flash_success']);
    }
    if (!empty($_SESSION['flash_error'])) {
        $flash[] = ['type' => 'error', 'message' => $_SESSION['flash_error']];
        unset($_SESSION['flash_error']);
    }
    if (!empty($_SESSION['flash_info'])) {
        $flash[] = ['type' => 'info', 'message' => $_SESSION['flash_info']];
        unset($_SESSION['flash_info']);
    }
    return $flash;
}

function set_flash($type, $message) {
    $_SESSION['flash_' . $type] = $message;
}


function slugify($text, $divider = '_') {
    $text = preg_replace('~[^\pL\d]+~u', $divider, $text);
    $text = trim($text, $divider);
    $text = preg_replace('~-+~', $divider, $text);
    return strtolower($text ?: 'n_a');
}
