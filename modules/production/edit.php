<?php
$page_title = 'Edit Manufacturing Order';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('production', 'create');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT mo.*, i.item_code, i.item_name, u.unit_symbol, b.bom_number
    FROM manufacturing_orders mo
    JOIN items i ON mo.product_item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN boms b ON mo.bom_id = b.id
    WHERE mo.id = ? AND mo.company_id = ?
");
$stmt->execute([$id, $company_id]);
$mo = $stmt->fetch();

if (!$mo) {
    set_flash('error', "Manufacturing Order not found.");
    redirect(APP_URL . "/modules/production/index.php");
}

if ($mo['status'] === 'completed') {
    set_flash('error', "Completed manufacturing orders cannot be edited.");
    redirect(APP_URL . "/modules/production/view.php?id=" . $id);
}

$warehouses = $db->query("
    SELECT id, warehouse_name, warehouse_code 
    FROM warehouses 
    WHERE company_id = {$company_id} AND status = 'active'
    ORDER BY warehouse_name ASC
")->fetchAll();

$factories = $db->query("SELECT id, factory_name FROM factories WHERE company_id = {$company_id} AND status = 'active'")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $planned_qty         = (float)($_POST['planned_qty'] ?? 0);
    $target_warehouse_id = (int)($_POST['target_warehouse_id'] ?? 0);
    $factory_id          = !empty($_POST['factory_id']) ? (int)$_POST['factory_id'] : null;
    $planned_start_date  = trim($_POST['planned_start_date'] ?? date('Y-m-d'));
    $planned_end_date    = trim($_POST['planned_end_date'] ?? date('Y-m-d'));
    $priority            = trim($_POST['priority'] ?? 'medium');
    $status              = trim($_POST['status'] ?? $mo['status']);
    $notes               = trim($_POST['notes'] ?? '');

    if ($planned_qty <= 0) $errors[] = "Planned production quantity must be greater than zero.";
    if ($planned_qty < (float)$mo['produced_qty']) {
        $errors[] = "Planned quantity cannot be less than already produced quantity (" . format_qty($mo['produced_qty']) . ").";
    }
    if ($target_warehouse_id <= 0) $errors[] = "Please select target finished goods warehouse.";

    if (empty($errors)) {
        try {
            $upd = $db->prepare("
                UPDATE manufacturing_orders
                SET planned_qty = ?, target_warehouse_id = ?, factory_id = ?,
                    planned_start_date = ?, planned_end_date = ?, priority = ?,
                    status = ?, notes = ?, updated_at = NOW()
                WHERE id = ? AND company_id = ?
            ");
            $upd->execute([
                $planned_qty, $target_warehouse_id, $factory_id,
                $planned_start_date, $planned_end_date, $priority,
                $status, $notes,
                $id, $company_id
            ]);

            log_audit('production', 'edit', $id, "Updated Manufacturing Order {$mo['order_number']} (Qty: {$planned_qty}, Status: {$status})");
            set_flash('success', "Manufacturing Order {$mo['order_number']} updated successfully.");
            redirect(APP_URL . "/modules/production/view.php?id=" . $id);
        } catch (Exception $e) {
            $errors[] = "Error updating order: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Edit Order: <?= e($mo['order_number']) ?></h1>
    <p class="page-subtitle"><?= e($mo['item_code']) ?> - <?= e($mo['item_name']) ?> &bull; BOM: <?= e($mo['bom_number']) ?></p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo['id'] ?>" class="btn btn-secondary">
      <span>⬅ Back to Order Details</span>
    </a>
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

<div class="card" style="max-width: 850px;">
  <div class="card-body">
    <form method="POST" action="<?= APP_URL ?>/modules/production/edit.php?id=<?= $mo['id'] ?>">
      <?= csrf_field() ?>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label">Product to Manufacture</label>
          <input type="text" class="form-control" value="<?= e($mo['item_code']) ?> - <?= e($mo['item_name']) ?>" disabled style="background:#f1f5f9;">
        </div>

        <div class="form-group">
          <label class="form-label">Bill of Materials (BOM)</label>
          <input type="text" class="form-control" value="<?= e($mo['bom_number']) ?>" disabled style="background:#f1f5f9;">
        </div>
      </div>

      <div class="form-row form-row-3" style="margin-top: 1rem;">
        <div class="form-group">
          <label class="form-label" for="planned_qty">Planned Batch Output (<?= e($mo['unit_symbol']) ?>) <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.0001" min="0.0001" id="planned_qty" name="planned_qty" class="form-control" value="<?= e($mo['planned_qty']) ?>" required>
          <?php if ($mo['produced_qty'] > 0): ?>
            <small style="color:var(--text-muted); font-size:0.75rem;">Produced so far: <?= format_qty($mo['produced_qty']) ?> <?= e($mo['unit_symbol']) ?></small>
          <?php endif; ?>
        </div>

        <div class="form-group">
          <label class="form-label" for="target_warehouse_id">Target FG Warehouse <span style="color:var(--danger)">*</span></label>
          <select id="target_warehouse_id" name="target_warehouse_id" class="form-select" required>
            <?php foreach ($warehouses as $w): ?>
              <option value="<?= $w['id'] ?>" <?= ($mo['target_warehouse_id'] == $w['id']) ? 'selected' : '' ?>>
                <?= e($w['warehouse_code']) ?> - <?= e($w['warehouse_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="priority">Priority</label>
          <select id="priority" name="priority" class="form-select">
            <option value="low" <?= ($mo['priority'] === 'low') ? 'selected' : '' ?>>Low</option>
            <option value="medium" <?= ($mo['priority'] === 'medium') ? 'selected' : '' ?>>Medium</option>
            <option value="high" <?= ($mo['priority'] === 'high') ? 'selected' : '' ?>>High</option>
            <option value="urgent" <?= ($mo['priority'] === 'urgent') ? 'selected' : '' ?>>Urgent</option>
          </select>
        </div>
      </div>

      <div class="form-row form-row-3" style="margin-top: 1rem;">
        <div class="form-group">
          <label class="form-label" for="planned_start_date">Production Start Date</label>
          <input type="date" id="planned_start_date" name="planned_start_date" class="form-control" value="<?= e($mo['planned_start_date']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="planned_end_date">Target Completion Date</label>
          <input type="date" id="planned_end_date" name="planned_end_date" class="form-control" value="<?= e($mo['planned_end_date']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="status">Order Status</label>
          <select id="status" name="status" class="form-select">
            <option value="draft" <?= ($mo['status'] === 'draft') ? 'selected' : '' ?>>Draft</option>
            <option value="approved" <?= ($mo['status'] === 'approved') ? 'selected' : '' ?>>Approved</option>
            <option value="in_progress" <?= ($mo['status'] === 'in_progress') ? 'selected' : '' ?>>In Progress</option>
            <option value="cancelled" <?= ($mo['status'] === 'cancelled') ? 'selected' : '' ?>>Cancelled</option>
          </select>
        </div>
      </div>

      <?php if (!empty($factories)): ?>
      <div class="form-group" style="margin-top: 1rem;">
        <label class="form-label" for="factory_id">Production Plant / Factory</label>
        <select id="factory_id" name="factory_id" class="form-select">
          <option value="">-- Main Facility --</option>
          <?php foreach ($factories as $f): ?>
            <option value="<?= $f['id'] ?>" <?= ($mo['factory_id'] == $f['id']) ? 'selected' : '' ?>>
              <?= e($f['factory_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="form-group" style="margin-top: 1rem;">
        <label class="form-label" for="notes">Supervisor / Shopfloor Special Instructions</label>
        <textarea id="notes" name="notes" class="form-control" rows="3" placeholder="Batch tracking, machine allocation, shift details..."><?= e($mo['notes']) ?></textarea>
      </div>

      <div style="margin-top: 2rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary" style="padding: 0.6rem 2rem;">Save Order Changes</button>
        <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo['id'] ?>" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
