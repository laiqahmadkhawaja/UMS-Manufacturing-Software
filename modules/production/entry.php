<?php
$page_title = 'Record Production Entry';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('production', 'entry');

$db = get_db_connection();
$company_id = current_company_id();
$mo_id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT mo.*, i.item_code, i.item_name, i.standard_cost, u.unit_symbol, b.bom_number,
           w.warehouse_name as target_warehouse_name
    FROM manufacturing_orders mo
    JOIN items i ON mo.product_item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN boms b ON mo.bom_id = b.id
    JOIN warehouses w ON mo.target_warehouse_id = w.id
    WHERE mo.id = ? AND mo.company_id = ?
");
$stmt->execute([$mo_id, $company_id]);
$mo = $stmt->fetch();

if (!$mo) {
    set_flash('error', "Manufacturing Order not found.");
    redirect(APP_URL . "/modules/production/index.php");
}

$remaining_qty = max(0, (float)$mo['planned_qty'] - (float)$mo['produced_qty']);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $good_qty      = (float)($_POST['good_qty'] ?? 0);
    $rejected_qty  = (float)($_POST['rejected_qty'] ?? 0);
    $scrap_qty     = (float)($_POST['scrap_qty'] ?? 0);
    $labour_hours  = (float)($_POST['labour_hours'] ?? 0);
    $machine_hours = (float)($_POST['machine_hours'] ?? 0);
    $unit_cost     = (float)($_POST['unit_cost'] ?? $mo['standard_cost']);
    $notes         = trim($_POST['notes'] ?? '');

    if ($good_qty <= 0 && $rejected_qty <= 0) {
        $errors[] = "Please enter either good produced quantity or rejected quantity.";
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $entry_number = generate_doc_number('production_entry', $company_id);
            $total_production_cost = $good_qty * $unit_cost;

            // 1. Record Production Entry
            $insEntry = $db->prepare("
                INSERT INTO production_entries (
                    company_id, entry_number, manufacturing_order_id, entry_date,
                    good_qty, rejected_qty, scrap_qty, labour_hours, machine_hours,
                    unit_production_cost, total_production_cost, recorded_by, notes, created_at
                ) VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $insEntry->execute([
                $company_id, $entry_number, $mo_id,
                $good_qty, $rejected_qty, $scrap_qty, $labour_hours, $machine_hours,
                $unit_cost, $total_production_cost, current_user()['id'], $notes
            ]);
            $entry_id = $db->lastInsertId();

            // 2. Receipt Good Output into Finished Goods Warehouse
            if ($good_qty > 0) {
                record_stock_movement([
                    'company_id'       => $company_id,
                    'item_id'          => $mo['product_item_id'],
                    'warehouse_id'     => $mo['target_warehouse_id'],
                    'movement_type'    => 'production_receipt',
                    'reference_type'   => 'Production Output Entry',
                    'reference_id'     => $entry_id,
                    'reference_number' => $entry_number,
                    'qty_in'           => $good_qty,
                    'qty_out'          => 0,
                    'unit_cost'        => $unit_cost
                ]);
            }

            // 3. Receipt Scrap into Scrap Yard (Warehouse 5) if applicable
            if ($scrap_qty > 0) {
                // Find scrap warehouse & default scrap item
                $scrWh = (int)$db->query("SELECT id FROM warehouses WHERE company_id = {$company_id} AND warehouse_type = 'scrap' LIMIT 1")->fetchColumn();
                $scrIt = (int)$db->query("SELECT id FROM items WHERE company_id = {$company_id} AND item_type = 'scrap' LIMIT 1")->fetchColumn();
                if ($scrWh && $scrIt) {
                    record_stock_movement([
                        'company_id'       => $company_id,
                        'item_id'          => $scrIt,
                        'warehouse_id'     => $scrWh,
                        'movement_type'    => 'scrap_receipt',
                        'reference_type'   => 'Production Scrap Receipt',
                        'reference_id'     => $entry_id,
                        'reference_number' => $entry_number,
                        'qty_in'           => $scrap_qty,
                        'qty_out'          => 0,
                        'unit_cost'        => 80.00
                    ]);
                }
            }

            // 4. Update Manufacturing Order Cumulative Totals
            $new_produced = (float)$mo['produced_qty'] + $good_qty;
            $new_rejected = (float)$mo['rejected_qty'] + $rejected_qty;
            $new_scrap    = (float)$mo['scrap_qty'] + $scrap_qty;

            $new_status = ($new_produced >= (float)$mo['planned_qty']) ? 'completed' : 'in_progress';
            $actual_end = ($new_status === 'completed') ? date('Y-m-d') : null;

            $updateMo = $db->prepare("
                UPDATE manufacturing_orders
                SET produced_qty = ?, rejected_qty = ?, scrap_qty = ?,
                    status = ?, actual_end_date = COALESCE(?, actual_end_date), updated_at = NOW()
                WHERE id = ?
            ");
            $updateMo->execute([$new_produced, $new_rejected, $new_scrap, $new_status, $actual_end, $mo_id]);

            // 5. Accounting Journal: Transfer cost from WIP (1120) to Finished Goods (1130)
            if ($total_production_cost > 0) {
                $accFg  = (int)$db->query("SELECT id FROM accounts WHERE company_id = {$company_id} AND account_code = '1130'")->fetchColumn();
                $accWip = (int)$db->query("SELECT id FROM accounts WHERE company_id = {$company_id} AND account_code = '1120'")->fetchColumn();

                if ($accFg && $accWip) {
                    post_journal_entry([
                        'company_id'       => $company_id,
                        'reference_type'   => 'Production Output Entry',
                        'reference_id'     => $entry_id,
                        'reference_number' => $entry_number,
                        'narration'        => "Output completion for MO {$mo['order_number']}: {$good_qty} units of {$mo['item_code']}",
                        'lines'            => [
                            ['account_id' => $accFg,  'debit' => $total_production_cost, 'credit' => 0.00, 'narration' => 'Finished Goods Capitalization'],
                            ['account_id' => $accWip, 'debit' => 0.00, 'credit' => $total_production_cost, 'narration' => 'WIP Relief']
                        ]
                    ]);
                }
            }

            $db->commit();
            log_audit('production', 'production_entry', $entry_id, "Logged {$good_qty} units completed for MO {$mo['order_number']}");
            set_flash('success', "Production Entry {$entry_number} recorded. {$good_qty} finished units added to warehouse.");
            redirect(APP_URL . "/modules/production/view.php?id=" . $mo_id);
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error posting production entry: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Log Production Output</h1>
    <p class="page-subtitle">Order: <strong><?= e($mo['order_number']) ?></strong> &bull; Product: <?= e($mo['item_code']) ?> &bull; Target WH: <?= e($mo['target_warehouse_name']) ?></p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo_id ?>" class="btn btn-secondary">Back to Order</a>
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
    <form method="POST" action="<?= APP_URL ?>/modules/production/entry.php?id=<?= $mo_id ?>">
      <?= csrf_field() ?>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="good_qty">Good Output Produced <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.0001" min="0" id="good_qty" name="good_qty" class="form-control" placeholder="Remaining: <?= $remaining_qty ?>" value="<?= $remaining_qty ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="rejected_qty">QC Rejected / Rework Qty</label>
          <input type="number" step="0.0001" min="0" id="rejected_qty" name="rejected_qty" class="form-control" value="0.00">
        </div>

        <div class="form-group">
          <label class="form-label" for="scrap_qty">Production Scrap Qty (kg)</label>
          <input type="number" step="0.0001" min="0" id="scrap_qty" name="scrap_qty" class="form-control" value="0.00">
        </div>
      </div>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="labour_hours">Actual Direct Labour Hours</label>
          <input type="number" step="0.1" min="0" id="labour_hours" name="labour_hours" class="form-control" value="8.0">
        </div>

        <div class="form-group">
          <label class="form-label" for="machine_hours">Actual Machine Hours</label>
          <input type="number" step="0.1" min="0" id="machine_hours" name="machine_hours" class="form-control" value="4.0">
        </div>

        <div class="form-group">
          <label class="form-label" for="unit_cost">Calculated Unit Cost (Valuation)</label>
          <input type="number" step="0.01" min="0" id="unit_cost" name="unit_cost" class="form-control" value="<?= e($mo['standard_cost']) ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="notes">Shift / Inspection Remarks</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Batch run passed final inspection without defects."></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Post Production Receipt to Finished Goods</button>
        <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo_id ?>" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
