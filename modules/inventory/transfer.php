<?php
$page_title = 'Warehouse Stock Transfer';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('inventory', 'transfer');

$db = get_db_connection();
$company_id = current_company_id();

$items = $db->query("SELECT id, item_code, item_name, standard_cost FROM items WHERE company_id = {$company_id} AND status = 'active' ORDER BY item_code ASC")->fetchAll();
$warehouses = $db->query("SELECT id, warehouse_name, warehouse_code FROM warehouses WHERE company_id = {$company_id} AND status = 'active' ORDER BY id ASC")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $item_id        = (int)($_POST['item_id'] ?? 0);
    $source_wh_id   = (int)($_POST['source_warehouse_id'] ?? 0);
    $target_wh_id   = (int)($_POST['target_warehouse_id'] ?? 0);
    $transfer_qty   = (float)($_POST['transfer_qty'] ?? 0);
    $transfer_notes = trim($_POST['notes'] ?? '');

    if ($item_id <= 0) $errors[] = "Please select an item.";
    if ($source_wh_id <= 0) $errors[] = "Please select source warehouse.";
    if ($target_wh_id <= 0) $errors[] = "Please select target destination warehouse.";
    if ($source_wh_id === $target_wh_id) $errors[] = "Source and Target warehouses cannot be identical.";
    if ($transfer_qty <= 0) $errors[] = "Transfer quantity must be greater than zero.";

    if (empty($errors)) {
        // Check availability
        $sourceBal = get_stock_balance($item_id, $source_wh_id, $company_id);
        if ($sourceBal['available_qty'] < $transfer_qty) {
            $errors[] = "Insufficient stock in source warehouse. Available: {$sourceBal['available_qty']}";
        }
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $ref_number = generate_doc_number('stock_transfer', $company_id);
            $unit_cost = ($sourceBal['avg_cost'] > 0) ? $sourceBal['avg_cost'] : 0.0;

            // 1. Transfer Out from Source WH
            record_stock_movement([
                'company_id'       => $company_id,
                'item_id'          => $item_id,
                'warehouse_id'     => $source_wh_id,
                'movement_type'    => 'transfer_out',
                'reference_type'   => 'Stock Transfer',
                'reference_number' => $ref_number,
                'qty_in'           => 0,
                'qty_out'          => $transfer_qty,
                'unit_cost'        => $unit_cost
            ]);

            // 2. Transfer In to Target WH
            record_stock_movement([
                'company_id'       => $company_id,
                'item_id'          => $item_id,
                'warehouse_id'     => $target_wh_id,
                'movement_type'    => 'transfer_in',
                'reference_type'   => 'Stock Transfer',
                'reference_number' => $ref_number,
                'qty_in'           => $transfer_qty,
                'qty_out'          => 0,
                'unit_cost'        => $unit_cost
            ]);

            $db->commit();
            log_audit('inventory', 'transfer', $ref_number, "Transferred {$transfer_qty} units of item #{$item_id} from WH {$source_wh_id} to {$target_wh_id}");
            set_flash('success', "Transfer {$ref_number} completed successfully for {$transfer_qty} units.");
            redirect(APP_URL . "/modules/inventory/index.php");
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Transfer failed: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Warehouse Stock Transfer</h1>
    <p class="page-subtitle">Move stock between raw material stores, shopfloor WIP, and finished goods bays</p>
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
    <form method="POST" action="<?= APP_URL ?>/modules/inventory/transfer.php">
      <?= csrf_field() ?>

      <div class="form-group">
        <label class="form-label" for="item_id">Select Item to Transfer <span style="color:var(--danger)">*</span></label>
        <select id="item_id" name="item_id" class="form-select" required>
          <option value="">-- Choose Item SKU --</option>
          <?php foreach ($items as $it): ?>
            <option value="<?= $it['id'] ?>" <?= (($_POST['item_id'] ?? '') == $it['id']) ? 'selected' : '' ?>>
              <?= e($it['item_code']) ?> - <?= e($it['item_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="source_warehouse_id">Source Warehouse <span style="color:var(--danger)">*</span></label>
          <select id="source_warehouse_id" name="source_warehouse_id" class="form-select" required>
            <option value="">-- From Warehouse --</option>
            <?php foreach ($warehouses as $wh): ?>
              <option value="<?= $wh['id'] ?>" <?= (($_POST['source_warehouse_id'] ?? '') == $wh['id']) ? 'selected' : '' ?>>
                <?= e($wh['warehouse_name']) ?> (<?= e($wh['warehouse_code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="target_warehouse_id">Target Warehouse <span style="color:var(--danger)">*</span></label>
          <select id="target_warehouse_id" name="target_warehouse_id" class="form-select" required>
            <option value="">-- Destination Warehouse --</option>
            <?php foreach ($warehouses as $wh): ?>
              <option value="<?= $wh['id'] ?>" <?= (($_POST['target_warehouse_id'] ?? '') == $wh['id']) ? 'selected' : '' ?>>
                <?= e($wh['warehouse_name']) ?> (<?= e($wh['warehouse_code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="transfer_qty">Quantity to Transfer <span style="color:var(--danger)">*</span></label>
        <input type="number" step="0.0001" min="0.0001" id="transfer_qty" name="transfer_qty" class="form-control" placeholder="e.g. 50" required value="<?= e($_POST['transfer_qty'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label class="form-label" for="notes">Transfer Notes / Reason</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Material stage movement for batch MO-2026-0001"><?= e($_POST['notes'] ?? '') ?></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Execute Stock Transfer</button>
        <a href="<?= APP_URL ?>/modules/inventory/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
