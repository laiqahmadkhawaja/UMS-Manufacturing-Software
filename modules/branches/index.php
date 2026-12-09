<?php
$page_title = 'Branches & Plants';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('settings', 'manage');

$db = get_db_connection();
$company_id = current_company_id();

// Handle Delete with Strict Dependency Check
if (isset($_GET['delete_id'])) {
    validate_csrf_request();

    $del_id = (int)$_GET['delete_id'];

    $brStmt = $db->prepare("SELECT branch_code, branch_name, is_head_office FROM branches WHERE id = ? AND company_id = ?");
    $brStmt->execute([$del_id, $company_id]);
    $br = $brStmt->fetch();

    if (!$br) {
        set_flash('error', "Branch not found.");
    } elseif ($br['is_head_office']) {
        set_flash('error', "Cannot delete the designated Head Office branch.");
    } else {
        $deps = [];

        // Check warehouses
        $chkWh = $db->prepare("SELECT COUNT(*) FROM warehouses WHERE branch_id = ? AND company_id = ?");
        $chkWh->execute([$del_id, $company_id]);
        $whCount = (int)$chkWh->fetchColumn();
        if ($whCount > 0) $deps[] = "{$whCount} warehouse(s)";

        // Check factories
        $chkFac = $db->prepare("SELECT COUNT(*) FROM factories WHERE branch_id = ? AND company_id = ?");
        $chkFac->execute([$del_id, $company_id]);
        $facCount = (int)$chkFac->fetchColumn();
        if ($facCount > 0) $deps[] = "{$facCount} factory unit(s)";

        // Check users
        $chkUsers = $db->prepare("SELECT COUNT(*) FROM users WHERE branch_id = ? AND company_id = ?");
        $chkUsers->execute([$del_id, $company_id]);
        $uCount = (int)$chkUsers->fetchColumn();
        if ($uCount > 0) $deps[] = "{$uCount} system user(s)";

        // Check employees
        $chkEmp = $db->prepare("SELECT COUNT(*) FROM employees WHERE branch_id = ? AND company_id = ?");
        $chkEmp->execute([$del_id, $company_id]);
        $empCount = (int)$chkEmp->fetchColumn();
        if ($empCount > 0) $deps[] = "{$empCount} staff employee(s)";

        if (!empty($deps)) {
            set_flash('error', "Cannot delete branch '{$br['branch_code']}': Dependent on " . implode(', ', $deps) . ". You can deactivate it instead.");
        } else {
            $del = $db->prepare("DELETE FROM branches WHERE id = ? AND company_id = ?");
            $del->execute([$del_id, $company_id]);
            log_audit('branches', 'delete', $del_id, "Deleted independent branch {$br['branch_code']}");
            set_flash('success', "Branch '{$br['branch_code']}' deleted successfully.");
        }
    }
    redirect(APP_URL . "/modules/branches/index.php");
}

// Handle Add / Edit POST
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $branch_id      = (int)($_POST['branch_id'] ?? 0);
    $branch_name    = trim($_POST['branch_name'] ?? '');
    $branch_code    = strtoupper(trim($_POST['branch_code'] ?? ''));
    $phone          = trim($_POST['phone'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $address        = trim($_POST['address'] ?? '');
    $is_head_office = isset($_POST['is_head_office']) ? 1 : 0;
    $status         = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if (empty($branch_name)) $errors[] = "Branch Name is required.";
    if (empty($branch_code)) {
        $branch_code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $branch_name), 0, 8));
    }

    if (empty($errors)) {
        // If this is set as head office, reset other branches' head office flag
        if ($is_head_office) {
            $db->prepare("UPDATE branches SET is_head_office = 0 WHERE company_id = ?")->execute([$company_id]);
        }

        if ($branch_id > 0) {
            // Update
            $chk = $db->prepare("SELECT id FROM branches WHERE company_id = ? AND branch_code = ? AND id != ?");
            $chk->execute([$company_id, $branch_code, $branch_id]);
            if ($chk->fetch()) {
                $errors[] = "Branch code '{$branch_code}' is already in use.";
            } else {
                $upd = $db->prepare("
                    UPDATE branches
                    SET branch_name = ?, branch_code = ?, phone = ?, email = ?, address = ?, is_head_office = ?, status = ?
                    WHERE id = ? AND company_id = ?
                ");
                $upd->execute([$branch_name, $branch_code, $phone, $email, $address, $is_head_office, $status, $branch_id, $company_id]);
                log_audit('branches', 'edit', $branch_id, "Updated branch {$branch_code}");
                set_flash('success', "Branch '{$branch_code}' updated successfully.");
                redirect(APP_URL . "/modules/branches/index.php");
            }
        } else {
            // Insert
            $chk = $db->prepare("SELECT id FROM branches WHERE company_id = ? AND branch_code = ?");
            $chk->execute([$company_id, $branch_code]);
            if ($chk->fetch()) {
                $errors[] = "Branch code '{$branch_code}' already exists.";
            } else {
                $ins = $db->prepare("
                    INSERT INTO branches (company_id, branch_code, branch_name, phone, email, address, is_head_office, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $ins->execute([$company_id, $branch_code, $branch_name, $phone, $email, $address, $is_head_office, $status]);
                $new_id = $db->lastInsertId();
                log_audit('branches', 'create', $new_id, "Created branch {$branch_code}");
                set_flash('success', "Branch '{$branch_code}' created successfully.");
                redirect(APP_URL . "/modules/branches/index.php");
            }
        }
    }
}

// Fetch branches list with counts
$query = "
    SELECT b.*,
           (SELECT COUNT(*) FROM warehouses WHERE branch_id = b.id) as warehouse_count,
           (SELECT COUNT(*) FROM users WHERE branch_id = b.id) as user_count,
           (SELECT COUNT(*) FROM employees WHERE branch_id = b.id) as employee_count
    FROM branches b
    WHERE b.company_id = ?
    ORDER BY b.is_head_office DESC, b.branch_name ASC
";
$stmt = $db->prepare($query);
$stmt->execute([$company_id]);
$branches = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Branches & Operational Plants</h1>
    <p class="page-subtitle">Manage multi-location branch offices, manufacturing plants, and distribution centers</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="openAddModal()">
      <span>➕ Create Branch</span>
    </button>
    <a href="<?= APP_URL ?>/modules/settings/index.php" class="btn btn-secondary">
      <span>⚙️ Settings</span>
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

<!-- Inline Expandable Form: Add / Edit Branch -->
<div id="branchFormSection" class="card" style="display:none; margin-bottom:1.5rem; border:1px solid #3b82f6; box-shadow:0 4px 16px rgba(59,130,246,0.12);">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(59,130,246,0.04); border-bottom:1px solid rgba(59,130,246,0.15);">
    <h3 class="card-title" id="formTitle" style="color:#1d4ed8; margin:0;">➕ Add Branch / Plant</h3>
    <button type="button" class="btn btn-sm btn-secondary" onclick="hideBranchForm()">✕ Cancel</button>
  </div>
  <form method="POST" action="<?= APP_URL ?>/modules/branches/index.php">
    <?= csrf_field() ?>
    <input type="hidden" name="branch_id" id="form_branch_id" value="0">
    <div class="card-body">
      <div class="form-group" style="margin-bottom:1rem;">
        <label class="form-label">Branch / Plant Name *</label>
        <input type="text" name="branch_name" id="form_branch_name" class="form-control" required placeholder="e.g. Lahore Fabrication Plant">
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Branch Code</label>
          <input type="text" name="branch_code" id="form_branch_code" class="form-control" placeholder="e.g. BR-LHR">
        </div>
        <div class="form-group">
          <label class="form-label">Phone Number</label>
          <input type="text" name="phone" id="form_phone" class="form-control" placeholder="+92 42 0000000">
        </div>
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" id="form_email" class="form-control" placeholder="branch@company.com">
        </div>
        <div class="form-group">
          <label class="form-label">Status *</label>
          <select name="status" id="form_status" class="form-control" required>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:1rem;">
        <label class="form-label">Physical Address</label>
        <textarea name="address" id="form_address" class="form-control" rows="2" placeholder="Street address, city, industrial estate..."></textarea>
      </div>

      <div class="form-group">
        <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer;">
          <input type="checkbox" name="is_head_office" id="form_is_head_office" value="1">
          <strong>Designate as Company Head Office</strong>
        </label>
      </div>
    </div>
    <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
      <button type="button" class="btn btn-secondary" onclick="hideBranchForm()">Cancel</button>
      <button type="submit" class="btn btn-primary" id="formSubmitBtn">Save Branch</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h2 class="card-title">All Branches & Facilities</h2>
    <span style="font-size:0.875rem; color:var(--text-muted);"><?= count($branches) ?> branch(es) registered</span>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Code</th>
          <th>Branch Name</th>
          <th>Role / Type</th>
          <th>Contact & Email</th>
          <th>Warehouses</th>
          <th>Personnel</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($branches)): ?>
          <tr><td colspan="8" style="text-align:center; padding:2rem; color:var(--text-muted);">No branches configured.</td></tr>
        <?php else: foreach ($branches as $br): ?>
          <tr>
            <td><code><?= e($br['branch_code']) ?></code></td>
            <td>
              <strong><?= e($br['branch_name']) ?></strong>
              <?php if ($br['address']): ?>
                <div style="font-size:0.75rem; color:var(--text-muted);"><?= e($br['address']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($br['is_head_office']): ?>
                <span class="badge badge-primary">🏢 Head Office</span>
              <?php else: ?>
                <span class="badge badge-info">🏭 Plant / Unit</span>
              <?php endif; ?>
            </td>
            <td>
              <div><?= e($br['phone'] ?: '—') ?></div>
              <div style="font-size:0.75rem; color:var(--text-muted);"><?= e($br['email'] ?: '') ?></div>
            </td>
            <td><span class="badge badge-secondary"><?= (int)$br['warehouse_count'] ?> warehouses</span></td>
            <td><span class="badge badge-secondary"><?= (int)$br['employee_count'] + (int)$br['user_count'] ?> active</span></td>
            <td>
              <span class="badge badge-<?= $br['status'] === 'active' ? 'success' : 'secondary' ?>">
                <?= ucfirst($br['status']) ?>
              </span>
            </td>
            <td>
              <div style="display:flex; gap:0.25rem;">
                <button type="button" class="btn btn-sm btn-secondary" onclick='openEditModal(<?= json_encode($br) ?>)'>
                  Edit
                </button>
                <?php if (!$br['is_head_office']): ?>
                  <a href="<?= APP_URL ?>/modules/branches/index.php?delete_id=<?= $br['id'] ?>&csrf_token=<?= csrf_token() ?>" 
                     class="btn btn-sm btn-danger" 
                     onclick="return confirm('Are you sure you want to delete branch \'<?= e($br['branch_code']) ?>\'? Deletion is blocked if any warehouses or users exist.');">
                    Delete
                  </a>
                <?php endif; ?>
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
  document.getElementById('formTitle').innerText = '➕ Create Branch / Plant';
  document.getElementById('formSubmitBtn').innerText = 'Save Branch';
  document.getElementById('form_branch_id').value = '0';
  document.getElementById('form_branch_name').value = '';
  document.getElementById('form_branch_code').value = '';
  document.getElementById('form_phone').value = '';
  document.getElementById('form_email').value = '';
  document.getElementById('form_address').value = '';
  document.getElementById('form_is_head_office').checked = false;
  document.getElementById('form_status').value = 'active';

  const sec = document.getElementById('branchFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('form_branch_name').focus(), 150);
}

function openEditModal(br) {
  document.getElementById('formTitle').innerText = '✏️ Edit Branch: ' + br.branch_code;
  document.getElementById('formSubmitBtn').innerText = 'Update Branch';
  document.getElementById('form_branch_id').value = br.id;
  document.getElementById('form_branch_name').value = br.branch_name;
  document.getElementById('form_branch_code').value = br.branch_code;
  document.getElementById('form_phone').value = br.phone || '';
  document.getElementById('form_email').value = br.email || '';
  document.getElementById('form_address').value = br.address || '';
  document.getElementById('form_is_head_office').checked = (br.is_head_office == 1);
  document.getElementById('form_status').value = br.status;

  const sec = document.getElementById('branchFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('form_branch_name').focus(), 150);
}

function hideBranchForm() {
  document.getElementById('branchFormSection').style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
