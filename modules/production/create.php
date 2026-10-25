<?php
$page_title = 'Create Manufacturing Order';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('production', 'create');

$db = get_db_connection();
$company_id = current_company_id();
$default_bom_id = (int)($_GET['bom_id'] ?? 0);

$boms = $db->query("
    SELECT b.id, b.bom_number, b.bom_version, i.id as item_id, i.item_code, i.item_name, u.unit_symbol
    FROM boms b
    JOIN items i ON b.output_item_id = i.id
    JOIN units u ON b.output_unit_id = u.id
    WHERE b.company_id = {$company_id} AND b.status = 'active'
    ORDER BY b.id DESC
")->fetchAll();

$warehouses = $db->query("
    SELECT id, warehouse_name, warehouse_code 
    FROM warehouses 
    WHERE company_id = {$company_id} AND warehouse_type IN ('finished_goods', 'general') AND status = 'active'
    ORDER BY id ASC
")->fetchAll();

$factories = $db->query("SELECT id, factory_name FROM factories WHERE company_id = {$company_id} AND status = 'active'")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $bom_id              = (int)($_POST['bom_id'] ?? 0);
    $planned_qty         = (float)($_POST['planned_qty'] ?? 0);
    $target_warehouse_id = (int)($_POST['target_warehouse_id'] ?? 0);
    $factory_id          = !empty($_POST['factory_id']) ? (int)$_POST['factory_id'] : null;
    $planned_start_date  = trim($_POST['planned_start_date'] ?? date('Y-m-d'));
    $planned_end_date    = trim($_POST['planned_end_date'] ?? date('Y-m-d', strtotime('+7 days')));
    $priority            = trim($_POST['priority'] ?? 'medium');
    $notes               = trim($_POST['notes'] ?? '');

    if ($bom_id <= 0) $errors[] = "Please select a valid Bill of Materials.";
    if ($planned_qty <= 0) $errors[] = "Planned production quantity must be greater than zero.";
    if ($target_warehouse_id <= 0) $errors[] = "Please select target finished goods warehouse.";

    if (empty($errors)) {
        try {
            // Fetch output item from BOM
            $bStmt = $db->prepare("SELECT output_item_id FROM boms WHERE id = ?");
            $bStmt->execute([$bom_id]);
            $output_item_id = (int)$bStmt->fetchColumn();

            $order_number = generate_doc_number('manufacturing_order', $company_id);

            $insert = $db->prepare("
                INSERT INTO manufacturing_orders (
                    company_id, order_number, product_item_id, bom_id, factory_id,
                    target_warehouse_id, planned_qty, produced_qty, rejected_qty, scrap_qty,
                    planned_start_date, planned_end_date, priority, status, notes,
                    created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?, 'approved', ?, ?, NOW())
            ");
            $insert->execute([
                $company_id, $order_number, $output_item_id, $bom_id, $factory_id,
                $target_warehouse_id, $planned_qty, $planned_start_date, $planned_end_date,
                $priority, $notes, current_user()['id']
            ]);
            $mo_id = $db->lastInsertId();

            log_audit('production', 'create', $mo_id, "Created Manufacturing Order {$order_number} for {$planned_qty} units");
            set_flash('success', "Manufacturing Order {$order_number} created and approved.");
            header("Location: " . APP_URL . "/modules/production/view.php?id=" . $mo_id);
            exit;
        } catch (Exception $e) {
            $errors[] = "Error creating MO: " . $e->getMessage();
        }
    }
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Create Manufacturing Order</h1>
    <p class="page-subtitle">Schedule a production run based on an approved Bill of Materials</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/production/index.php" class="btn btn-secondary">Back to Orders</a>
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
    <form method="POST" action="<?= APP_URL ?>/modules/production/create.php">
      <?= csrf_field() ?>

      <div class="form-group">
        <label class="form-label" for="bom_id">Approved Bill of Materials (BOM) <span style="color:var(--danger)">*</span></label>
        <select id="bom_id" name="bom_id" class="form-select" required>
          <option value="">-- Choose BOM --</option>
          <?php foreach ($boms as $b): ?>
            <option value="<?= $b['id'] ?>" <?= (($default_bom_id === (int)$b['id']) || (($_POST['bom_id'] ?? '') == $b['id'])) ? 'selected' : '' ?>>
              <?= e($b['bom_number']) ?> (v<?= e($b['bom_version']) ?>) &bull; <?= e($b['item_code']) ?> - <?= e($b['item_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="planned_qty">Planned Production Quantity <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.0001" min="0.0001" id="planned_qty" name="planned_qty" class="form-control" placeholder="e.g. 50" required value="<?= e($_POST['planned_qty'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="target_warehouse_id">Target Finished Goods Warehouse <span style="color:var(--danger)">*</span></label>
          <select id="target_warehouse_id" name="target_warehouse_id" class="form-select" required>
            <option value="">-- Select FG Warehouse --</option>
            <?php foreach ($warehouses as $wh): ?>
              <option value="<?= $wh['id'] ?>" <?= (($_POST['target_warehouse_id'] ?? '') == $wh['id']) ? 'selected' : '' ?>>
                <?= e($wh['warehouse_name']) ?> (<?= e($wh['warehouse_code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="planned_start_date">Scheduled Start Date</label>
          <input type="date" id="planned_start_date" name="planned_start_date" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="planned_end_date">Scheduled Completion Date</label>
          <input type="date" id="planned_end_date" name="planned_end_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="priority">Priority</label>
          <select id="priority" name="priority" class="form-select">
            <option value="low">Low</option>
            <option value="medium" selected>Medium</option>
            <option value="high">High</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="notes">Production Notes / Work Order Instructions</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Priority customer order or stock replenishment batch..."><?= e($_POST['notes'] ?? '') ?></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Create & Approve Order</button>
        <a href="<?= APP_URL ?>/modules/production/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
