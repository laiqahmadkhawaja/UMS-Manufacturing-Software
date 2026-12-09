<?php
/**
 * Migration 003: Link Payroll Disbursements to Operational Expenses
 */

require_once __DIR__ . '/../../config/database.php';

try {
    $db = get_db_connection();

    // Check if expense_id column exists in payrolls
    $check = $db->query("
        SELECT COUNT(*) 
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
          AND TABLE_NAME = 'payrolls' 
          AND COLUMN_NAME = 'expense_id'
    ")->fetchColumn();

    if (!$check) {
        $db->exec("ALTER TABLE payrolls ADD COLUMN expense_id INT UNSIGNED NULL AFTER journal_entry_id");
        echo "Added column expense_id to payrolls.\n";
    }

    // Insert 'Salaries & Staff Wages' and 'Direct Factory Labour & Wages' categories for all companies
    $companies = $db->query("SELECT id FROM companies")->fetchAll(PDO::FETCH_COLUMN);
    $catStmt = $db->prepare("
        INSERT IGNORE INTO expense_categories (company_id, category_name)
        VALUES (?, ?)
    ");
    foreach ($companies as $cid) {
        $catStmt->execute([$cid, 'Salaries & Staff Wages']);
        $catStmt->execute([$cid, 'Direct Factory Labour & Wages']);
    }

    echo "Migration 003 executed successfully.\n";
} catch (Exception $e) {
    echo "Migration 003 error: " . $e->getMessage() . "\n";
}
