<?php
$page_title = 'Stock Adjustment';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('inventory', 'adjust');

$db = get_db_connection();
$company_id = current_company_id();

$items = $db->query("SELECT id, item_code, item_name, standard_cost FROM items WHERE company_id = {$company_id} AND status = 'active' ORDER BY item_code ASC")->fetchAll();
$warehouses = $db->query("SELECT id, warehouse_name, warehouse_code FROM warehouses WHERE company_id = {$company_id} AND status = 'active' ORDER BY id ASC")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $item_id         = (int)($_POST['item_id'] ?? 0);
    $warehouse_id    = (int)($_POST['warehouse_id'] ?? 0);
    $adjustment_type = trim($_POST['adjustment_type'] ?? 'adjustment_in');
    $quantity        = (float)($_POST['quantity'] ?? 0);
    $unit_cost       = (float)($_POST['unit_cost'] ?? 0);
    $reason          = trim($_POST['reason'] ?? '');

    if ($item_id <= 0) $errors[] = "Please select an item.";
    if ($warehouse_id <= 0) $errors[] = "Please select a warehouse.";
    if (!in_array($adjustment_type, ['adjustment_in', 'adjustment_out'])) $errors[] = "Invalid adjustment type.";
    if ($quantity <= 0) $errors[] = "Quantity must be greater than zero.";
    if (empty($reason)) $errors[] = "Mandatory reason must be provided for stock adjustments.";

    if (empty($errors)) {
        try {
            $ref_number = generate_doc_number('stock_adjustment', $company_id);

            record_stock_movement([
                'company_id'       => $company_id,
                'item_id'          => $item_id,
                'warehouse_id'     => $warehouse_id,
                'movement_type'    => $adjustment_type,
                'reference_type'   => 'Stock Adjustment',
                'reference_number' => $ref_number,
                'qty_in'           => ($adjustment_type === 'adjustment_in') ? $quantity : 0,
                'qty_out'          => ($adjustment_type === 'adjustment_out') ? $quantity : 0,
                'unit_cost'        => $unit_cost
            ]);

            log_audit('inventory', 'adjust', $ref_number, "Stock adjusted: {$adjustment_type} {$quantity} units. Reason: {$reason}");
            set_flash('success', "Stock adjustment {$ref_number} recorded successfully.");
            redirect(APP_URL . "/modules/inventory/index.php");
        } catch (Exception $e) {
            $errors[] = "Adjustment failed: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Stock Adjustment & Reconciliation</h1>
    <p class="page-subtitle">Record physical stock count variances, write-offs, or inventory opening corrections</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/inventory/index.php" class="btn btn-secondary">Back to Stock</a>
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

<div class="card" style="max-width: 800px;">
  <div class="card-body">
    <form method="POST" action="<?= APP_URL ?>/modules/inventory/adjust.php">
      <?= csrf_field() ?>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="item_id">Item SKU <span style="color:var(--danger)">*</span></label>
          <select id="item_id" name="item_id" class="form-select" required>
            <option value="">-- Choose Item --</option>
            <?php foreach ($items as $it): ?>
              <option value="<?= $it['id'] ?>" <?= (($_POST['item_id'] ?? '') == $it['id']) ? 'selected' : '' ?>>
                <?= e($it['item_code']) ?> - <?= e($it['item_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="warehouse_id">Warehouse <span style="color:var(--danger)">*</span></label>
          <select id="warehouse_id" name="warehouse_id" class="form-select" required>
            <option value="">-- Choose Warehouse --</option>
            <?php foreach ($warehouses as $wh): ?>
              <option value="<?= $wh['id'] ?>" <?= (($_POST['warehouse_id'] ?? '') == $wh['id']) ? 'selected' : '' ?>>
                <?= e($wh['warehouse_name']) ?> (<?= e($wh['warehouse_code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="adjustment_type">Adjustment Direction <span style="color:var(--danger)">*</span></label>
          <select id="adjustment_type" name="adjustment_type" class="form-select" required>
            <option value="adjustment_in" <?= (($_POST['adjustment_type'] ?? '') === 'adjustment_in') ? 'selected' : '' ?>>Increase Stock (+) [Adjustment In]</option>
            <option value="adjustment_out" <?= (($_POST['adjustment_type'] ?? '') === 'adjustment_out') ? 'selected' : '' ?>>Decrease Stock (-) [Adjustment Out]</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="quantity">Quantity <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.0001" min="0.0001" id="quantity" name="quantity" class="form-control" required value="<?= e($_POST['quantity'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="unit_cost">Valuation Unit Cost</label>
          <input type="number" step="0.01" min="0" id="unit_cost" name="unit_cost" class="form-control" value="<?= e($_POST['unit_cost'] ?? '0.00') ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="reason">Mandatory Reason / Reconciliation Remarks <span style="color:var(--danger)">*</span></label>
        <textarea id="reason" name="reason" class="form-control" rows="2" placeholder="e.g. Physical inventory count variance; damaged goods write-off..." required><?= e($_POST['reason'] ?? '') ?></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Post Stock Adjustment</button>
        <a href="<?= APP_URL ?>/modules/inventory/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
