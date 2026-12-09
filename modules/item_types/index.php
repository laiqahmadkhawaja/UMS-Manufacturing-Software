<?php
$page_title = 'Item Types';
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

    // Check system flag
    $stmt = $db->prepare("SELECT type_code, is_system FROM item_types WHERE id = ? AND company_id = ?");
    $stmt->execute([$del_id, $company_id]);
    $type = $stmt->fetch();

    if (!$type) {
        set_flash('error', "Item type not found.");
    } elseif ($type['is_system']) {
        set_flash('error', "Core system item types cannot be deleted.");
    } else {
        // Check if items use this type
        $chk = $db->prepare("SELECT COUNT(*) FROM items WHERE item_type = ? AND company_id = ?");
        $chk->execute([$type['type_code'], $company_id]);
        $count = (int)$chk->fetchColumn();

        if ($count > 0) {
            set_flash('error', "Cannot delete type: {$count} item(s) are assigned to this type.");
        } else {
            $del = $db->prepare("DELETE FROM item_types WHERE id = ? AND company_id = ?");
            $del->execute([$del_id, $company_id]);
            log_audit('item_types', 'delete', $del_id, "Deleted item type {$type['type_code']}");
            set_flash('success', "Item type deleted successfully.");
        }
    }
    redirect(APP_URL . "/modules/item_types/index.php");
}

// Handle Add / Edit POST
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    require_permission('items', 'create');

    $type_id     = (int)($_POST['type_id'] ?? 0);
    $type_name   = trim($_POST['type_name'] ?? '');
    $type_code   = trim($_POST['type_code'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if (empty($type_name)) $errors[] = "Item Type name is required.";

    $type_code = slugify($type_code ?: $type_name);

    if (empty($errors)) {
        if ($type_id > 0) {
            // Update
            $chk = $db->prepare("SELECT id, is_system FROM item_types WHERE company_id = ? AND type_code = ? AND id != ?");
            $chk->execute([$company_id, $type_code, $type_id]);
            if ($chk->fetch()) {
                $errors[] = "Type code '{$type_code}' is already in use.";
            } else {
                $upd = $db->prepare("
                    UPDATE item_types
                    SET type_name = ?, type_code = ?, description = ?
                    WHERE id = ? AND company_id = ?
                ");
                $upd->execute([$type_name, $type_code, $description, $type_id, $company_id]);
                log_audit('item_types', 'edit', $type_id, "Updated item type {$type_code}");
                set_flash('success', "Item type updated successfully.");
                redirect(APP_URL . "/modules/item_types/index.php");
            }
        } else {
            // Insert
            $chk = $db->prepare("SELECT id FROM item_types WHERE company_id = ? AND type_code = ?");
            $chk->execute([$company_id, $type_code]);
            if ($chk->fetch()) {
                $errors[] = "Type code '{$type_code}' already exists.";
            } else {
                $ins = $db->prepare("
                    INSERT INTO item_types (company_id, type_code, type_name, description, is_system, created_at)
                    VALUES (?, ?, ?, ?, 0, NOW())
                ");
                $ins->execute([$company_id, $type_code, $type_name, $description]);
                $new_id = $db->lastInsertId();
                log_audit('item_types', 'create', $new_id, "Created item type {$type_code}");
                set_flash('success', "Item type created successfully.");
                redirect(APP_URL . "/modules/item_types/index.php");
            }
        }
    }
}

// Fetch list with usage count
$item_types = $db->query("
    SELECT t.*, COUNT(i.id) as item_count
    FROM item_types t
    LEFT JOIN items i ON t.type_code = i.item_type AND i.company_id = t.company_id
    WHERE t.company_id = {$company_id}
    GROUP BY t.id
    ORDER BY t.is_system DESC, t.type_name ASC
")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Item Types Management</h1>
    <p class="page-subtitle">Configure operational manufacturing classifications (raw materials, assemblies, services, packaging, tools)</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="openAddTypeModal()">
      <span>➕ Create Item Type</span>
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

<!-- Inline Expandable Form: Add / Edit Type -->
<div id="typeFormSection" class="card" style="display:none; margin-bottom:1.5rem; border:1px solid #3b82f6; box-shadow:0 4px 16px rgba(59,130,246,0.12);">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(59,130,246,0.04); border-bottom:1px solid rgba(59,130,246,0.15);">
    <h3 class="card-title" id="typeFormTitle" style="color:#1d4ed8; margin:0;">➕ Create Item Type</h3>
    <button type="button" class="btn btn-sm btn-secondary" onclick="hideTypeForm()">✕ Cancel</button>
  </div>
  <form method="POST" action="<?= APP_URL ?>/modules/item_types/index.php">
    <?= csrf_field() ?>
    <input type="hidden" name="type_id" id="edit_type_id" value="0">

    <div class="card-body">
      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label" for="t_name">Item Type Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="t_name" name="type_name" class="form-control" placeholder="e.g. Chemical Additive" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="t_code">Type Code</label>
          <input type="text" id="t_code" name="type_code" class="form-control" placeholder="e.g. chemical_additive (auto-generated if empty)">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="t_desc">Description / Application</label>
        <textarea id="t_desc" name="description" class="form-control" rows="2" placeholder="Describe operational treatment for this type..."></textarea>
      </div>
    </div>

    <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
      <button type="button" class="btn btn-secondary" onclick="hideTypeForm()">Cancel</button>
      <button type="submit" class="btn btn-primary" id="typeSubmitBtn">Save Type</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Type Code</th>
            <th>Type Name</th>
            <th>Scope / Description</th>
            <th>Classification</th>
            <th>Assigned Items</th>
            <th style="text-align: right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($item_types as $t): ?>
            <tr>
              <td><code><?= e($t['type_code']) ?></code></td>
              <td><strong><?= e($t['type_name']) ?></strong></td>
              <td style="color: var(--text-muted); font-size: 0.85rem;"><?= e($t['description'] ?: '-') ?></td>
              <td>
                <span class="badge <?= ($t['is_system']) ? 'badge-info' : 'badge-secondary' ?>">
                  <?= ($t['is_system']) ? 'Core Standard' : 'Custom' ?>
                </span>
              </td>
              <td><?= $t['item_count'] ?> Items</td>
              <td style="text-align: right;">
                <button type="button" class="btn btn-sm btn-secondary" onclick='openEditTypeModal(<?= json_encode($t) ?>)'>Edit</button>
                <?php if (!$t['is_system'] && $t['item_count'] == 0): ?>
                  <a href="<?= APP_URL ?>/modules/item_types/index.php?delete_id=<?= $t['id'] ?>&csrf_token=<?= e(csrf_token()) ?>" 
                     class="btn btn-sm btn-danger" 
                     onclick="return confirm('Are you sure you want to delete this custom item type?');">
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
function openAddTypeModal() {
  document.getElementById('typeFormTitle').innerText = '➕ Create Item Type';
  document.getElementById('typeSubmitBtn').innerText = 'Create Item Type';
  document.getElementById('edit_type_id').value = '0';
  document.getElementById('t_name').value = '';
  document.getElementById('t_code').value = '';
  document.getElementById('t_desc').value = '';
  document.getElementById('t_code').readOnly = false;

  const sec = document.getElementById('typeFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('t_name').focus(), 150);
}

function openEditTypeModal(t) {
  document.getElementById('typeFormTitle').innerText = '✏️ Edit Item Type: ' + t.type_name;
  document.getElementById('typeSubmitBtn').innerText = 'Update Item Type';
  document.getElementById('edit_type_id').value = t.id;
  document.getElementById('t_name').value = t.type_name;
  document.getElementById('t_code').value = t.type_code;
  document.getElementById('t_desc').value = t.description || '';
  if (t.is_system == 1) {
    document.getElementById('t_code').readOnly = true;
  } else {
    document.getElementById('t_code').readOnly = false;
  }

  const sec = document.getElementById('typeFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('t_name').focus(), 150);
}

function hideTypeForm() {
  document.getElementById('typeFormSection').style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
