-- Seed Data for Universal Manufacturing ERP System

-- 1. Default Company
INSERT INTO `companies` (
  `id`, `company_code`, `company_name`, `address`, `phone`, `email`,
  `tax_number`, `country`, `time_zone`, `currency_code`, `currency_symbol`, `costing_method`, `industry_profile`, `status`
) VALUES (
  1, 'APEX-MFG', 'Apex Universal Manufacturing Industries Ltd',
  'Plot 42, Industrial Estate Sector 7, City', '+92 300 1234567', 'info@apex-mfg.com',
  'NTN-9876543-1', 'Pakistan', 'Asia/Karachi', 'PKR', 'Rs', 'FIFO', 'general', 'active'
) ON DUPLICATE KEY UPDATE `company_name` = VALUES(`company_name`);

-- 2. Branches & Factories
INSERT INTO `branches` (`id`, `company_id`, `branch_code`, `branch_name`, `phone`, `address`, `is_head_office`, `status`)
VALUES
(1, 1, 'HQ-MAIN', 'Headquarters & Main Plant', '+92 300 1234567', 'Sector 7 Industrial Area', 1, 'active')
ON DUPLICATE KEY UPDATE `branch_name` = VALUES(`branch_name`);

INSERT INTO `factories` (`id`, `company_id`, `branch_id`, `factory_code`, `factory_name`, `address`, `manager_name`, `status`)
VALUES
(1, 1, 1, 'FAC-01', 'Central Assembly & Fabrication Plant', 'Sector 7, Block B', 'Tariq Mehmood', 'active')
ON DUPLICATE KEY UPDATE `factory_name` = VALUES(`factory_name`);

-- 3. Warehouses
INSERT INTO `warehouses` (`id`, `company_id`, `branch_id`, `factory_id`, `warehouse_code`, `warehouse_name`, `warehouse_type`, `status`)
VALUES
(1, 1, 1, 1, 'WH-RAW', 'Raw Materials Central Warehouse', 'raw_material', 'active'),
(2, 1, 1, 1, 'WH-WIP', 'Shopfloor Work-in-Progress Warehouse', 'wip', 'active'),
(3, 1, 1, 1, 'WH-FG', 'Finished Goods Distribution Warehouse', 'finished_goods', 'active'),
(4, 1, 1, 1, 'WH-QRN', 'Quality Quarantine Bay', 'quarantine', 'active'),
(5, 1, 1, 1, 'WH-SCR', 'Scrap & By-Product Yard', 'scrap', 'active')
ON DUPLICATE KEY UPDATE `warehouse_name` = VALUES(`warehouse_name`);

-- 4. Default Roles
INSERT INTO `roles` (`id`, `company_id`, `role_name`, `role_slug`, `description`, `is_system`) VALUES
(1, 1, 'Super Administrator', 'super_admin', 'Full unrestricted control of all companies, modules and data', 1),
(2, 1, 'Company Administrator', 'company_admin', 'Company-level executive administrator', 1),
(3, 1, 'Factory Manager', 'factory_manager', 'Oversees factory operations, routing and personnel', 1),
(4, 1, 'Production Manager', 'production_manager', 'Plans production orders, tracks WIP and output', 1),
(5, 1, 'Production Supervisor', 'production_supervisor', 'Logs material consumption and shift production entries', 1),
(6, 1, 'Inventory Manager', 'inventory_manager', 'Controls stock, transfers, reorders and adjustments', 1),
(7, 1, 'Storekeeper', 'storekeeper', 'Handles GRN receipts, material issue vouchers and dispatches', 1),
(8, 1, 'Purchase Manager', 'purchase_manager', 'Approves requisitions and manages supplier purchase orders', 1),
(9, 1, 'Purchase Officer', 'purchase_officer', 'Prepares POs and handles supplier quotations', 1),
(10, 1, 'Sales Manager', 'sales_manager', 'Supervises customer quotations, orders and pricing', 1),
(11, 1, 'Sales Officer', 'sales_officer', 'Generates sales orders and invoices', 1),
(12, 1, 'Accountant', 'accountant', 'Manages double-entry bookkeeping, journals and ledgers', 1),
(13, 1, 'Cashier', 'cashier', 'Records cash receipts and bank transactions', 1),
(14, 1, 'Quality Inspector', 'quality_inspector', 'Conducts incoming, in-process and FG inspections', 1),
(15, 1, 'Maintenance Officer', 'maintenance_officer', 'Maintains machine health and repair logs', 1),
(16, 1, 'HR Manager', 'hr_manager', 'Oversees shifts, workers and labour allocations', 1),
(17, 1, 'Auditor', 'auditor', 'Read-only access to audit trails, ledgers and reports', 1),
(18, 1, 'Read-Only User', 'read_only', 'General read-only access to operational screens', 1)
ON DUPLICATE KEY UPDATE `role_name` = VALUES(`role_name`);

-- 5. Standard Permissions
INSERT INTO `permissions` (`id`, `module`, `action`, `description`) VALUES
(1, 'dashboard', 'view', 'View operational dashboard and KPI cards'),
(2, 'items', 'view', 'View item master'),
(3, 'items', 'create', 'Create new items'),
(4, 'items', 'edit', 'Edit items'),
(5, 'items', 'delete', 'Deactivate items'),
(6, 'inventory', 'view', 'View stock balances and movements'),
(7, 'inventory', 'adjust', 'Perform stock adjustments'),
(8, 'inventory', 'transfer', 'Perform warehouse transfers'),
(9, 'bom', 'view', 'View bill of materials'),
(10, 'bom', 'create', 'Create bill of materials'),
(11, 'bom', 'edit', 'Edit bill of materials'),
(12, 'production', 'view', 'View manufacturing orders'),
(13, 'production', 'create', 'Create manufacturing orders'),
(14, 'production', 'approve', 'Approve manufacturing orders'),
(15, 'production', 'issue', 'Issue materials to production'),
(16, 'production', 'entry', 'Record production completion output'),
(17, 'purchases', 'view', 'View purchase orders and GRN'),
(18, 'purchases', 'create', 'Create purchase orders'),
(19, 'purchases', 'receive', 'Receive goods (GRN) into stock'),
(20, 'sales', 'view', 'View sales orders and invoices'),
(21, 'sales', 'create', 'Create sales orders and dispatch'),
(22, 'accounts', 'view', 'View chart of accounts and general ledger'),
(23, 'accounts', 'post', 'Post journal entries and reconciliations'),
(24, 'reports', 'view', 'Access management and operational reports'),
(25, 'settings', 'manage', 'Manage company and system settings')
ON DUPLICATE KEY UPDATE `module` = VALUES(`module`);

-- Map all permissions to Super Admin (Role 1) and Company Admin (Role 2)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, id FROM `permissions`;

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 2, id FROM `permissions`;

-- 6. Default Admin User
INSERT INTO `users` (
  `id`, `company_id`, `role_id`, `username`, `email`, `password_hash`, `full_name`, `phone`, `branch_id`, `status`
) VALUES (
  1, 1, 1, 'admin', 'admin@apex-mfg.com', '$2y$10$.r5tRa5ItkTmkDtNqhLZ1uXVEqQDifQXlgLG3fCKlug9lrS2.mxwW', 'System Administrator', '+92 300 0000000', 1, 'active'
) ON DUPLICATE KEY UPDATE `password_hash` = VALUES(`password_hash`);

-- 7. Standard Units
INSERT INTO `units` (`id`, `company_id`, `unit_name`, `unit_symbol`, `unit_type`, `is_base_unit`) VALUES
(1, 1, 'Pieces', 'Pcs', 'count', 1),
(2, 1, 'Kilograms', 'Kg', 'weight', 1),
(3, 1, 'Grams', 'g', 'weight', 0),
(4, 1, 'Meters', 'm', 'length', 1),
(5, 1, 'Liters', 'L', 'volume', 1),
(6, 1, 'Boxes', 'Box', 'count', 0),
(7, 1, 'Cartons', 'Ctn', 'count', 0),
(8, 1, 'Square Meters', 'sqm', 'area', 1)
ON DUPLICATE KEY UPDATE `unit_name` = VALUES(`unit_name`);

INSERT INTO `unit_conversions` (`company_id`, `from_unit_id`, `to_unit_id`, `conversion_factor`) VALUES
(1, 2, 3, 1000.000000), -- 1 kg = 1000 g
(1, 7, 1, 24.000000)    -- 1 ctn = 24 pcs
ON DUPLICATE KEY UPDATE `conversion_factor` = VALUES(`conversion_factor`);

-- 8. Item Categories
INSERT INTO `item_categories` (`id`, `company_id`, `category_code`, `category_name`, `description`) VALUES
(1, 1, 'CAT-RAW-STL', 'Steel & Metals', 'Metal sheets, pipes, rods and structural alloys'),
(2, 1, 'CAT-RAW-WD', 'Timber & Wood', 'Hardwood, plywood, veneer and MDF panels'),
(3, 1, 'CAT-HW-FAST', 'Hardware & Fasteners', 'Bolts, nuts, rivets, brackets and hinges'),
(4, 1, 'CAT-CHEM-PNT', 'Paints & Coatings', 'Powder coating, primers, varnish and thinners'),
(5, 1, 'CAT-PKG', 'Packaging Supplies', 'Corrugated boxes, shrink film and edge protectors'),
(6, 1, 'CAT-FG-FURN', 'Manufactured Furniture', 'Commercial and industrial desks, tables and chairs')
ON DUPLICATE KEY UPDATE `category_name` = VALUES(`category_name`);

-- 9. Sample Items
INSERT INTO `items` (
  `id`, `company_id`, `item_code`, `item_name`, `category_id`, `item_type`,
  `base_unit_id`, `standard_cost`, `last_purchase_cost`, `selling_price`,
  `min_stock`, `reorder_level`, `default_warehouse_id`, `status`
) VALUES
(1, 1, 'RM-STL-01', 'Cold Rolled Steel Sheet 2mm (4x8 ft)', 1, 'raw_material', 1, 4500.00, 4500.00, 0.00, 20.00, 50.00, 1, 'active'),
(2, 1, 'RM-WOD-01', 'Oak Veneer MDF Board 18mm (4x8 ft)', 2, 'raw_material', 1, 3800.00, 3800.00, 0.00, 15.00, 40.00, 1, 'active'),
(3, 1, 'HW-SCR-01', 'Heavy Duty Steel Cam-Lock Screws', 3, 'consumable', 1, 12.00, 12.00, 0.00, 500.00, 1000.00, 1, 'active'),
(4, 1, 'CH-PNT-BLK', 'Electrostatic Black Powder Paint', 4, 'consumable', 2, 850.00, 850.00, 0.00, 50.00, 100.00, 1, 'active'),
(5, 1, 'SF-DESK-FRM', 'Welded Desk Steel Base Frame', 1, 'semi_finished', 1, 6200.00, 6200.00, 0.00, 10.00, 20.00, 2, 'active'),
(6, 1, 'FG-DESK-EXEC', 'Apex Executive Steel-Oak Desk 1.8M', 6, 'finished_good', 1, 14500.00, 14500.00, 24500.00, 5.00, 15.00, 3, 'active'),
(7, 1, 'SC-STL-SHR', 'Steel Shaving & Offcut Scrap', 1, 'scrap', 2, 80.00, 80.00, 95.00, 0.00, 0.00, 5, 'active')
ON DUPLICATE KEY UPDATE `item_name` = VALUES(`item_name`);

-- 10. Initial Stock Balances
INSERT INTO `stock_balances` (`company_id`, `warehouse_id`, `item_id`, `physical_qty`, `avg_cost`, `total_value`) VALUES
(1, 1, 1, 150.0000, 4500.00, 675000.00), -- 150 steel sheets in Raw WH
(1, 1, 2, 80.0000, 3800.00, 304000.00),  -- 80 MDF boards in Raw WH
(1, 1, 3, 5000.0000, 12.00, 60000.00),   -- 5000 screws in Raw WH
(1, 1, 4, 250.0000, 850.00, 212500.00),  -- 250 kg powder paint in Raw WH
(1, 2, 5, 15.0000, 6200.00, 93000.00),   -- 15 desk frames in WIP WH
(1, 3, 6, 25.0000, 14500.00, 362500.00), -- 25 finished desks in FG WH
(1, 5, 7, 340.0000, 80.00, 27200.00)     -- 340 kg scrap in Scrap Yard
ON DUPLICATE KEY UPDATE `physical_qty` = VALUES(`physical_qty`);

-- Initial Stock Movements (Opening Stock)
INSERT INTO `stock_movements` (
  `company_id`, `movement_number`, `movement_date`, `item_id`, `warehouse_id`,
  `movement_type`, `reference_type`, `reference_number`, `qty_in`, `qty_out`, `balance_after`, `unit_cost`, `total_value`
) VALUES
(1, 'MOV-OP-001', NOW(), 1, 1, 'opening_stock', 'Opening Stock', 'INIT-2026', 150.0000, 0, 150.0000, 4500.00, 675000.00),
(1, 'MOV-OP-002', NOW(), 2, 1, 'opening_stock', 'Opening Stock', 'INIT-2026', 80.0000, 0, 80.0000, 3800.00, 304000.00),
(1, 'MOV-OP-003', NOW(), 3, 1, 'opening_stock', 'Opening Stock', 'INIT-2026', 5000.0000, 0, 5000.0000, 12.00, 60000.00),
(1, 'MOV-OP-004', NOW(), 4, 1, 'opening_stock', 'Opening Stock', 'INIT-2026', 250.0000, 0, 250.0000, 850.00, 212500.00),
(1, 'MOV-OP-005', NOW(), 5, 2, 'opening_stock', 'Opening Stock', 'INIT-2026', 15.0000, 0, 15.0000, 6200.00, 93000.00),
(1, 'MOV-OP-006', NOW(), 6, 3, 'opening_stock', 'Opening Stock', 'INIT-2026', 25.0000, 0, 25.0000, 14500.00, 362500.00),
(1, 'MOV-OP-007', NOW(), 7, 5, 'opening_stock', 'Opening Stock', 'INIT-2026', 340.0000, 0, 340.0000, 80.00, 27200.00)
ON DUPLICATE KEY UPDATE `qty_in` = VALUES(`qty_in`);

-- 11. Sample Parties (Suppliers & Customers)
INSERT INTO `parties` (
  `id`, `company_id`, `party_code`, `party_name`, `party_type`,
  `contact_person`, `phone`, `email`, `billing_address`, `credit_limit`, `current_balance`, `status`
) VALUES
(1, 1, 'SUP-001', 'Steel Master Industries (Pvt) Ltd', 'supplier', 'Imran Siddiqui', '+92 321 4455667', 'sales@steelmaster.com', 'Plot 12 Port Qasim Industrial Zone', 2000000.00, -145000.00, 'active'),
(2, 1, 'SUP-002', 'Timber Craft Supplies', 'supplier', 'Kamran Butt', '+92 333 9988776', 'orders@timbercraft.com', 'Timber Market Road', 1000000.00, 0.00, 'active'),
(3, 1, 'CUST-001', 'Global Enterprise Corp Ltd', 'customer', 'Sarah Khan', '+92 301 5566778', 'procurement@globalent.com', 'Floor 8 Blue Area Tower', 5000000.00, 420000.00, 'active'),
(4, 1, 'CUST-002', 'National Educational Institutions', 'customer', 'Prof. Rashid Ali', '+92 312 3344556', 'admin@nei.edu.pk', 'Campus Sector H-9', 3000000.00, 185000.00, 'active')
ON DUPLICATE KEY UPDATE `party_name` = VALUES(`party_name`);

-- 12. Sample BOM for Executive Desk
INSERT INTO `boms` (
  `id`, `company_id`, `bom_number`, `output_item_id`, `output_qty`, `output_unit_id`,
  `bom_version`, `routing_instructions`, `labour_cost_estimate`, `machine_cost_estimate`,
  `overhead_cost_estimate`, `total_estimated_cost`, `status`
) VALUES (
  1, 1, 'BOM-DESK-01', 6, 1.0000, 1, '1.0',
  '1. Cut steel sheets and frame tubes.\n2. CNC weld frame.\n3. Powder coat electrostatic black.\n4. Precision cut oak MDF tabletop.\n5. Assemble desk top with frame using cam screws and edge-banding.\n6. QC inspection and protective shrink packaging.',
  2200.00, 1100.00, 800.00, 14500.00, 'active'
) ON DUPLICATE KEY UPDATE `bom_number` = VALUES(`bom_number`);

INSERT INTO `bom_components` (`bom_id`, `component_item_id`, `quantity`, `unit_id`, `wastage_percent`, `unit_cost`, `subtotal_cost`, `notes`) VALUES
(1, 1, 1.0000, 1, 5.00, 4500.00, 4725.00, 'Steel sheet 2mm'),
(1, 2, 1.0000, 1, 3.00, 3800.00, 3914.00, 'Oak MDF Board 18mm'),
(1, 3, 24.0000, 1, 0.00, 12.00, 288.00, 'Fastener Cam-lock screws'),
(1, 4, 1.5000, 2, 5.00, 850.00, 1338.75, 'Black powder paint 1.5kg')
ON DUPLICATE KEY UPDATE `subtotal_cost` = VALUES(`subtotal_cost`);

-- 13. Sample Manufacturing Order
INSERT INTO `manufacturing_orders` (
  `id`, `company_id`, `order_number`, `product_item_id`, `bom_id`, `factory_id`, `target_warehouse_id`,
  `planned_qty`, `produced_qty`, `rejected_qty`, `scrap_qty`,
  `planned_start_date`, `planned_end_date`, `priority`, `status`, `notes`
) VALUES (
  1, 1, 'MO-2026-0001', 6, 1, 1, 3,
  50.0000, 10.0000, 1.0000, 0.0000,
  CURDATE(), DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'high', 'in_progress',
  'Batch for Global Enterprise Corp Office Fitout'
) ON DUPLICATE KEY UPDATE `order_number` = VALUES(`order_number`);

-- 14. Chart of Accounts (Double-Entry Core)
INSERT INTO `accounts` (`id`, `company_id`, `account_code`, `account_name`, `account_type`, `sub_type`, `opening_balance`, `current_balance`) VALUES
-- Assets (1000 - 1999)
(1, 1, '1010', 'Cash on Hand (Main Vault)', 'asset', 'current_asset', 500000.00, 500000.00),
(2, 1, '1020', 'Meezan Bank Ltd - Operating A/C', 'asset', 'bank', 2500000.00, 2500000.00),
(3, 1, '1050', 'Accounts Receivable (Trade Debtors)', 'asset', 'current_asset', 605000.00, 605000.00),
(4, 1, '1110', 'Inventory - Raw Materials', 'asset', 'inventory', 1251500.00, 1251500.00),
(5, 1, '1120', 'Inventory - Work In Progress', 'asset', 'inventory', 93000.00, 93000.00),
(6, 1, '1130', 'Inventory - Finished Goods', 'asset', 'inventory', 362500.00, 362500.00),
(7, 1, '1140', 'Inventory - Scrap & By-Products', 'asset', 'inventory', 27200.00, 27200.00),
(8, 1, '1510', 'Plant & Manufacturing Machinery', 'asset', 'fixed_asset', 8500000.00, 8500000.00),

-- Liabilities (2000 - 2999)
(9, 1, '2010', 'Accounts Payable (Trade Creditors)', 'liability', 'current_liability', 145000.00, 145000.00),
(10, 1, '2020', 'Accrued Factory Payroll & Wages', 'liability', 'current_liability', 0.00, 0.00),
(11, 1, '2050', 'Sales Tax / Output VAT Payable', 'liability', 'tax', 0.00, 0.00),

-- Equity (3000 - 3999)
(12, 1, '3010', 'Paid-up Share Capital', 'equity', 'equity', 12000000.00, 12000000.00),
(13, 1, '3020', 'Retained Earnings', 'equity', 'equity', 1694200.00, 1694200.00),

-- Revenue (4000 - 4999)
(14, 1, '4010', 'Manufacturing Sales Revenue', 'revenue', 'operating_revenue', 0.00, 0.00),
(15, 1, '4050', 'Scrap Recovery & By-Product Sales', 'revenue', 'other_revenue', 0.00, 0.00),

-- Cost of Goods Sold (5000 - 5999)
(16, 1, '5010', 'Cost of Goods Sold (COGS)', 'expense', 'direct_cost', 0.00, 0.00),
(17, 1, '5020', 'Direct Manufacturing Labour Cost', 'expense', 'direct_cost', 0.00, 0.00),
(18, 1, '5030', 'Direct Factory Electricity & Power', 'expense', 'direct_cost', 0.00, 0.00),

-- Operating Expenses (6000 - 6999)
(19, 1, '6010', 'Administrative Salaries & Benefits', 'expense', 'indirect_cost', 0.00, 0.00),
(20, 1, '6020', 'Plant Maintenance & Repairs', 'expense', 'indirect_cost', 0.00, 0.00),
(21, 1, '6030', 'Freight, Shipping & Logistics', 'expense', 'indirect_cost', 0.00, 0.00)
ON DUPLICATE KEY UPDATE `account_name` = VALUES(`account_name`);

-- 15. Document Sequences
INSERT INTO `document_sequences` (`company_id`, `doc_type`, `prefix`, `next_number`, `padding`) VALUES
(1, 'purchase_order', 'PO-', 1001, 5),
(1, 'goods_receipt', 'GRN-', 1001, 5),
(1, 'sales_order', 'SO-', 1001, 5),
(1, 'sales_invoice', 'INV-', 1001, 5),
(1, 'manufacturing_order', 'MO-', 1002, 5),
(1, 'material_issue', 'MIV-', 1001, 5),
(1, 'material_return', 'MRV-', 1001, 5),
(1, 'production_entry', 'PRD-', 1001, 5),
(1, 'stock_movement', 'MOV-', 1008, 6),
(1, 'journal_entry', 'JE-', 1001, 5),
(1, 'stock_adjustment', 'ADJ-', 1001, 5),
(1, 'stock_transfer', 'TRF-', 1001, 5)
ON DUPLICATE KEY UPDATE `prefix` = VALUES(`prefix`);
