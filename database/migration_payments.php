<?php
require_once __DIR__ . '/../config/database.php';

$db = get_db_connection();

// 1. Create payments table
$db->exec("
CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `voucher_no` VARCHAR(100) NOT NULL,
  `payment_type` ENUM('payment', 'receipt') NOT NULL,
  `party_id` INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(18, 2) NOT NULL,
  `payment_method` ENUM('cash', 'bank_transfer', 'cheque', 'online', 'other') NOT NULL DEFAULT 'bank_transfer',
  `reference_no` VARCHAR(100) DEFAULT NULL,
  `bank_name` VARCHAR(150) DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_pmt_company` (`company_id`),
  INDEX `idx_pmt_party` (`party_id`),
  INDEX `idx_pmt_type` (`payment_type`),
  INDEX `idx_pmt_date` (`payment_date`),
  CONSTRAINT `fk_pmt_party` FOREIGN KEY (`party_id`) REFERENCES `parties` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");
echo "1. Payments table created or verified.\n";

// 2. Insert document sequences if not existing
$companies = $db->query("SELECT id FROM companies")->fetchAll(PDO::FETCH_COLUMN);
if (empty($companies)) $companies = [1];

foreach ($companies as $cid) {
    // Payment voucher sequence
    $stmt = $db->prepare("SELECT id FROM document_sequences WHERE company_id = ? AND doc_type = 'payment_voucher'");
    $stmt->execute([$cid]);
    if (!$stmt->fetch()) {
        $ins = $db->prepare("INSERT INTO document_sequences (company_id, doc_type, prefix, next_number, padding) VALUES (?, 'payment_voucher', 'PV-', 1001, 5)");
        $ins->execute([$cid]);
        echo "Added sequence payment_voucher for company {$cid}.\n";
    }

    // Receipt voucher sequence
    $stmt = $db->prepare("SELECT id FROM document_sequences WHERE company_id = ? AND doc_type = 'receipt_voucher'");
    $stmt->execute([$cid]);
    if (!$stmt->fetch()) {
        $ins = $db->prepare("INSERT INTO document_sequences (company_id, doc_type, prefix, next_number, padding) VALUES (?, 'receipt_voucher', 'RV-', 1001, 5)");
        $ins->execute([$cid]);
        echo "Added sequence receipt_voucher for company {$cid}.\n";
    }
}

// 3. Insert permissions if not existing
$perms = [
    ['payments', 'view', 'View payment vouchers and receipts'],
    ['payments', 'create', 'Record payments and receipts'],
    ['payments', 'delete', 'Cancel or delete payment vouchers']
];

foreach ($perms as $p) {
    $chk = $db->prepare("SELECT id FROM permissions WHERE module = ? AND action = ?");
    $chk->execute([$p[0], $p[1]]);
    if (!$chk->fetch()) {
        $ins = $db->prepare("INSERT INTO permissions (module, action, description) VALUES (?, ?, ?)");
        $ins->execute([$p[0], $p[1], $p[2]]);
        echo "Added permission {$p[0]}.{$p[1]}.\n";
    }
}

echo "Migration finished successfully.\n";
