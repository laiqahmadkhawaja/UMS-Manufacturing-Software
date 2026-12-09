<?php
/**
 * Audit Trail Logging
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/session.php';

function log_audit($module, $action, $record_id = null, $details = null) {
    try {
        $db = get_db_connection();
        $user_id = $_SESSION['user']['id'] ?? null;
        $company_id = $_SESSION['user']['company_id'] ?? 1;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $agent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

        if (is_array($details) || is_object($details)) {
            $details = json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $stmt = $db->prepare("
            INSERT INTO audit_logs (company_id, user_id, module, action, record_id, details, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$company_id, $user_id, $module, $action, (string)$record_id, $details, $ip, $agent]);
    } catch (Exception $e) {
        error_log("Audit log failed: " . $e->getMessage());
    }
}

function audit_log($action, $details = null, $module = 'general', $record_id = null) {
    log_audit($module, $action, $record_id, $details);
}
