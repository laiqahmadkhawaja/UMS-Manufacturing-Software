<?php
require_once __DIR__ . '/../../config/database.php';

try {
    $db = get_db_connection();

    // 1. Create item_types table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `item_types` (
          `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          `company_id` INT UNSIGNED NOT NULL,
          `type_code` VARCHAR(50) NOT NULL,
          `type_name` VARCHAR(100) NOT NULL,
          `description` TEXT DEFAULT NULL,
          `is_system` TINYINT(1) DEFAULT 0,
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY `uk_comp_typecode` (`company_id`, `type_code`),
          CONSTRAINT `fk_it_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 2. Modify items.item_type to VARCHAR(50)
    $db->exec("ALTER TABLE `items` MODIFY `item_type` VARCHAR(50) NOT NULL");

    // 3. Populate default item_types for company 1
    $types = [
        ['raw_material',  'Raw Material',         'Unprocessed inputs for production', 1],
        ['consumable',    'Consumable',           'Auxiliary supplies used in operations', 1],
        ['packaging',     'Packaging Material',   'Boxes, cartons, shrink wrap and labels', 1],
        ['semi_finished', 'Semi-Finished Good',   'Intermediate sub-assemblies', 1],
        ['finished_good', 'Finished Good',        'Complete saleable products', 1],
        ['spare_part',    'Spare Part',           'Maintenance replacement components', 1],
        ['tool',          'Tool',                 'Machine fixtures and tooling', 1],
        ['by_product',    'By-Product',           'Secondary output of process manufacturing', 1],
        ['scrap',         'Scrap',                'Offcuts, metal shavings, waste material', 1],
        ['service',       'Service',              'Non-physical outsourced labour or charges', 1]
    ];

    $stmt = $db->prepare("
        INSERT INTO `item_types` (`company_id`, `type_code`, `type_name`, `description`, `is_system`)
        VALUES (1, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE `type_name` = VALUES(`type_name`)
    ");

    foreach ($types as $t) {
        $stmt->execute($t);
    }

    echo "Migration 001 executed successfully.\n";
} catch (Exception $e) {
    echo "Migration Error: " . $e->getMessage() . "\n";
    exit(1);
}
