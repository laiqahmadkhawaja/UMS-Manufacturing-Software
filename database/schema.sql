-- Universal Manufacturing Management ERP System
-- Database Schema (MySQL with InnoDB)

SET FOREIGN_KEY_CHECKS = 0;

-- 1. COMPANIES & ACCESS
CREATE TABLE IF NOT EXISTS `companies` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_code` VARCHAR(50) NOT NULL UNIQUE,
  `company_name` VARCHAR(255) NOT NULL,
  `logo_url` VARCHAR(255) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `website` VARCHAR(100) DEFAULT NULL,
  `tax_number` VARCHAR(100) DEFAULT NULL,
  `country` VARCHAR(100) DEFAULT 'Pakistan',
  `time_zone` VARCHAR(100) DEFAULT 'Asia/Karachi',
  `currency_code` VARCHAR(10) DEFAULT 'PKR',
  `currency_symbol` VARCHAR(10) DEFAULT 'Rs',
  `costing_method` ENUM('FIFO', 'WAC') DEFAULT 'FIFO',
  `allow_negative_stock` TINYINT(1) DEFAULT 0,
  `industry_profile` VARCHAR(100) DEFAULT 'general',
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `branches` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `branch_code` VARCHAR(50) NOT NULL,
  `branch_name` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `is_head_office` TINYINT(1) DEFAULT 0,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_company_branch` (`company_id`, `branch_code`),
  CONSTRAINT `fk_branch_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `factories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `factory_code` VARCHAR(50) NOT NULL,
  `factory_name` VARCHAR(255) NOT NULL,
  `address` TEXT DEFAULT NULL,
  `manager_name` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_company_factory` (`company_id`, `factory_code`),
  CONSTRAINT `fk_factory_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_factory_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `warehouses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `factory_id` INT UNSIGNED DEFAULT NULL,
  `warehouse_code` VARCHAR(50) NOT NULL,
  `warehouse_name` VARCHAR(255) NOT NULL,
  `warehouse_type` ENUM('raw_material', 'wip', 'finished_goods', 'quarantine', 'scrap', 'subcontractor', 'general') DEFAULT 'general',
  `address` TEXT DEFAULT NULL,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_company_warehouse` (`company_id`, `warehouse_code`),
  CONSTRAINT `fk_warehouse_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `warehouse_locations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `location_code` VARCHAR(50) NOT NULL,
  `aisle` VARCHAR(50) DEFAULT NULL,
  `rack` VARCHAR(50) DEFAULT NULL,
  `shelf` VARCHAR(50) DEFAULT NULL,
  `bin` VARCHAR(50) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_wh_location` (`warehouse_id`, `location_code`),
  CONSTRAINT `fk_location_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. USERS, ROLES & PERMISSIONS
CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED DEFAULT NULL,
  `role_name` VARCHAR(100) NOT NULL,
  `role_slug` VARCHAR(100) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `is_system` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_company_role` (`company_id`, `role_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `module` VARCHAR(100) NOT NULL,
  `action` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  UNIQUE KEY `uk_perm` (`module`, `action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `role_id` INT UNSIGNED NOT NULL,
  `username` VARCHAR(100) NOT NULL UNIQUE,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('active', 'inactive', 'locked') DEFAULT 'active',
  `failed_login_attempts` INT UNSIGNED DEFAULT 0,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_user_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. AUDIT & ACTIVITY LOGS
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `module` VARCHAR(100) NOT NULL,
  `action` VARCHAR(100) NOT NULL,
  `record_id` VARCHAR(100) DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(50) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_audit_module` (`module`),
  INDEX `idx_audit_company` (`company_id`),
  INDEX `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. UNITS & CATEGORIES
CREATE TABLE IF NOT EXISTS `units` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `unit_name` VARCHAR(100) NOT NULL,
  `unit_symbol` VARCHAR(50) NOT NULL,
  `unit_type` ENUM('count', 'weight', 'volume', 'length', 'area') DEFAULT 'count',
  `is_base_unit` TINYINT(1) DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_comp_unit` (`company_id`, `unit_symbol`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `unit_conversions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `from_unit_id` INT UNSIGNED NOT NULL,
  `to_unit_id` INT UNSIGNED NOT NULL,
  `conversion_factor` DECIMAL(18, 6) NOT NULL,
  UNIQUE KEY `uk_comp_conversion` (`company_id`, `from_unit_id`, `to_unit_id`),
  CONSTRAINT `fk_uc_from` FOREIGN KEY (`from_unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_uc_to` FOREIGN KEY (`to_unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `item_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED DEFAULT NULL,
  `category_name` VARCHAR(150) NOT NULL,
  `category_code` VARCHAR(50) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_comp_cat` (`company_id`, `category_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. UNIVERSAL ITEM MASTER
CREATE TABLE IF NOT EXISTS `items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `item_code` VARCHAR(100) NOT NULL,
  `item_name` VARCHAR(255) NOT NULL,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `item_type` ENUM('raw_material', 'consumable', 'packaging', 'semi_finished', 'finished_good', 'spare_part', 'tool', 'by_product', 'scrap', 'service') NOT NULL,
  `base_unit_id` INT UNSIGNED NOT NULL,
  `purchase_unit_id` INT UNSIGNED DEFAULT NULL,
  `consumption_unit_id` INT UNSIGNED DEFAULT NULL,
  `barcode` VARCHAR(100) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `standard_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `last_purchase_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `selling_price` DECIMAL(18, 4) DEFAULT 0.0000,
  `min_stock` DECIMAL(18, 4) DEFAULT 0.0000,
  `max_stock` DECIMAL(18, 4) DEFAULT 0.0000,
  `reorder_level` DECIMAL(18, 4) DEFAULT 0.0000,
  `default_warehouse_id` INT UNSIGNED DEFAULT NULL,
  `track_batch` TINYINT(1) DEFAULT 0,
  `track_expiry` TINYINT(1) DEFAULT 0,
  `track_serial` TINYINT(1) DEFAULT 0,
  `image_url` VARCHAR(255) DEFAULT NULL,
  `custom_attributes` JSON DEFAULT NULL,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_comp_item` (`company_id`, `item_code`),
  INDEX `idx_item_type` (`company_id`, `item_type`),
  CONSTRAINT `fk_item_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_unit` FOREIGN KEY (`base_unit_id`) REFERENCES `units` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. PARTIES (SUPPLIERS & CUSTOMERS)
CREATE TABLE IF NOT EXISTS `parties` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `party_code` VARCHAR(100) NOT NULL,
  `party_name` VARCHAR(255) NOT NULL,
  `party_type` ENUM('supplier', 'customer', 'subcontractor', 'both') NOT NULL,
  `contact_person` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `whatsapp` VARCHAR(50) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `tax_number` VARCHAR(100) DEFAULT NULL,
  `billing_address` TEXT DEFAULT NULL,
  `shipping_address` TEXT DEFAULT NULL,
  `credit_limit` DECIMAL(18, 2) DEFAULT 0.00,
  `credit_period_days` INT DEFAULT 0,
  `opening_balance` DECIMAL(18, 2) DEFAULT 0.00,
  `current_balance` DECIMAL(18, 2) DEFAULT 0.00,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_comp_party` (`company_id`, `party_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. INVENTORY LEDGER & STOCK MOVEMENTS
CREATE TABLE IF NOT EXISTS `stock_balances` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `physical_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `reserved_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `quarantine_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `avg_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `total_value` DECIMAL(18, 4) DEFAULT 0.0000,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_comp_wh_item` (`company_id`, `warehouse_id`, `item_id`),
  CONSTRAINT `fk_sb_wh` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sb_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `movement_number` VARCHAR(100) NOT NULL,
  `movement_date` DATETIME NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `movement_type` ENUM(
    'opening_stock', 'purchase_receipt', 'purchase_return',
    'material_issue', 'material_return', 'production_receipt',
    'sales_dispatch', 'sales_return', 'transfer_out', 'transfer_in',
    'adjustment_in', 'adjustment_out', 'scrap_receipt', 'scrap_disposal'
  ) NOT NULL,
  `reference_type` VARCHAR(100) NOT NULL,
  `reference_id` INT UNSIGNED DEFAULT NULL,
  `reference_number` VARCHAR(100) DEFAULT NULL,
  `batch_number` VARCHAR(100) DEFAULT NULL,
  `qty_in` DECIMAL(18, 4) DEFAULT 0.0000,
  `qty_out` DECIMAL(18, 4) DEFAULT 0.0000,
  `balance_after` DECIMAL(18, 4) DEFAULT 0.0000,
  `unit_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `total_value` DECIMAL(18, 4) DEFAULT 0.0000,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_sm_item` (`item_id`, `warehouse_id`),
  INDEX `idx_sm_date` (`company_id`, `movement_date`),
  CONSTRAINT `fk_sm_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_sm_wh` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. BILL OF MATERIALS (BOM)
CREATE TABLE IF NOT EXISTS `boms` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `bom_number` VARCHAR(100) NOT NULL,
  `output_item_id` INT UNSIGNED NOT NULL,
  `output_qty` DECIMAL(18, 4) DEFAULT 1.0000,
  `output_unit_id` INT UNSIGNED NOT NULL,
  `bom_version` VARCHAR(50) DEFAULT '1.0',
  `routing_instructions` TEXT DEFAULT NULL,
  `labour_cost_estimate` DECIMAL(18, 4) DEFAULT 0.0000,
  `machine_cost_estimate` DECIMAL(18, 4) DEFAULT 0.0000,
  `overhead_cost_estimate` DECIMAL(18, 4) DEFAULT 0.0000,
  `total_estimated_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `status` ENUM('draft', 'active', 'inactive', 'archived') DEFAULT 'active',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_bom_num` (`company_id`, `bom_number`),
  CONSTRAINT `fk_bom_item` FOREIGN KEY (`output_item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bom_components` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bom_id` INT UNSIGNED NOT NULL,
  `component_item_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(18, 4) NOT NULL,
  `unit_id` INT UNSIGNED NOT NULL,
  `wastage_percent` DECIMAL(8, 2) DEFAULT 0.00,
  `unit_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `subtotal_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `notes` VARCHAR(255) DEFAULT NULL,
  CONSTRAINT `fk_bc_bom` FOREIGN KEY (`bom_id`) REFERENCES `boms` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bc_item` FOREIGN KEY (`component_item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. PRODUCTION & MANUFACTURING ORDERS
CREATE TABLE IF NOT EXISTS `manufacturing_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `order_number` VARCHAR(100) NOT NULL,
  `product_item_id` INT UNSIGNED NOT NULL,
  `bom_id` INT UNSIGNED NOT NULL,
  `factory_id` INT UNSIGNED DEFAULT NULL,
  `target_warehouse_id` INT UNSIGNED NOT NULL,
  `planned_qty` DECIMAL(18, 4) NOT NULL,
  `produced_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `rejected_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `scrap_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `planned_start_date` DATE NOT NULL,
  `planned_end_date` DATE NOT NULL,
  `actual_start_date` DATE DEFAULT NULL,
  `actual_end_date` DATE DEFAULT NULL,
  `priority` ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
  `status` ENUM('draft', 'approved', 'in_progress', 'partially_completed', 'completed', 'cancelled') DEFAULT 'draft',
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_mo_num` (`company_id`, `order_number`),
  CONSTRAINT `fk_mo_item` FOREIGN KEY (`product_item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_mo_bom` FOREIGN KEY (`bom_id`) REFERENCES `boms` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `material_issues` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `issue_number` VARCHAR(100) NOT NULL,
  `manufacturing_order_id` INT UNSIGNED NOT NULL,
  `source_warehouse_id` INT UNSIGNED NOT NULL,
  `issue_date` DATETIME NOT NULL,
  `status` ENUM('draft', 'posted', 'cancelled') DEFAULT 'posted',
  `total_issue_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `notes` TEXT DEFAULT NULL,
  `issued_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_issue_num` (`company_id`, `issue_number`),
  CONSTRAINT `fk_mi_mo` FOREIGN KEY (`manufacturing_order_id`) REFERENCES `manufacturing_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `material_issue_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `material_issue_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `required_qty` DECIMAL(18, 4) NOT NULL,
  `issued_qty` DECIMAL(18, 4) NOT NULL,
  `unit_cost` DECIMAL(18, 4) NOT NULL,
  `total_cost` DECIMAL(18, 4) NOT NULL,
  CONSTRAINT `fk_mii_issue` FOREIGN KEY (`material_issue_id`) REFERENCES `material_issues` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mii_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `production_entries` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `entry_number` VARCHAR(100) NOT NULL,
  `manufacturing_order_id` INT UNSIGNED NOT NULL,
  `entry_date` DATETIME NOT NULL,
  `good_qty` DECIMAL(18, 4) NOT NULL,
  `rejected_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `scrap_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `labour_hours` DECIMAL(10, 2) DEFAULT 0.00,
  `machine_hours` DECIMAL(10, 2) DEFAULT 0.00,
  `unit_production_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `total_production_cost` DECIMAL(18, 4) DEFAULT 0.0000,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_pe_num` (`company_id`, `entry_number`),
  CONSTRAINT `fk_pe_mo` FOREIGN KEY (`manufacturing_order_id`) REFERENCES `manufacturing_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. PURCHASING
CREATE TABLE IF NOT EXISTS `purchase_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `po_number` VARCHAR(100) NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `po_date` DATE NOT NULL,
  `delivery_due_date` DATE DEFAULT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `subtotal` DECIMAL(18, 2) DEFAULT 0.00,
  `tax_amount` DECIMAL(18, 2) DEFAULT 0.00,
  `discount_amount` DECIMAL(18, 2) DEFAULT 0.00,
  `grand_total` DECIMAL(18, 2) DEFAULT 0.00,
  `status` ENUM('draft', 'approved', 'received_partial', 'received_full', 'cancelled') DEFAULT 'draft',
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_po_num` (`company_id`, `po_number`),
  CONSTRAINT `fk_po_party` FOREIGN KEY (`supplier_id`) REFERENCES `parties` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchase_order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `purchase_order_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `ordered_qty` DECIMAL(18, 4) NOT NULL,
  `received_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `unit_price` DECIMAL(18, 4) NOT NULL,
  `tax_percent` DECIMAL(8, 2) DEFAULT 0.00,
  `total_price` DECIMAL(18, 2) NOT NULL,
  CONSTRAINT `fk_poi_po` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_poi_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `goods_receipts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `grn_number` VARCHAR(100) NOT NULL,
  `purchase_order_id` INT UNSIGNED DEFAULT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `grn_date` DATETIME NOT NULL,
  `supplier_invoice_no` VARCHAR(100) DEFAULT NULL,
  `total_received_value` DECIMAL(18, 2) DEFAULT 0.00,
  `status` ENUM('draft', 'posted', 'cancelled') DEFAULT 'posted',
  `notes` TEXT DEFAULT NULL,
  `received_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_grn_num` (`company_id`, `grn_number`),
  CONSTRAINT `fk_grn_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `parties` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `goods_receipt_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `goods_receipt_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `accepted_qty` DECIMAL(18, 4) NOT NULL,
  `rejected_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `unit_cost` DECIMAL(18, 4) NOT NULL,
  `total_cost` DECIMAL(18, 4) NOT NULL,
  `batch_number` VARCHAR(100) DEFAULT NULL,
  CONSTRAINT `fk_gri_grn` FOREIGN KEY (`goods_receipt_id`) REFERENCES `goods_receipts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gri_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. SALES
CREATE TABLE IF NOT EXISTS `sales_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `so_number` VARCHAR(100) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `order_date` DATE NOT NULL,
  `delivery_date` DATE DEFAULT NULL,
  `subtotal` DECIMAL(18, 2) DEFAULT 0.00,
  `tax_amount` DECIMAL(18, 2) DEFAULT 0.00,
  `discount_amount` DECIMAL(18, 2) DEFAULT 0.00,
  `grand_total` DECIMAL(18, 2) DEFAULT 0.00,
  `status` ENUM('draft', 'confirmed', 'dispatched_partial', 'dispatched_full', 'cancelled') DEFAULT 'draft',
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_so_num` (`company_id`, `so_number`),
  CONSTRAINT `fk_so_party` FOREIGN KEY (`customer_id`) REFERENCES `parties` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sales_order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `sales_order_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `ordered_qty` DECIMAL(18, 4) NOT NULL,
  `dispatched_qty` DECIMAL(18, 4) DEFAULT 0.0000,
  `unit_price` DECIMAL(18, 4) NOT NULL,
  `tax_percent` DECIMAL(8, 2) DEFAULT 0.00,
  `total_price` DECIMAL(18, 2) NOT NULL,
  CONSTRAINT `fk_soi_so` FOREIGN KEY (`sales_order_id`) REFERENCES `sales_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_soi_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sales_invoices` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `invoice_number` VARCHAR(100) NOT NULL,
  `sales_order_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `invoice_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `subtotal` DECIMAL(18, 2) DEFAULT 0.00,
  `tax_amount` DECIMAL(18, 2) DEFAULT 0.00,
  `discount_amount` DECIMAL(18, 2) DEFAULT 0.00,
  `grand_total` DECIMAL(18, 2) DEFAULT 0.00,
  `paid_amount` DECIMAL(18, 2) DEFAULT 0.00,
  `status` ENUM('draft', 'posted', 'paid', 'partially_paid', 'cancelled') DEFAULT 'draft',
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_inv_num` (`company_id`, `invoice_number`),
  CONSTRAINT `fk_inv_cust` FOREIGN KEY (`customer_id`) REFERENCES `parties` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sales_invoice_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `sales_invoice_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(18, 4) NOT NULL,
  `unit_price` DECIMAL(18, 4) NOT NULL,
  `tax_percent` DECIMAL(8, 2) DEFAULT 0.00,
  `total_price` DECIMAL(18, 2) NOT NULL,
  CONSTRAINT `fk_sii_inv` FOREIGN KEY (`sales_invoice_id`) REFERENCES `sales_invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sii_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. DOUBLE-ENTRY ACCOUNTING
CREATE TABLE IF NOT EXISTS `accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `account_code` VARCHAR(50) NOT NULL,
  `account_name` VARCHAR(150) NOT NULL,
  `account_type` ENUM('asset', 'liability', 'equity', 'revenue', 'expense') NOT NULL,
  `sub_type` VARCHAR(100) DEFAULT NULL,
  `parent_account_id` INT UNSIGNED DEFAULT NULL,
  `opening_balance` DECIMAL(18, 2) DEFAULT 0.00,
  `current_balance` DECIMAL(18, 2) DEFAULT 0.00,
  `is_reconciled` TINYINT(1) DEFAULT 1,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_comp_acc` (`company_id`, `account_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `journal_entries` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `entry_number` VARCHAR(100) NOT NULL,
  `entry_date` DATE NOT NULL,
  `reference_type` VARCHAR(100) DEFAULT NULL,
  `reference_id` INT UNSIGNED DEFAULT NULL,
  `reference_number` VARCHAR(100) DEFAULT NULL,
  `total_debit` DECIMAL(18, 2) NOT NULL,
  `total_credit` DECIMAL(18, 2) NOT NULL,
  `narration` TEXT DEFAULT NULL,
  `status` ENUM('posted', 'reversed') DEFAULT 'posted',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_comp_je` (`company_id`, `entry_number`),
  INDEX `idx_je_date` (`company_id`, `entry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `journal_entry_lines` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `journal_entry_id` BIGINT UNSIGNED NOT NULL,
  `account_id` INT UNSIGNED NOT NULL,
  `debit` DECIMAL(18, 2) DEFAULT 0.00,
  `credit` DECIMAL(18, 2) DEFAULT 0.00,
  `line_narration` VARCHAR(255) DEFAULT NULL,
  CONSTRAINT `fk_jel_entry` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jel_acc` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. SYSTEM SEQUENCES & SETTINGS
CREATE TABLE IF NOT EXISTS `document_sequences` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `doc_type` VARCHAR(50) NOT NULL,
  `prefix` VARCHAR(20) NOT NULL,
  `next_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `padding` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  UNIQUE KEY `uk_comp_docseq` (`company_id`, `doc_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_settings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  UNIQUE KEY `uk_comp_setting` (`company_id`, `setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. PAYMENTS & RECEIPTS (COUNTERPARTY TRANSACTIONS)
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

SET FOREIGN_KEY_CHECKS = 1;
