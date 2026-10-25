<?php
/**
 * AJAX Quick Masters Creation Handler
 * Supports creating Item Types, Categories, and Units dynamically via modal
 */

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';

if (!is_logged_in()) {
    json_response(false, 'Unauthorized. Please log in.', [], 401);
}

validate_csrf_request();

$db = get_db_connection();
$company_id = current_company_id();
$action = trim($_POST['action'] ?? '');

if ($action === 'add_type') {
    $type_name = trim($_POST['type_name'] ?? '');
    $type_code = trim($_POST['type_code'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if (empty($type_name)) {
        json_response(false, 'Item Type Name is required.', [], 422);
    }

    $type_code = slugify($type_code ?: $type_name);

    // Check duplicate
    $chk = $db->prepare("SELECT id FROM item_types WHERE company_id = ? AND type_code = ?");
    $chk->execute([$company_id, $type_code]);
    if ($chk->fetch()) {
        json_response(false, "Item Type code '{$type_code}' already exists.", [], 409);
    }

    $ins = $db->prepare("
        INSERT INTO item_types (company_id, type_code, type_name, description, is_system, created_at)
        VALUES (?, ?, ?, ?, 0, NOW())
    ");
    $ins->execute([$company_id, $type_code, $type_name, $description]);
    $new_id = $db->lastInsertId();

    log_audit('item_types', 'quick_create', $new_id, "Created item type {$type_code}: {$type_name}");

    json_response(true, "Item Type '{$type_name}' added successfully.", [
        'id'        => $new_id,
        'type_code' => $type_code,
        'type_name' => $type_name
    ]);
}

if ($action === 'add_category') {
    $category_name = trim($_POST['category_name'] ?? '');
    $category_code = trim($_POST['category_code'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if (empty($category_name)) {
        json_response(false, 'Category Name is required.', [], 422);
    }

    $category_code = strtoupper(slugify($category_code ?: ('CAT-' . substr($category_name, 0, 8)), '-'));

    // Check duplicate
    $chk = $db->prepare("SELECT id FROM item_categories WHERE company_id = ? AND category_code = ?");
    $chk->execute([$company_id, $category_code]);
    if ($chk->fetch()) {
        json_response(false, "Category code '{$category_code}' already exists.", [], 409);
    }

    $ins = $db->prepare("
        INSERT INTO item_categories (company_id, category_code, category_name, description, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $ins->execute([$company_id, $category_code, $category_name, $description]);
    $new_id = $db->lastInsertId();

    log_audit('categories', 'quick_create', $new_id, "Created category {$category_code}: {$category_name}");

    json_response(true, "Category '{$category_name}' added successfully.", [
        'id'            => $new_id,
        'category_code' => $category_code,
        'category_name' => $category_name
    ]);
}

if ($action === 'add_unit') {
    $unit_name = trim($_POST['unit_name'] ?? '');
    $unit_symbol = trim($_POST['unit_symbol'] ?? '');
    $unit_type = trim($_POST['unit_type'] ?? 'count');

    if (empty($unit_name) || empty($unit_symbol)) {
        json_response(false, 'Unit Name and Unit Symbol are required.', [], 422);
    }

    // Check duplicate
    $chk = $db->prepare("SELECT id FROM units WHERE company_id = ? AND unit_symbol = ?");
    $chk->execute([$company_id, $unit_symbol]);
    if ($chk->fetch()) {
        json_response(false, "Unit symbol '{$unit_symbol}' already exists.", [], 409);
    }

    $ins = $db->prepare("
        INSERT INTO units (company_id, unit_name, unit_symbol, unit_type, is_base_unit, created_at)
        VALUES (?, ?, ?, ?, 1, NOW())
    ");
    $ins->execute([$company_id, $unit_name, $unit_symbol, $unit_type]);
    $new_id = $db->lastInsertId();

    log_audit('units', 'quick_create', $new_id, "Created unit {$unit_name} ({$unit_symbol})");

    json_response(true, "Unit '{$unit_name}' ({$unit_symbol}) added successfully.", [
        'id'          => $new_id,
        'unit_name'   => $unit_name,
        'unit_symbol' => $unit_symbol
    ]);
}

json_response(false, 'Invalid action specified.', [], 400);
