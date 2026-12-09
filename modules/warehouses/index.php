<?php
$page_title = 'Warehouse Management';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('inventory', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// Handle Delete with Strict Dependency Check
if (isset($_GET['delete_id'])) {
    validate_csrf_request();
    require_permission('inventory', 'adjust');

    $del_id = (int)$_GET['delete_id'];

    $whStmt = $db->prepare("SELECT warehouse_code, warehouse_name FROM warehouses WHERE id = ? AND company_id = ?");
    $whStmt->execute([$del_id, $company_id]);
    $wh = $whStmt->fetch();

    if (!$wh) {
        set_flash('error', "Warehouse not found.");
    } else {
        $deps = [];

        // Check stock balances
        $chkStock = $db->prepare("SELECT COUNT(*) FROM stock_balances WHERE warehouse_id = ? AND physical_qty > 0 AND company_id = ?");
        $chkStock->execute([$del_id, $company_id]);
        $stockLines = (int)$chkStock->fetchColumn();
        if ($stockLines > 0) $deps[] = "{$stockLines} item(s) with physical stock on hand";

        // Check stock movements
        $chkMoves = $db->prepare("SELECT COUNT(*) FROM stock_movements WHERE warehouse_id = ? AND company_id = ?");
        $chkMoves->execute([$del_id, $company_id]);
        $moves = (int)$chkMoves->fetchColumn();
        if ($moves > 0) $deps[] = "{$moves} stock ledger movement(s)";

        // Check manufacturing orders
        $chkMO = $db->prepare("SELECT COUNT(*) FROM manufacturing_orders WHERE target_warehouse_id = ? AND company_id = ?");
        $chkMO->execute([$del_id, $company_id]);
        $mos = (int)$chkMO->fetchColumn();
        if ($mos > 0) $deps[] = "{$mos} manufacturing order(s)";

        // Check purchase orders
        $chkPO = $db->prepare("SELECT COUNT(*) FROM purchase_orders WHERE warehouse_id = ? AND company_id = ?");
        $chkPO->execute([$del_id, $company_id]);
        $pos = (int)$chkPO->fetchColumn();
        if ($pos > 0) $deps[] = "{$pos} purchase order(s)";

        // Check items default warehouse
        $chkItems = $db->prepare("SELECT COUNT(*) FROM items WHERE default_warehouse_id = ? AND company_id = ?");
        $chkItems->execute([$del_id, $company_id]);
        $defItems = (int)$chkItems->fetchColumn();
        if ($defItems > 0) $deps[] = "default warehouse for {$defItems} item(s)";

        if (!empty($deps)) {
            set_flash('error', "Cannot delete warehouse '{$wh['warehouse_code']}': Dependent on " . implode(', ', $deps) . ". You can deactivate it instead.");
        } else {
            // Safe to delete! Clean zero stock balances if any
            $db->prepare("DELETE FROM stock_balances WHERE warehouse_id = ? AND company_id = ?")->execute([$del_id, $company_id]);
            $del = $db->prepare("DELETE FROM warehouses WHERE id = ? AND company_id = ?");
            $del->execute([$del_id, $company_id]);
            log_audit('warehouses', 'delete', $del_id, "Deleted independent warehouse {$wh['warehouse_code']}");
            set_flash('success', "Warehouse '{$wh['warehouse_code']}' deleted successfully.");
        }
    }
    redirect(APP_URL . "/modules/warehouses/index.php");
}

// Handle Add / Edit POST
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    require_permission('inventory', 'adjust');

    $wh_id          = (int)($_POST['warehouse_id'] ?? 0);
    $warehouse_name = trim($_POST['warehouse_name'] ?? '');
    $warehouse_code = strtoupper(trim($_POST['warehouse_code'] ?? ''));
    $warehouse_type = trim($_POST['warehouse_type'] ?? 'general');
    $branch_id      = !empty($_POST['branch_id']) ? (int)$_POST['branch_id'] : null;
    $address        = trim($_POST['address'] ?? '');
    $status         = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    $valid_types = ['raw_material', 'wip', 'finished_goods', 'quarantine', 'scrap', 'subcontractor', 'general'];
    if (!in_array($warehouse_type, $valid_types)) $warehouse_type = 'general';

    if (empty($warehouse_name)) $errors[] = "Warehouse Name is required.";
    if (empty($warehouse_code)) {
        $warehouse_code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $warehouse_name), 0, 8));
    }

    if (empty($errors)) {
        if ($wh_id > 0) {
            // Update
            $chk = $db->prepare("SELECT id FROM warehouses WHERE company_id = ? AND warehouse_code = ? AND id != ?");
            $chk->execute([$company_id, $warehouse_code, $wh_id]);
            if ($chk->fetch()) {
                $errors[] = "Warehouse code '{$warehouse_code}' is already in use.";
            } else {
                $upd = $db->prepare("
                    UPDATE warehouses
                    SET warehouse_name = ?, warehouse_code = ?, warehouse_type = ?, branch_id = ?, address = ?, status = ?
                    WHERE id = ? AND company_id = ?
                ");
                $upd->execute([$warehouse_name, $warehouse_code, $warehouse_type, $branch_id, $address, $status, $wh_id, $company_id]);
                log_audit('warehouses', 'edit', $wh_id, "Updated warehouse {$warehouse_code}");
                set_flash('success', "Warehouse '{$warehouse_code}' updated successfully.");
                redirect(APP_URL . "/modules/warehouses/index.php");
            }
        } else {
            // Insert
            $chk = $db->prepare("SELECT id FROM warehouses WHERE company_id = ? AND warehouse_code = ?");
            $chk->execute([$company_id, $warehouse_code]);
            if ($chk->fetch()) {
                $errors[] = "Warehouse code '{$warehouse_code}' already exists.";
            } else {
                $ins = $db->prepare("
                    INSERT INTO warehouses (company_id, branch_id, warehouse_code, warehouse_name, warehouse_type, address, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $ins->execute([$company_id, $branch_id, $warehouse_code, $warehouse_name, $warehouse_type, $address, $status]);
                $new_id = $db->lastInsertId();
                log_audit('warehouses', 'create', $new_id, "Created warehouse {$warehouse_code}");
                set_flash('success', "Warehouse '{$warehouse_code}' created successfully.");
                redirect(APP_URL . "/modules/warehouses/index.php");
            }
        }
    }
}

// Fetch branches for dropdown
$branches = $db->query("SELECT id, branch_name, branch_code FROM branches WHERE company_id = {$company_id} AND status = 'active' ORDER BY is_head_office DESC, branch_name ASC")->fetchAll();

// Fetch list with stock count and valuation
$query = "
    SELECT w.*, b.branch_name,
           COUNT(DISTINCT sb.item_id) as items_in_stock,
           COALESCE(SUM(sb.total_value), 0) as total_valuation
    FROM warehouses w
    LEFT JOIN branches b ON w.branch_id = b.id
    LEFT JOIN stock_balances sb ON w.id = sb.warehouse_id AND sb.company_id = w.company_id AND sb.physical_qty > 0
    WHERE w.company_id = ?
    GROUP BY w.id
    ORDER BY w.warehouse_name ASC
";
$stmt = $db->prepare($query);
$stmt->execute([$company_id]);
$warehouses = $stmt->fetchAll();

$wh_types = [
    'raw_material'   => 'Raw Material Store',
    'wip'            => 'Shopfloor Work-in-Progress',
    'finished_goods' => 'Finished Goods Warehouse',
    'quarantine'     => 'Quality Quarantine Bay',
    'scrap'          => 'Scrap & By-Product Yard',
    'subcontractor'  => 'Subcontractor Facility',
    'general'        => 'General Storage'
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Warehouse Management</h1>
    <p class="page-subtitle">Configure raw material storage, WIP holding bays, and finished goods distribution warehouses</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="openAddModal()">
      <span>➕ Create Warehouse</span>
    </button>
    <a href="<?= APP_URL ?>/modules/inventory/index.php" class="btn btn-secondary">
      <span>📦 Warehouse Stock</span>
    </a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul style="margin:0; padding-left:1.25rem;">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<!-- Inline Expandable Form: Add / Edit Warehouse -->
<div id="warehouseFormSection" class="card" style="display:none; margin-bottom:1.5rem; border:1px solid #3b82f6; box-shadow:0 4px 16px rgba(59,130,246,0.12);">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(59,130,246,0.04); border-bottom:1px solid rgba(59,130,246,0.15);">
    <h3 class="card-title" id="formTitle" style="color:#1d4ed8; margin:0;">➕ Add Warehouse</h3>
    <button type="button" class="btn btn-sm btn-secondary" onclick="hideWarehouseForm()">✕ Cancel</button>
  </div>
  <form method="POST" action="<?= APP_URL ?>/modules/warehouses/index.php">
    <?= csrf_field() ?>
    <input type="hidden" name="warehouse_id" id="form_warehouse_id" value="0">
    <div class="card-body">
      <div class="form-group" style="margin-bottom:1rem;">
        <label class="form-label">Warehouse Name *</label>
        <input type="text" name="warehouse_name" id="form_warehouse_name" class="form-control" required placeholder="e.g. Raw Material Storage Bay A">
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Warehouse Code</label>
          <input type="text" name="warehouse_code" id="form_warehouse_code" class="form-control" placeholder="e.g. WH-RAW-A">
        </div>
        <div class="form-group">
          <label class="form-label">Warehouse Type *</label>
          <select name="warehouse_type" id="form_warehouse_type" class="form-control" required>
            <?php foreach ($wh_types as $val => $lbl): ?>
              <option value="<?= e($val) ?>"><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Branch / Plant</label>
          <select name="branch_id" id="form_branch_id" class="form-control">
            <option value="">-- Central / No Specific Branch --</option>
            <?php foreach ($branches as $br): ?>
              <option value="<?= $br['id'] ?>"><?= e($br['branch_name']) ?> (<?= e($br['branch_code']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Status *</label>
          <select name="status" id="form_status" class="form-control" required>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Physical Address / Notes</label>
        <textarea name="address" id="form_address" class="form-control" rows="2" placeholder="Floor, building, bay location..."></textarea>
      </div>
    </div>
    <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
      <button type="button" class="btn btn-secondary" onclick="hideWarehouseForm()">Cancel</button>
      <button type="submit" class="btn btn-primary" id="formSubmitBtn">Save Warehouse</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h2 class="card-title">Storage Warehouses & Facilities</h2>
    <span style="font-size:0.875rem; color:var(--text-muted);"><?= count($warehouses) ?> warehouse(s) configured</span>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Code</th>
          <th>Warehouse Name</th>
          <th>Type / Role</th>
          <th>Branch / Plant</th>
          <th>Stock Lines</th>
          <th>Valuation</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($warehouses)): ?>
          <tr><td colspan="8" style="text-align:center; padding:2rem; color:var(--text-muted);">No warehouses configured.</td></tr>
        <?php else: foreach ($warehouses as $w): ?>
          <tr>
            <td><code><?= e($w['warehouse_code']) ?></code></td>
            <td>
              <strong><?= e($w['warehouse_name']) ?></strong>
              <?php if ($w['address']): ?>
                <div style="font-size:0.75rem; color:var(--text-muted);"><?= e($w['address']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge badge-info"><?= e($wh_types[$w['warehouse_type']] ?? $w['warehouse_type']) ?></span>
            </td>
            <td><?= e($w['branch_name'] ?: 'Central / All') ?></td>
            <td><strong><?= (int)$w['items_in_stock'] ?></strong> items</td>
            <td><?= format_currency($w['total_valuation']) ?></td>
            <td>
              <span class="badge badge-<?= $w['status'] === 'active' ? 'success' : 'secondary' ?>">
                <?= ucfirst($w['status']) ?>
              </span>
            </td>
            <td>
              <div style="display:flex; gap:0.25rem;">
                <button type="button" class="btn btn-sm btn-secondary" onclick='openEditModal(<?= json_encode($w) ?>)'>
                  Edit
                </button>
                <a href="<?= APP_URL ?>/modules/warehouses/index.php?delete_id=<?= $w['id'] ?>&csrf_token=<?= csrf_token() ?>" 
                   class="btn btn-sm btn-danger" 
                   onclick="return confirm('Are you sure you want to delete warehouse \'<?= e($w['warehouse_code']) ?>\'? Deletion is blocked if any stock balances or ledger history exists.');">
                  Delete
                </a>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function openAddModal() {
  document.getElementById('formTitle').innerText = '➕ Create Warehouse';
  document.getElementById('formSubmitBtn').innerText = 'Save Warehouse';
  document.getElementById('form_warehouse_id').value = '0';
  document.getElementById('form_warehouse_name').value = '';
  document.getElementById('form_warehouse_code').value = '';
  document.getElementById('form_warehouse_type').value = 'general';
  document.getElementById('form_branch_id').value = '';
  document.getElementById('form_address').value = '';
  document.getElementById('form_status').value = 'active';

  const sec = document.getElementById('warehouseFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('form_warehouse_name').focus(), 150);
}

function openEditModal(w) {
  document.getElementById('formTitle').innerText = '✏️ Edit Warehouse: ' + w.warehouse_code;
  document.getElementById('formSubmitBtn').innerText = 'Update Warehouse';
  document.getElementById('form_warehouse_id').value = w.id;
  document.getElementById('form_warehouse_name').value = w.warehouse_name;
  document.getElementById('form_warehouse_code').value = w.warehouse_code;
  document.getElementById('form_warehouse_type').value = w.warehouse_type;
  document.getElementById('form_branch_id').value = w.branch_id || '';
  document.getElementById('form_address').value = w.address || '';
  document.getElementById('form_status').value = w.status;

  const sec = document.getElementById('warehouseFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('form_warehouse_name').focus(), 150);
}

function hideWarehouseForm() {
  document.getElementById('warehouseFormSection').style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
