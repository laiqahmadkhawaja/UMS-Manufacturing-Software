<?php
$page_title = 'Create Purchase Order';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('purchases', 'create');

$db = get_db_connection();
$company_id = current_company_id();

$suppliers = $db->query("SELECT id, party_name, party_code FROM parties WHERE company_id = {$company_id} AND party_type IN ('supplier', 'both') AND status = 'active' ORDER BY party_name ASC")->fetchAll();
$warehouses = $db->query("SELECT id, warehouse_name, warehouse_code FROM warehouses WHERE company_id = {$company_id} AND status = 'active' ORDER BY warehouse_name ASC")->fetchAll();
$items = $db->query("SELECT id, item_code, item_name, standard_cost FROM items WHERE company_id = {$company_id} AND status = 'active' ORDER BY item_code ASC")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $supplier_id  = (int)($_POST['supplier_id'] ?? 0);
    $warehouse_id = (int)($_POST['warehouse_id'] ?? 0);
    $po_date      = trim($_POST['po_date'] ?? date('Y-m-d'));
    $due_date     = trim($_POST['delivery_due_date'] ?? date('Y-m-d', strtotime('+7 days')));
    $notes        = trim($_POST['notes'] ?? '');

    $item_ids     = $_POST['item_id'] ?? [];
    $qtys         = $_POST['qty'] ?? [];
    $prices       = $_POST['price'] ?? [];

    if ($supplier_id <= 0) $errors[] = "Please select a supplier.";
    if ($warehouse_id <= 0) $errors[] = "Please select a receiving warehouse.";

    $lines_to_add = [];
    $subtotal = 0.0;

    for ($i = 0; $i < count($item_ids); $i++) {
        $it_id = (int)$item_ids[$i];
        $qty   = (float)($qtys[$i] ?? 0);
        $prc   = (float)($prices[$i] ?? 0);

        if ($it_id > 0 && $qty > 0 && $prc >= 0) {
            $line_total = $qty * $prc;
            $subtotal += $line_total;
            $lines_to_add[] = [
                'item_id'    => $it_id,
                'qty'        => $qty,
                'price'      => $prc,
                'line_total' => $line_total
            ];
        }
    }

    if (empty($lines_to_add)) {
        $errors[] = "Please add at least one line item with valid quantity and price.";
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $po_number = generate_doc_number('purchase_order', $company_id);

            $insPo = $db->prepare("
                INSERT INTO purchase_orders (
                    company_id, po_number, supplier_id, po_date, delivery_due_date,
                    warehouse_id, subtotal, tax_amount, discount_amount, grand_total,
                    status, notes, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, ?, 'approved', ?, ?, NOW())
            ");
            $insPo->execute([
                $company_id, $po_number, $supplier_id, $po_date, $due_date,
                $warehouse_id, $subtotal, $subtotal, $notes, current_user()['id']
            ]);
            $po_id = $db->lastInsertId();

            $insLine = $db->prepare("
                INSERT INTO purchase_order_items (purchase_order_id, item_id, ordered_qty, received_qty, unit_price, tax_percent, total_price)
                VALUES (?, ?, ?, 0, ?, 0, ?)
            ");
            foreach ($lines_to_add as $l) {
                $insLine->execute([$po_id, $l['item_id'], $l['qty'], $l['price'], $l['line_total']]);
            }

            sync_party_balance($supplier_id, $company_id);

            $db->commit();
            log_audit('purchases', 'create_po', $po_id, "Created PO {$po_number} for total {$subtotal}");
            set_flash('success', "Purchase Order {$po_number} created successfully.");
            redirect(APP_URL . "/modules/purchases/index.php");
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error creating PO: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Create Purchase Order</h1>
    <p class="page-subtitle">Procure raw materials, parts, and consumables from authorized suppliers</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/purchases/index.php" class="btn btn-secondary">Back to PO List</a>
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

<form method="POST" action="<?= APP_URL ?>/modules/purchases/create.php">
  <?= csrf_field() ?>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">1. Supplier & Terms</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="supplier_id">Supplier <span style="color:var(--danger)">*</span></label>
          <select id="supplier_id" name="supplier_id" class="form-select" required>
            <option value="">-- Select Supplier --</option>
            <?php foreach ($suppliers as $s): ?>
              <option value="<?= $s['id'] ?>"><?= e($s['party_name']) ?> (<?= e($s['party_code']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="warehouse_id">Receiving Warehouse <span style="color:var(--danger)">*</span></label>
          <select id="warehouse_id" name="warehouse_id" class="form-select" required>
            <option value="">-- Select Receiving Store --</option>
            <?php foreach ($warehouses as $wh): ?>
              <option value="<?= $wh['id'] ?>"><?= e($wh['warehouse_name']) ?> (<?= e($wh['warehouse_code']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="delivery_due_date">Expected Delivery Date</label>
          <input type="date" id="delivery_due_date" name="delivery_due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">2. Order Items</h2>
      <button type="button" class="btn btn-sm btn-secondary" onclick="addPoRow()">+ Add Item Row</button>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table" id="poTable">
          <thead>
            <tr>
              <th style="width: 50%;">Item SKU</th>
              <th style="width: 20%;">Quantity</th>
              <th style="width: 20%;">Unit Price</th>
              <th style="width: 10%;">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <select name="item_id[]" class="form-select" required>
                  <option value="">-- Select Item --</option>
                  <?php foreach ($items as $it): ?>
                    <option value="<?= $it['id'] ?>" data-price="<?= $it['standard_cost'] ?>">
                      <?= e($it['item_code']) ?> - <?= e($it['item_name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <input type="number" step="0.0001" min="0.0001" name="qty[]" class="form-control" placeholder="10.0" required>
              </td>
              <td>
                <input type="number" step="0.01" min="0" name="price[]" class="form-control" placeholder="0.00" required>
              </td>
              <td>
                <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">Remove</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <div class="form-group">
        <label class="form-label" for="notes">Delivery / Contract Remarks</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Standard 30-day payment terms following quality acceptance."></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Generate Purchase Order</button>
        <a href="<?= APP_URL ?>/modules/purchases/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </div>
  </div>
</form>

<script>
function addPoRow() {
  const table = document.getElementById('poTable').querySelector('tbody');
  const firstRow = table.querySelector('tr');
  const newRow = firstRow.cloneNode(true);
  newRow.querySelectorAll('input').forEach(i => i.value = '');
  table.appendChild(newRow);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
