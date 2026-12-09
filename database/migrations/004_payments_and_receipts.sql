-- ============================================================================
-- Migration: Payments & Receipts (Supplier Payments and Customer Collections)
-- File: database/migrations/004_payments_and_receipts.sql
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Create payments table
CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `voucher_no` VARCHAR(100) NOT NULL,
  `payment_type` ENUM('payment', 'receipt') NOT NULL COMMENT 'payment = Supplier Outflow, receipt = Customer Inflow',
  `party_id` INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(18, 2) NOT NULL,
  `payment_method` ENUM('cash', 'bank_transfer', 'cheque', 'online', 'other') NOT NULL DEFAULT 'bank_transfer',
  `reference_no` VARCHAR(100) DEFAULT NULL COMMENT 'Cheque #, Transaction ID, UTR #',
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

-- 2. Seed Document Sequences for all registered companies
INSERT IGNORE INTO `document_sequences` (`company_id`, `doc_type`, `prefix`, `next_number`, `padding`)
SELECT c.id, 'payment_voucher', 'PV-', 1001, 5 FROM `companies` c;

INSERT IGNORE INTO `document_sequences` (`company_id`, `doc_type`, `prefix`, `next_number`, `padding`)
SELECT c.id, 'receipt_voucher', 'RV-', 1001, 5 FROM `companies` c;

-- 3. Register Permissions
INSERT IGNORE INTO `permissions` (`module`, `action`, `description`) VALUES
('payments', 'view', 'View payment vouchers and receipts'),
('payments', 'create', 'Record payments and receipts'),
('payments', 'delete', 'Cancel or delete payment vouchers');

-- 4. Grant Permissions to Administrator Roles (super_admin, company_admin, accountant, cashier)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.role_slug IN ('super_admin', 'company_admin', 'accountant', 'cashier')
  AND p.module = 'payments';

SET FOREIGN_KEY_CHECKS = 1;
