<?php
$page_title = 'Edit Item';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('items', 'edit');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM items WHERE id = ? AND company_id = ?");
$stmt->execute([$id, $company_id]);
$item = $stmt->fetch();

if (!$item) {
    set_flash('error', "Item not found.");
    redirect(APP_URL . "/modules/items/index.php");
}

$item_types = $db->query("SELECT * FROM item_types WHERE company_id = {$company_id} ORDER BY is_system DESC, type_name ASC")->fetchAll();
$units = $db->query("SELECT * FROM units WHERE company_id = {$company_id} ORDER BY unit_name ASC")->fetchAll();
$categories = $db->query("SELECT * FROM item_categories WHERE company_id = {$company_id} ORDER BY category_name ASC")->fetchAll();
$warehouses = $db->query("SELECT * FROM warehouses WHERE company_id = {$company_id} AND status = 'active' ORDER BY warehouse_name ASC")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $item_name     = trim($_POST['item_name'] ?? '');
    $category_id   = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
    $item_type     = trim($_POST['item_type'] ?? 'raw_material');
    $base_unit_id  = (int)($_POST['base_unit_id'] ?? 0);
    $standard_cost = (float)($_POST['standard_cost'] ?? 0);
    $selling_price = (float)($_POST['selling_price'] ?? 0);
    $reorder_level = (float)($_POST['reorder_level'] ?? 0);
    $default_wh    = !empty($_POST['default_warehouse_id']) ? (int)$_POST['default_warehouse_id'] : null;
    $status        = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    $description   = trim($_POST['description'] ?? '');

    if (empty($item_name)) $errors[] = "Item Name is required.";
    if ($base_unit_id <= 0) $errors[] = "Base Unit is required.";

    if (empty($errors)) {
        $update = $db->prepare("
            UPDATE items
            SET item_name = ?, category_id = ?, item_type = ?, base_unit_id = ?,
                standard_cost = ?, selling_price = ?, reorder_level = ?,
                default_warehouse_id = ?, description = ?, status = ?, updated_at = NOW()
            WHERE id = ? AND company_id = ?
        ");
        $update->execute([
            $item_name, $category_id, $item_type, $base_unit_id,
            $standard_cost, $selling_price, $reorder_level,
            $default_wh, $description, $status, $id, $company_id
        ]);

        log_audit('items', 'edit', $id, "Updated item {$item['item_code']}");
        set_flash('success', "Item {$item['item_code']} updated successfully.");
        redirect(APP_URL . "/modules/items/index.php");
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Edit Item: <?= e($item['item_code']) ?></h1>
    <p class="page-subtitle">Update item parameters, cost basis, and reorder levels</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/items/index.php" class="btn btn-secondary">Back to List</a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul>
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="card" style="max-width: 900px;">
  <div class="card-body">
    <form method="POST" action="<?= APP_URL ?>/modules/items/edit.php?id=<?= $id ?>">
      <?= csrf_field() ?>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label">Item Code (Locked)</label>
          <input type="text" class="form-control" value="<?= e($item['item_code']) ?>" disabled style="background-color:#f1f5f9;">
        </div>

        <div class="form-group">
          <label class="form-label" for="item_name">Item Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="item_name" name="item_name" class="form-control" required value="<?= e($item['item_name']) ?>">
        </div>
      </div>

      <?php include __DIR__ . '/../../includes/modals_quick_masters.php'; ?>

      <div class="form-row form-row-3">
        <!-- Item Type with Quick Add Button -->
        <div class="form-group">
          <div class="field-label-row">
            <label class="form-label" for="item_type">Item Type <span style="color:var(--danger)">*</span></label>
            <button type="button" class="btn btn-xs btn-secondary" onclick="openQuickMaster('quickAddType')">➕ Add Type</button>
          </div>
          <select id="item_type" name="item_type" class="form-select" required>
            <?php foreach ($item_types as $t): ?>
              <option value="<?= e($t['type_code']) ?>" <?= ($item['item_type'] === $t['type_code']) ? 'selected' : '' ?>>
                <?= e($t['type_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Category with Quick Add Button -->
        <div class="form-group">
          <div class="field-label-row">
            <label class="form-label" for="category_id">Category</label>
            <button type="button" class="btn btn-xs btn-secondary" onclick="openQuickMaster('quickAddCategory')">➕ Add Category</button>
          </div>
          <select id="category_id" name="category_id" class="form-select">
            <option value="">-- None / General --</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat['id'] ?>" <?= ($item['category_id'] == $cat['id']) ? 'selected' : '' ?>><?= e($cat['category_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- Base Unit with Quick Add Button -->
        <div class="form-group">
          <div class="field-label-row">
            <label class="form-label" for="base_unit_id">Base Unit <span style="color:var(--danger)">*</span></label>
            <button type="button" class="btn btn-xs btn-secondary" onclick="openQuickMaster('quickAddUnit')">➕ Add Unit</button>
          </div>
          <select id="base_unit_id" name="base_unit_id" class="form-select" required>
            <?php foreach ($units as $u): ?>
              <option value="<?= $u['id'] ?>" <?= ($item['base_unit_id'] == $u['id']) ? 'selected' : '' ?>>
                <?= e($u['unit_name']) ?> (<?= e($u['unit_symbol']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-row form-row-4">
        <div class="form-group">
          <label class="form-label" for="standard_cost">Standard Cost</label>
          <input type="number" step="0.01" min="0" id="standard_cost" name="standard_cost" class="form-control" value="<?= e($item['standard_cost']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="selling_price">Selling Price</label>
          <input type="number" step="0.01" min="0" id="selling_price" name="selling_price" class="form-control" value="<?= e($item['selling_price']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="reorder_level">Reorder Level</label>
          <input type="number" step="0.01" min="0" id="reorder_level" name="reorder_level" class="form-control" value="<?= e($item['reorder_level']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="status">Status</label>
          <select id="status" name="status" class="form-select">
            <option value="active" <?= ($item['status'] === 'active') ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= ($item['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="description">Specifications</label>
        <textarea id="description" name="description" class="form-control" rows="3"><?= e($item['description']) ?></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Update Item</button>
        <a href="<?= APP_URL ?>/modules/items/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
