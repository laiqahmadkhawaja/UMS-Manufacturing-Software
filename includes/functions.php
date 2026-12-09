<?php
/**
 * Global Utility Functions
 */

require_once __DIR__ . '/../config/app.php';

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

function redirect($url) {
    if (ob_get_level()) {
        ob_clean();
    }
    header("Location: " . $url);
    exit;
}

function slugify($text, $divider = '_') {
    $text = preg_replace('~[^\pL\d]+~u', $divider, $text);
    $text = trim($text, $divider);
    $text = preg_replace('~-+~', $divider, $text);
    return strtolower($text ?: 'n_a');
}

/**
 * Synchronize and recalculate counterparty running balance from all transactions
 */
function sync_party_balance($party_id, $company_id = null) {
    $db = get_db_connection();
    if (!$company_id && function_exists('current_company_id')) {
        $company_id = current_company_id();
    }
    if (!$company_id) $company_id = 1;

    $pStmt = $db->prepare("SELECT opening_balance FROM parties WHERE id = ? AND company_id = ?");
    $pStmt->execute([$party_id, $company_id]);
    $party = $pStmt->fetch();
    if (!$party) return false;

    $opening = (float)$party['opening_balance'];

    // Total Purchases (credits to supplier)
    $poStmt = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM purchase_orders WHERE company_id = ? AND supplier_id = ? AND status != 'cancelled'");
    $poStmt->execute([$company_id, $party_id]);
    $total_purchases = (float)$poStmt->fetchColumn();

    // Total Sales Orders (debits to customer)
    $soStmt = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM sales_orders WHERE company_id = ? AND customer_id = ? AND status != 'cancelled'");
    $soStmt->execute([$company_id, $party_id]);
    $total_sales = (float)$soStmt->fetchColumn();

    // Total Payments to Supplier (debit to party ledger, reduces payable)
    $pmtStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE company_id = ? AND party_id = ? AND payment_type = 'payment'");
    $pmtStmt->execute([$company_id, $party_id]);
    $total_payments = (float)$pmtStmt->fetchColumn();

    // Total Receipts from Customer (credit to party ledger, reduces receivable)
    $recStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE company_id = ? AND party_id = ? AND payment_type = 'receipt'");
    $recStmt->execute([$company_id, $party_id]);
    $total_receipts = (float)$recStmt->fetchColumn();

    // Net balance = opening + debits (sales + payments) - credits (purchases + receipts)
    $current_balance = $opening + ($total_sales + $total_payments) - ($total_purchases + $total_receipts);

    $upd = $db->prepare("UPDATE parties SET current_balance = ?, updated_at = NOW() WHERE id = ? AND company_id = ?");
    $upd->execute([$current_balance, $party_id, $company_id]);

    return $current_balance;
}
