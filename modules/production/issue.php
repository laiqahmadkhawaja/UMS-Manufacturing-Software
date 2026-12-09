<?php
$page_title = 'Issue Materials to Production';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/inventory.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('production', 'issue');

$db = get_db_connection();
$company_id = current_company_id();
$mo_id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT mo.*, i.item_code, i.item_name, u.unit_symbol, b.bom_number
    FROM manufacturing_orders mo
    JOIN items i ON mo.product_item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN boms b ON mo.bom_id = b.id
    WHERE mo.id = ? AND mo.company_id = ?
");
$stmt->execute([$mo_id, $company_id]);
$mo = $stmt->fetch();

if (!$mo) {
    set_flash('error', "Manufacturing Order not found.");
    redirect(APP_URL . "/modules/production/index.php");
}

// Fetch BOM components for this order
$compStmt = $db->prepare("
    SELECT bc.*, i.item_code, i.item_name, u.unit_symbol, i.standard_cost,
           (bc.quantity * (1 + bc.wastage_percent / 100) * ?) as total_required_qty
    FROM bom_components bc
    JOIN items i ON bc.component_item_id = i.id
    JOIN units u ON bc.unit_id = u.id
    WHERE bc.bom_id = ?
");
$compStmt->execute([$mo['planned_qty'], $mo['bom_id']]);
$components = $compStmt->fetchAll();

// Fetch Available Warehouses for Material Issuance
$warehouses = $db->query("
    SELECT id, warehouse_name, warehouse_code 
    FROM warehouses 
    WHERE company_id = {$company_id} AND status = 'active'
    ORDER BY warehouse_name ASC
")->fetchAll();

// Find default WIP warehouse
$wipWhStmt = $db->query("SELECT id FROM warehouses WHERE company_id = {$company_id} AND warehouse_type = 'wip' LIMIT 1");
$wip_warehouse_id = (int)($wipWhStmt->fetchColumn() ?: 2);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $source_wh_id = (int)($_POST['source_warehouse_id'] ?? 0);
    $issue_qtys   = $_POST['issued_qty'] ?? [];
    $item_ids     = $_POST['item_id'] ?? [];
    $notes        = trim($_POST['notes'] ?? '');

    if ($source_wh_id <= 0) $errors[] = "Please select the source warehouse.";

    $items_to_issue = [];
    $total_issue_cost = 0.0;

    for ($i = 0; $i < count($item_ids); $i++) {
        $it_id = (int)$item_ids[$i];
        $iss_q = (float)($issue_qtys[$i] ?? 0);
        $req_q = (float)($_POST['required_qty'][$i] ?? 0);

        if ($iss_q > 0) {
            // Check stock in source warehouse
            $bal = get_stock_balance($it_id, $source_wh_id, $company_id);
            if ($bal['available_qty'] < $iss_q) {
                $errors[] = "Insufficient stock for item #{$it_id}. Available: {$bal['available_qty']}, Requested: {$iss_q}";
            }
            $unit_cost = ($bal['avg_cost'] > 0) ? $bal['avg_cost'] : (float)$_POST['unit_cost'][$i];
            $line_cost = $iss_q * $unit_cost;
            $total_issue_cost += $line_cost;

            $items_to_issue[] = [
                'item_id'      => $it_id,
                'required_qty' => $req_q,
                'issued_qty'   => $iss_q,
                'unit_cost'    => $unit_cost,
                'total_cost'   => $line_cost
            ];
        }
    }

    if (empty($items_to_issue)) {
        $errors[] = "Please enter valid quantities to issue for at least one item.";
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $issue_number = generate_doc_number('material_issue', $company_id);

            // 1. Insert material_issues record
            $insIssue = $db->prepare("
                INSERT INTO material_issues (
                    company_id, issue_number, manufacturing_order_id, source_warehouse_id,
                    issue_date, status, total_issue_cost, notes, issued_by, created_at
                ) VALUES (?, ?, ?, ?, NOW(), 'posted', ?, ?, ?, NOW())
            ");
            $insIssue->execute([
                $company_id, $issue_number, $mo_id, $source_wh_id,
                $total_issue_cost, $notes, current_user()['id']
            ]);
            $issue_id = $db->lastInsertId();

            // 2. Insert items and move stock
            $insLine = $db->prepare("
                INSERT INTO material_issue_items (material_issue_id, item_id, required_qty, issued_qty, unit_cost, total_cost)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            foreach ($items_to_issue as $itm) {
                $insLine->execute([
                    $issue_id, $itm['item_id'], $itm['required_qty'], $itm['issued_qty'], $itm['unit_cost'], $itm['total_cost']
                ]);

                // Movement 1: Out of Raw Warehouse
                record_stock_movement([
                    'company_id'       => $company_id,
                    'item_id'          => $itm['item_id'],
                    'warehouse_id'     => $source_wh_id,
                    'movement_type'    => 'material_issue',
                    'reference_type'   => 'Material Issue Voucher',
                    'reference_id'     => $issue_id,
                    'reference_number' => $issue_number,
                    'qty_in'           => 0,
                    'qty_out'          => $itm['issued_qty'],
                    'unit_cost'        => $itm['unit_cost']
                ]);

                // Movement 2: Into WIP Warehouse
                record_stock_movement([
                    'company_id'       => $company_id,
                    'item_id'          => $itm['item_id'],
                    'warehouse_id'     => $wip_warehouse_id,
                    'movement_type'    => 'material_issue',
                    'reference_type'   => 'Material Issue Voucher',
                    'reference_id'     => $issue_id,
                    'reference_number' => $issue_number,
                    'qty_in'           => $itm['issued_qty'],
                    'qty_out'          => 0,
                    'unit_cost'        => $itm['unit_cost']
                ]);
            }

            // 3. Post Double-Entry Accounting: Debit Inventory WIP (1120), Credit Inventory Raw Materials (1110)
            if ($total_issue_cost > 0) {
                // Fetch account IDs
                $accWip = (int)$db->query("SELECT id FROM accounts WHERE company_id = {$company_id} AND account_code = '1120'")->fetchColumn();
                $accRaw = (int)$db->query("SELECT id FROM accounts WHERE company_id = {$company_id} AND account_code = '1110'")->fetchColumn();

                if ($accWip && $accRaw) {
                    post_journal_entry([
                        'company_id'       => $company_id,
                        'reference_type'   => 'Material Issue Voucher',
                        'reference_id'     => $issue_id,
                        'reference_number' => $issue_number,
                        'narration'        => "Raw material issue for Manufacturing Order {$mo['order_number']}",
                        'lines'            => [
                            ['account_id' => $accWip, 'debit' => $total_issue_cost, 'credit' => 0.00, 'narration' => 'WIP Material Issue'],
                            ['account_id' => $accRaw, 'debit' => 0.00, 'credit' => $total_issue_cost, 'narration' => 'Raw Material Consumption']
                        ]
                    ]);
                }
            }

            // 4. Update MO status to in_progress if currently approved
            $db->prepare("UPDATE manufacturing_orders SET status = 'in_progress', actual_start_date = COALESCE(actual_start_date, CURDATE()) WHERE id = ?")->execute([$mo_id]);

            $db->commit();
            log_audit('production', 'material_issue', $issue_id, "Issued materials value {$total_issue_cost} to MO {$mo['order_number']}");
            set_flash('success', "Material Issue Voucher {$issue_number} posted successfully.");
            redirect(APP_URL . "/modules/production/view.php?id=" . $mo_id);
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Issuance failed: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Issue Raw Materials</h1>
    <p class="page-subtitle">Order: <strong><?= e($mo['order_number']) ?></strong> &bull; Product: <?= e($mo['item_code']) ?> (<?= format_qty($mo['planned_qty']) ?> <?= e($mo['unit_symbol']) ?>)</p>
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

<div class="card">
  <div class="card-body">
    <form method="POST" action="<?= APP_URL ?>/modules/production/issue.php?id=<?= $mo_id ?>">
      <?= csrf_field() ?>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="source_warehouse_id">Source Raw Materials Store <span style="color:var(--danger)">*</span></label>
          <select id="source_warehouse_id" name="source_warehouse_id" class="form-select" required>
            <?php foreach ($warehouses as $wh): ?>
              <option value="<?= $wh['id'] ?>"><?= e($wh['warehouse_name']) ?> (<?= e($wh['warehouse_code']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Destination Shopfloor Location</label>
          <input type="text" class="form-control" value="Shopfloor Work-in-Progress (WH-WIP)" disabled style="background-color:#f1f5f9;">
        </div>
      </div>

      <div class="table-responsive" style="margin-top: 1rem; margin-bottom: 1.5rem;">
        <table class="table">
          <thead>
            <tr>
              <th>Component Item</th>
              <th>Unit</th>
              <th>Calculated Req Qty</th>
              <th>Available in Store</th>
              <th>Quantity to Issue</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($components as $idx => $c): ?>
              <?php
                $stk = get_stock_balance($c['component_item_id'], $warehouses[0]['id'] ?? 1, $company_id);
              ?>
              <tr>
                <td>
                  <strong><?= e($c['item_code']) ?></strong>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($c['item_name']) ?></div>
                  <input type="hidden" name="item_id[]" value="<?= $c['component_item_id'] ?>">
                  <input type="hidden" name="required_qty[]" value="<?= $c['total_required_qty'] ?>">
                  <input type="hidden" name="unit_cost[]" value="<?= $c['standard_cost'] ?>">
                </td>
                <td><?= e($c['unit_symbol']) ?></td>
                <td><strong><?= format_qty($c['total_required_qty']) ?></strong></td>
                <td>
                  <span style="font-weight: 600; color: <?= ($stk['available_qty'] >= $c['total_required_qty']) ? 'var(--success)' : 'var(--danger)' ?>;">
                    <?= format_qty($stk['available_qty']) ?>
                  </span>
                </td>
                <td style="max-width: 150px;">
                  <input type="number" step="0.0001" min="0" name="issued_qty[]" class="form-control" value="<?= $c['total_required_qty'] ?>" required>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="form-group">
        <label class="form-label" for="notes">Issue Voucher Notes</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Full batch raw material issue for shift 1"></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Authorize & Post Material Issue</button>
        <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo_id ?>" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
