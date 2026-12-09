<?php
$page_title = 'Units of Measurement';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('items', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// Handle Delete
if (isset($_REQUEST['delete_id'])) {
    validate_csrf_request();
    require_permission('items', 'delete');

    $del_id = (int)$_REQUEST['delete_id'];

    // Check if items or BOM components use this unit
    $chkItems = $db->prepare("SELECT COUNT(*) FROM items WHERE (base_unit_id = ? OR purchase_unit_id = ? OR consumption_unit_id = ?) AND company_id = ?");
    $chkItems->execute([$del_id, $del_id, $del_id, $company_id]);
    $item_count = (int)$chkItems->fetchColumn();

    $chkBOM = $db->prepare("SELECT COUNT(*) FROM bom_components WHERE unit_id = ?");
    $chkBOM->execute([$del_id]);
    $bom_count = (int)$chkBOM->fetchColumn();

    if ($item_count > 0 || $bom_count > 0) {
        set_flash('error', "Cannot delete unit: In active use by {$item_count} item(s) and {$bom_count} BOM component(s).");
    } else {
        $del = $db->prepare("DELETE FROM units WHERE id = ? AND company_id = ?");
        $del->execute([$del_id, $company_id]);
        log_audit('units', 'delete', $del_id, "Deleted unit ID {$del_id}");
        set_flash('success', "Unit deleted successfully.");
    }
    redirect(APP_URL . "/modules/units/index.php");
}

// Handle Add / Edit
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    require_permission('items', 'create');

    $unit_id      = (int)($_POST['unit_id'] ?? 0);
    $unit_name    = trim($_POST['unit_name'] ?? '');
    $unit_symbol  = trim($_POST['unit_symbol'] ?? '');
    $unit_type    = trim($_POST['unit_type'] ?? 'count');
    $is_base_unit = isset($_POST['is_base_unit']) ? 1 : 0;

    if (empty($unit_name)) $errors[] = "Unit Name is required.";
    if (empty($unit_symbol)) $errors[] = "Unit Symbol is required.";

    if (empty($errors)) {
        if ($unit_id > 0) {
            // Update
            $chk = $db->prepare("SELECT id FROM units WHERE company_id = ? AND unit_symbol = ? AND id != ?");
            $chk->execute([$company_id, $unit_symbol, $unit_id]);
            if ($chk->fetch()) {
                $errors[] = "Unit symbol '{$unit_symbol}' is already in use.";
            } else {
                $upd = $db->prepare("
                    UPDATE units
                    SET unit_name = ?, unit_symbol = ?, unit_type = ?, is_base_unit = ?
                    WHERE id = ? AND company_id = ?
                ");
                $upd->execute([$unit_name, $unit_symbol, $unit_type, $is_base_unit, $unit_id, $company_id]);
                log_audit('units', 'edit', $unit_id, "Updated unit {$unit_name} ({$unit_symbol})");
                set_flash('success', "Unit updated successfully.");
                redirect(APP_URL . "/modules/units/index.php");
            }
        } else {
            // Insert
            $chk = $db->prepare("SELECT id FROM units WHERE company_id = ? AND unit_symbol = ?");
            $chk->execute([$company_id, $unit_symbol]);
            if ($chk->fetch()) {
                $errors[] = "Unit symbol '{$unit_symbol}' already exists.";
            } else {
                $ins = $db->prepare("
                    INSERT INTO units (company_id, unit_name, unit_symbol, unit_type, is_base_unit, created_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $ins->execute([$company_id, $unit_name, $unit_symbol, $unit_type, $is_base_unit]);
                $new_id = $db->lastInsertId();
                log_audit('units', 'create', $new_id, "Created unit {$unit_name} ({$unit_symbol})");
                set_flash('success', "Unit created successfully.");
                redirect(APP_URL . "/modules/units/index.php");
            }
        }
    }
}

// Fetch units with usage count
$units = $db->query("
    SELECT u.*, COUNT(DISTINCT i.id) as item_count
    FROM units u
    LEFT JOIN items i ON u.id = i.base_unit_id AND i.company_id = u.company_id
    WHERE u.company_id = {$company_id}
    GROUP BY u.id
    ORDER BY u.unit_name ASC
")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Units of Measurement (UoM)</h1>
    <p class="page-subtitle">Configure manufacturing measurement metrics (pieces, weights, lengths, volumes, cartons)</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="openAddUnitModal()">
      <span>➕ Create Unit</span>
    </button>
    <a href="<?= APP_URL ?>/modules/items/index.php" class="btn btn-secondary">Item Master</a>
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

<!-- Inline Expandable Form: Add / Edit Unit -->
<div id="unitFormSection" class="card" style="display:none; margin-bottom:1.5rem; border:1px solid #3b82f6; box-shadow:0 4px 16px rgba(59,130,246,0.12);">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(59,130,246,0.04); border-bottom:1px solid rgba(59,130,246,0.15);">
    <h3 class="card-title" id="unitFormTitle" style="color:#1d4ed8; margin:0;">➕ Create Unit</h3>
    <button type="button" class="btn btn-sm btn-secondary" onclick="hideUnitForm()">✕ Cancel</button>
  </div>
  <form method="POST" action="<?= APP_URL ?>/modules/units/index.php">
    <?= csrf_field() ?>
    <input type="hidden" name="unit_id" id="edit_unit_id" value="0">

    <div class="card-body">
      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label" for="u_name">Unit Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="u_name" name="unit_name" class="form-control" placeholder="e.g. Kilograms, Rolls, Packets" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="u_sym">Symbol / Abbr <span style="color:var(--danger)">*</span></label>
          <input type="text" id="u_sym" name="unit_symbol" class="form-control" placeholder="e.g. Kg, Roll, Pk" required>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="u_type">Measurement Type</label>
        <select id="u_type" name="unit_type" class="form-control">
          <option value="count">Count / Quantity</option>
          <option value="weight">Weight (Mass)</option>
          <option value="length">Length</option>
          <option value="volume">Volume (Liquid/Gas)</option>
          <option value="area">Surface Area</option>
        </select>
      </div>

      <div class="form-group" style="margin-top: 0.75rem;">
        <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; cursor: pointer;">
          <input type="checkbox" id="u_base" name="is_base_unit" value="1" checked>
          <span>Eligible as Primary Inventory Base Unit</span>
        </label>
      </div>
    </div>

    <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
      <button type="button" class="btn btn-secondary" onclick="hideUnitForm()">Cancel</button>
      <button type="submit" class="btn btn-primary" id="unitSubmitBtn">Save Unit</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Unit Name</th>
            <th>Symbol</th>
            <th>Dimension / Type</th>
            <th>Base Unit</th>
            <th>Assigned Items</th>
            <th style="text-align: right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($units as $u): ?>
            <tr>
              <td><strong><?= e($u['unit_name']) ?></strong></td>
              <td><code><?= e($u['unit_symbol']) ?></code></td>
              <td>
                <span class="badge badge-secondary" style="text-transform: capitalize;">
                  <?= e($u['unit_type']) ?>
                </span>
              </td>
              <td>
                <span class="badge <?= ($u['is_base_unit']) ? 'badge-success' : 'badge-secondary' ?>">
                  <?= ($u['is_base_unit']) ? 'Yes' : 'No' ?>
                </span>
              </td>
              <td><?= $u['item_count'] ?> Items</td>
              <td style="text-align: right;">
                <button type="button" class="btn btn-sm btn-secondary" onclick='openEditUnitModal(<?= json_encode($u) ?>)'>Edit</button>
                <?php if ($u['item_count'] == 0): ?>
                  <a href="<?= APP_URL ?>/modules/units/index.php?delete_id=<?= $u['id'] ?>&csrf_token=<?= e(csrf_token()) ?>" 
                     class="btn btn-sm btn-danger" 
                     onclick="return confirm('Are you sure you want to delete this unit?');">
                    Delete
                  </a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function openAddUnitModal() {
  document.getElementById('unitFormTitle').innerText = '➕ Create Unit';
  document.getElementById('unitSubmitBtn').innerText = 'Create Unit';
  document.getElementById('edit_unit_id').value = '0';
  document.getElementById('u_name').value = '';
  document.getElementById('u_sym').value = '';
  document.getElementById('u_type').value = 'count';
  document.getElementById('u_base').checked = true;

  const sec = document.getElementById('unitFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('u_name').focus(), 150);
}

function openEditUnitModal(u) {
  document.getElementById('unitFormTitle').innerText = '✏️ Edit Unit: ' + u.unit_name;
  document.getElementById('unitSubmitBtn').innerText = 'Update Unit';
  document.getElementById('edit_unit_id').value = u.id;
  document.getElementById('u_name').value = u.unit_name;
  document.getElementById('u_sym').value = u.unit_symbol;
  document.getElementById('u_type').value = u.unit_type;
  document.getElementById('u_base').checked = (u.is_base_unit == 1);

  const sec = document.getElementById('unitFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('u_name').focus(), 150);
}

function hideUnitForm() {
  document.getElementById('unitFormSection').style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
