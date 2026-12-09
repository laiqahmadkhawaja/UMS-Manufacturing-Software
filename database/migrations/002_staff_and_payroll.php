<?php
/**
 * Migration 002: Staff Management & Multi-Frequency Payroll System
 */

require_once __DIR__ . '/../../config/database.php';

try {
    $db = get_db_connection();

    // 1. Departments table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `departments` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT UNSIGNED NOT NULL,
          `dept_code` VARCHAR(50) NOT NULL,
          `dept_name` VARCHAR(150) NOT NULL,
          `description` TEXT DEFAULT NULL,
          `status` ENUM('active', 'inactive') DEFAULT 'active',
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY `uk_comp_dept` (`company_id`, `dept_code`),
          CONSTRAINT `fk_dept_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 2. Designations table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `designations` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT UNSIGNED NOT NULL,
          `designation_code` VARCHAR(50) NOT NULL,
          `designation_title` VARCHAR(150) NOT NULL,
          `department_id` INT UNSIGNED DEFAULT NULL,
          `description` TEXT DEFAULT NULL,
          `status` ENUM('active', 'inactive') DEFAULT 'active',
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY `uk_comp_desig` (`company_id`, `designation_code`),
          CONSTRAINT `fk_desig_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_desig_dept` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 3. Payroll Cycles table (Daily, Weekly, Monthly, Bi-Weekly, Piece-Rate, Custom)
    $db->exec("
        CREATE TABLE IF NOT EXISTS `payroll_cycles` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT UNSIGNED NOT NULL,
          `cycle_code` VARCHAR(50) NOT NULL,
          `cycle_name` VARCHAR(100) NOT NULL,
          `frequency_days` INT UNSIGNED DEFAULT 30,
          `description` VARCHAR(255) DEFAULT NULL,
          `is_system` TINYINT(1) DEFAULT 0,
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY `uk_comp_pcycle` (`company_id`, `cycle_code`),
          CONSTRAINT `fk_pcycle_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 4. Employees (Staff) table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `employees` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT UNSIGNED NOT NULL,
          `employee_code` VARCHAR(50) NOT NULL,
          `full_name` VARCHAR(150) NOT NULL,
          `father_name` VARCHAR(150) DEFAULT NULL,
          `cnic` VARCHAR(50) DEFAULT NULL,
          `phone` VARCHAR(50) DEFAULT NULL,
          `email` VARCHAR(100) DEFAULT NULL,
          `address` TEXT DEFAULT NULL,
          `emergency_contact` VARCHAR(100) DEFAULT NULL,
          `department_id` INT UNSIGNED DEFAULT NULL,
          `designation_id` INT UNSIGNED DEFAULT NULL,
          `branch_id` INT UNSIGNED DEFAULT NULL,
          `factory_id` INT UNSIGNED DEFAULT NULL,
          `employment_type` ENUM('permanent', 'contract', 'daily_wages', 'piece_rate', 'intern') DEFAULT 'permanent',
          `payroll_cycle_id` INT UNSIGNED NOT NULL,
          `pay_rate_type` ENUM('fixed_salary', 'daily', 'hourly', 'piece_rate') DEFAULT 'fixed_salary',
          `basic_rate` DECIMAL(18, 2) DEFAULT 0.00,
          `hourly_rate` DECIMAL(18, 2) DEFAULT 0.00,
          `payment_method` ENUM('cash', 'bank_transfer', 'cheque') DEFAULT 'cash',
          `bank_name` VARCHAR(100) DEFAULT NULL,
          `bank_account_title` VARCHAR(150) DEFAULT NULL,
          `bank_account_no` VARCHAR(100) DEFAULT NULL,
          `date_of_joining` DATE NOT NULL,
          `date_of_leaving` DATE DEFAULT NULL,
          `status` ENUM('active', 'on_leave', 'resigned', 'terminated') DEFAULT 'active',
          `notes` TEXT DEFAULT NULL,
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY `uk_comp_emp` (`company_id`, `employee_code`),
          CONSTRAINT `fk_emp_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_emp_dept` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
          CONSTRAINT `fk_emp_desig` FOREIGN KEY (`designation_id`) REFERENCES `designations` (`id`) ON DELETE SET NULL,
          CONSTRAINT `fk_emp_cycle` FOREIGN KEY (`payroll_cycle_id`) REFERENCES `payroll_cycles` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 5. Payroll Runs table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `payrolls` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT UNSIGNED NOT NULL,
          `payroll_number` VARCHAR(100) NOT NULL,
          `payroll_cycle_id` INT UNSIGNED NOT NULL,
          `title` VARCHAR(255) NOT NULL,
          `period_start` DATE NOT NULL,
          `period_end` DATE NOT NULL,
          `payment_date` DATE NOT NULL,
          `total_basic` DECIMAL(18, 2) DEFAULT 0.00,
          `total_allowances` DECIMAL(18, 2) DEFAULT 0.00,
          `total_overtime` DECIMAL(18, 2) DEFAULT 0.00,
          `total_deductions` DECIMAL(18, 2) DEFAULT 0.00,
          `total_gross` DECIMAL(18, 2) DEFAULT 0.00,
          `total_net` DECIMAL(18, 2) DEFAULT 0.00,
          `net_payable` DECIMAL(18, 2) DEFAULT 0.00,
          `status` ENUM('draft', 'approved', 'paid', 'cancelled') DEFAULT 'draft',
          `payment_account_id` INT UNSIGNED DEFAULT NULL,
          `expense_account_id` INT UNSIGNED DEFAULT NULL,
          `journal_entry_id` BIGINT UNSIGNED DEFAULT NULL,
          `notes` TEXT DEFAULT NULL,
          `created_by` INT UNSIGNED DEFAULT NULL,
          `paid_at` DATETIME DEFAULT NULL,
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY `uk_comp_payroll` (`company_id`, `payroll_number`),
          CONSTRAINT `fk_pr_comp` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_pr_cycle` FOREIGN KEY (`payroll_cycle_id`) REFERENCES `payroll_cycles` (`id`) ON DELETE RESTRICT,
          CONSTRAINT `fk_pr_payacc` FOREIGN KEY (`payment_account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL,
          CONSTRAINT `fk_pr_expacc` FOREIGN KEY (`expense_account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 6. Payroll Slips / Items table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `payroll_items` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `payroll_id` INT UNSIGNED NOT NULL,
          `employee_id` INT UNSIGNED NOT NULL,
          `basic_rate` DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
          `rate_type` VARCHAR(50) NOT NULL DEFAULT 'fixed_salary',
          `days_worked` DECIMAL(8, 2) DEFAULT 0.00,
          `hours_worked` DECIMAL(8, 2) DEFAULT 0.00,
          `overtime_hours` DECIMAL(8, 2) DEFAULT 0.00,
          `overtime_amount` DECIMAL(18, 2) DEFAULT 0.00,
          `allowances` DECIMAL(18, 2) DEFAULT 0.00,
          `deductions` DECIMAL(18, 2) DEFAULT 0.00,
          `gross_pay` DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
          `net_pay` DECIMAL(18, 2) NOT NULL DEFAULT 0.00,
          `payment_status` ENUM('unpaid', 'paid') DEFAULT 'unpaid',
          `notes` VARCHAR(255) DEFAULT NULL,
          CONSTRAINT `fk_pi_pr` FOREIGN KEY (`payroll_id`) REFERENCES `payrolls` (`id`) ON DELETE CASCADE,
          CONSTRAINT `fk_pi_emp` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 7. Seed Document Sequences
    $db->exec("
        INSERT INTO `document_sequences` (`company_id`, `doc_type`, `prefix`, `next_number`, `padding`)
        VALUES 
        (1, 'employee', 'EMP-', 1001, 4),
        (1, 'payroll', 'PAY-', 1001, 5)
        ON DUPLICATE KEY UPDATE `prefix` = VALUES(`prefix`);
    ");

    // 8. Seed Default Payroll Cycles
    $cycles = [
        ['daily',       'Daily Wages',              1,   'Paid daily at the end of shift / day', 1],
        ['weekly',      'Weekly Payroll',           7,   'Processed every 7 days (e.g. Saturdays)', 1],
        ['bi_weekly',   'Bi-Weekly / Fortnightly',  14,  'Processed every 14 days', 1],
        ['monthly',     'Monthly Regular Salary',   30,  'Standard calendar month salary cycle', 1],
        ['piece_rate',  'Piece-Rate / Output-Based', 1,  'Paid per production unit or finished batch', 1],
        ['custom',      'Custom Period / Project',  0,   'Flexible on-demand processing cycle', 1]
    ];
    $cStmt = $db->prepare("
        INSERT INTO `payroll_cycles` (`company_id`, `cycle_code`, `cycle_name`, `frequency_days`, `description`, `is_system`)
        VALUES (1, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE `cycle_name` = VALUES(`cycle_name`)
    ");
    foreach ($cycles as $c) {
        $cStmt->execute($c);
    }

    // 9. Seed Default Departments & Designations
    $depts = [
        ['PROD', 'Production & Manufacturing', 'Factory shopfloor fabrication, assembly and machining'],
        ['QC',   'Quality Assurance & Testing', 'Incoming materials and finished goods inspection'],
        ['WH',   'Warehouse & Logistics', 'Storekeeping, material handling and dispatch'],
        ['MAINT','Plant Maintenance & Tooling', 'Machine repairs and electrical maintenance'],
        ['ADMIN','Administration & Finance', 'Corporate accounts, management and clerical operations']
    ];
    $dStmt = $db->prepare("
        INSERT INTO `departments` (`company_id`, `dept_code`, `dept_name`, `description`)
        VALUES (1, ?, ?, ?)
        ON DUPLICATE KEY UPDATE `dept_name` = VALUES(`dept_name`)
    ");
    foreach ($depts as $d) {
        $dStmt->execute($d);
    }

    $desigs = [
        ['DES-OPER', 'Machine Operator', 1, 'Operates CNC cutting, welding or assembly equipment'],
        ['DES-SUPV', 'Production Supervisor', 1, 'Oversees factory lines and shift output'],
        ['DES-QC',   'Quality Inspector', 2, 'Conducts dimensional and tolerance checks'],
        ['DES-STRK', 'Storekeeper / Material Handler', 3, 'Issues raw materials and loads dispatch orders'],
        ['DES-MECH', 'Mechanical Technician', 4, 'Maintains plant equipment and hydraulics'],
        ['DES-ACCT', 'Accountant / Payroll Officer', 5, 'Processes journals, vouchers and staff payroll']
    ];
    $dsStmt = $db->prepare("
        INSERT INTO `designations` (`company_id`, `designation_code`, `designation_title`, `department_id`, `description`)
        VALUES (1, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE `designation_title` = VALUES(`designation_title`)
    ");
    foreach ($desigs as $ds) {
        $dsStmt->execute($ds);
    }

    // 10. Seed Sample Staff across Daily, Weekly, and Monthly cycles
    $emps = [
        ['EMP-1001', 'Muhammad Rizwan', 'Rizwan Ahmed', '42101-1234567-1', '+92 300 1122334', 'rizwan@apex-mfg.com', 'House 14 Sector 4 Industrial Area', 1, 1, 'permanent', 4, 'fixed_salary', 65000.00, 350.00, 'bank_transfer', 'Meezan Bank Ltd', '02010100987654', '2024-01-15'],
        ['EMP-1002', 'Tariq Mehmood', 'Mehmood Ali', '42101-9876543-3', '+92 321 4455661', 'tariq@apex-mfg.com', 'Street 8 Gulshan Colony', 1, 2, 'permanent', 4, 'fixed_salary', 85000.00, 450.00, 'bank_transfer', 'Habib Bank Ltd', '12345678901234', '2023-06-01'],
        ['EMP-1003', 'Ali Hassan (Welder)', 'Ghulam Hassan', '42101-5544332-5', '+92 333 7788990', NULL, 'Labour Colony Block C', 1, 1, 'contract', 2, 'daily', 1800.00, 250.00, 'cash', NULL, NULL, '2024-03-01'],
        ['EMP-1004', 'Kamran Akram (Daily Helper)', 'Akram Khan', '42101-7788991-9', '+92 345 6677882', NULL, 'Labour Camp Sector 7', 3, 4, 'daily_wages', 1, 'daily', 1400.00, 200.00, 'cash', NULL, NULL, '2024-05-10'],
        ['EMP-1005', 'Shahid Afridi (Carpenter)', 'Afridi Khan', '42101-3322114-7', '+92 312 9900112', NULL, 'Wood Market Quarter 12', 1, 1, 'piece_rate', 5, 'piece_rate', 2500.00, 300.00, 'cash', NULL, NULL, '2024-04-12']
    ];

    $eStmt = $db->prepare("
        INSERT INTO `employees` (
            `company_id`, `employee_code`, `full_name`, `father_name`, `cnic`, `phone`, `email`,
            `address`, `department_id`, `designation_id`, `employment_type`, `payroll_cycle_id`,
            `pay_rate_type`, `basic_rate`, `hourly_rate`, `payment_method`, `bank_name`, `bank_account_no`, `date_of_joining`, `status`
        ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
        ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`)
    ");
    foreach ($emps as $e) {
        $eStmt->execute($e);
    }

    // 11. Register Staff & Payroll Permissions
    $perms = [
        ['staff',   'view',   'View employee directory and profiles'],
        ['staff',   'create', 'Register new staff members'],
        ['staff',   'edit',   'Edit employee information and salary rates'],
        ['staff',   'delete', 'Deactivate or delete staff records'],
        ['payroll', 'view',   'View payroll runs and salary history'],
        ['payroll', 'create', 'Generate and calculate payroll runs'],
        ['payroll', 'pay',    'Approve and disburse payroll with GL journal posting']
    ];
    $pStmt = $db->prepare("
        INSERT INTO `permissions` (`module`, `action`, `description`)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE `description` = VALUES(`description`)
    ");
    foreach ($perms as $p) {
        $pStmt->execute($p);
    }

    // Assign to Super Admin (1) and Company Admin (2)
    $db->exec("
        INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
        SELECT 1, id FROM `permissions` WHERE `module` IN ('staff', 'payroll');
    ");
    $db->exec("
        INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
        SELECT 2, id FROM `permissions` WHERE `module` IN ('staff', 'payroll');
    ");

    echo "Migration 002 (Staff Management & Payroll) executed successfully.\n";
} catch (Exception $e) {
    echo "Migration 002 Error: " . $e->getMessage() . "\n";
    exit(1);
}
