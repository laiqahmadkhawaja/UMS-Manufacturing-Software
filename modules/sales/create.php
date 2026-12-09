<?php
$page_title = 'Create Sales Order';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('sales', 'create');

$db = get_db_connection();
$company_id = current_company_id();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $customer_id   = (int)($_POST['customer_id'] ?? 0);
    $order_date    = trim($_POST['order_date'] ?? date('Y-m-d'));
    $delivery_date = trim($_POST['delivery_date'] ?? date('Y-m-d', strtotime('+10 days')));
    $notes         = trim($_POST['notes'] ?? '');

    $item_ids      = $_POST['item_id'] ?? [];
    $qtys          = $_POST['qty'] ?? [];
    $prices        = $_POST['price'] ?? [];

    if ($customer_id <= 0) $errors[] = "Please select a customer.";

    $lines_to_add = [];
    $subtotal = 0.0;

    for ($i = 0; $i < count($item_ids); $i++) {
        $it_id = (int)$item_ids[$i];
        $qty   = (float)($qtys[$i] ?? 0);
        $prc   = (float)($prices[$i] ?? 0);

        if ($it_id > 0 && $qty > 0) {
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
        $errors[] = "Please add at least one finished item line.";
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $so_number = generate_doc_number('sales_order', $company_id);

            $insSo = $db->prepare("
                INSERT INTO sales_orders (
                    company_id, so_number, customer_id, order_date, delivery_date,
                    subtotal, tax_amount, discount_amount, grand_total,
                    status, notes, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, 'confirmed', ?, ?, NOW())
            ");
            $insSo->execute([
                $company_id, $so_number, $customer_id, $order_date, $delivery_date,
                $subtotal, $subtotal, $notes, current_user_id()
            ]);
            $so_id = $db->lastInsertId();

            $insLine = $db->prepare("
                INSERT INTO sales_order_items (sales_order_id, item_id, ordered_qty, dispatched_qty, unit_price, tax_percent, total_price)
                VALUES (?, ?, ?, 0, ?, 0, ?)
            ");
            foreach ($lines_to_add as $l) {
                $insLine->execute([$so_id, $l['item_id'], $l['qty'], $l['price'], $l['line_total']]);
            }

            sync_party_balance($customer_id, $company_id);

            $db->commit();
            log_audit('sales', 'create_so', $so_id, "Created Sales Order {$so_number} for {$subtotal}");
            set_flash('success', "Sales Order {$so_number} confirmed successfully.");
            redirect(APP_URL . "/modules/sales/index.php");
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error saving Sales Order: " . $e->getMessage();
        }
    }
}

$customers = $db->query("SELECT id, party_name, party_code, credit_limit, current_balance FROM parties WHERE company_id = {$company_id} AND party_type IN ('customer', 'both') AND status = 'active' ORDER BY party_name ASC")->fetchAll();
$items = $db->query("SELECT id, item_code, item_name, selling_price FROM items WHERE company_id = {$company_id} AND item_type IN ('finished_good', 'semi_finished', 'service') AND status = 'active' ORDER BY item_code ASC")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Create Sales Order</h1>
    <p class="page-subtitle">Register wholesale or customer production contract orders</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/sales/index.php" class="btn btn-secondary">Back to Sales</a>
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

<form method="POST" action="<?= APP_URL ?>/modules/sales/create.php">
  <?= csrf_field() ?>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">1. Customer & Delivery Schedule</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="customer_id">Customer <span style="color:var(--danger)">*</span></label>
          <select id="customer_id" name="customer_id" class="form-select" required>
            <option value="">-- Choose Customer --</option>
            <?php foreach ($customers as $c): ?>
              <option value="<?= $c['id'] ?>">
                <?= e($c['party_name']) ?> (Limit: <?= format_currency($c['credit_limit']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="order_date">Order Date</label>
          <input type="date" id="order_date" name="order_date" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="delivery_date">Required Delivery Date</label>
          <input type="date" id="delivery_date" name="delivery_date" class="form-control" value="<?= date('Y-m-d', strtotime('+10 days')) ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">2. Products & Pricing</h2>
      <button type="button" class="btn btn-sm btn-secondary" onclick="addSalesRow()">+ Add Product Row</button>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table" id="salesTable">
          <thead>
            <tr>
              <th style="width: 50%;">Product SKU</th>
              <th style="width: 20%;">Quantity</th>
              <th style="width: 20%;">Unit Selling Price</th>
              <th style="width: 10%;">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <select name="item_id[]" class="form-select" required>
                  <option value="">-- Choose Finished Product --</option>
                  <?php foreach ($items as $it): ?>
                    <option value="<?= $it['id'] ?>">
                      <?= e($it['item_code']) ?> - <?= e($it['item_name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <input type="number" step="0.0001" min="0.0001" name="qty[]" class="form-control" placeholder="10.0" required>
              </td>
              <td>
                <input type="number" step="0.01" min="0" name="price[]" class="form-control" placeholder="24500.00" required>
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
        <label class="form-label" for="notes">Delivery / Billing Instructions</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Deliver to client warehouse location with delivery challan..."></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Confirm Sales Order</button>
        <a href="<?= APP_URL ?>/modules/sales/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </div>
  </div>
</form>

<script>
function addSalesRow() {
  const table = document.getElementById('salesTable').querySelector('tbody');
  const firstRow = table.querySelector('tr');
  const newRow = firstRow.cloneNode(true);
  newRow.querySelectorAll('input').forEach(i => i.value = '');
  table.appendChild(newRow);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
