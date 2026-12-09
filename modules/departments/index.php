<?php
$page_title = 'Departments & Designations';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('staff', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$user_id = current_user_id();

$message = '';
$error = '';

// Handle Actions (Add/Edit Department or Designation)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $action = trim($_POST['action'] ?? '');

    try {
        if ($action === 'create_department') {
            require_permission('staff', 'create');
            $code = strtoupper(trim($_POST['dept_code'] ?? ''));
            $name = trim($_POST['dept_name'] ?? '');
            $desc = trim($_POST['description'] ?? '');

            if (empty($name)) throw new Exception('Department Name is required.');
            if (empty($code)) {
                $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 4));
            }

            // Check unique
            $check = $db->prepare("SELECT id FROM departments WHERE company_id = ? AND dept_code = ?");
            $check->execute([$company_id, $code]);
            if ($check->fetch()) throw new Exception("Department code '$code' already exists.");

            $ins = $db->prepare("INSERT INTO departments (company_id, dept_code, dept_name, description, status) VALUES (?, ?, ?, ?, 'active')");
            $ins->execute([$company_id, $code, $name, $desc]);
            audit_log('department_created', "Department $name ($code) created", 'departments', $db->lastInsertId());
            set_flash('success', "Department '$name' created successfully.");
            redirect(APP_URL . "/modules/departments/index.php");

        } elseif ($action === 'create_designation') {
            require_permission('staff', 'create');
            $dept_id = (int)($_POST['department_id'] ?? 0);
            $title   = trim($_POST['designation_title'] ?? '');
            $code    = strtoupper(trim($_POST['designation_code'] ?? ''));
            $desc    = trim($_POST['description'] ?? '');

            if (empty($title)) throw new Exception('Designation Title is required.');
            if (empty($code)) {
                $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $title), 0, 4));
            }

            $ins = $db->prepare("INSERT INTO designations (company_id, designation_code, designation_title, department_id, description, status) VALUES (?, ?, ?, ?, ?, 'active')");
            $ins->execute([$company_id, $code, $title, $dept_id ?: null, $desc]);
            audit_log('designation_created', "Designation $title ($code) created", 'designations', $db->lastInsertId());
            set_flash('success', "Designation '$title' created successfully.");
            redirect(APP_URL . "/modules/departments/index.php");

        } elseif ($action === 'toggle_status') {
            $table = trim($_POST['table'] ?? '');
            $id = (int)($_POST['id'] ?? 0);
            if (!in_array($table, ['departments', 'designations'])) throw new Exception('Invalid entity.');
            
            $curr = $db->prepare("SELECT status FROM {$table} WHERE id = ? AND company_id = ?");
            $curr->execute([$id, $company_id]);
            $row = $curr->fetch();
            if ($row) {
                $new_status = ($row['status'] === 'active') ? 'inactive' : 'active';
                $upd = $db->prepare("UPDATE {$table} SET status = ? WHERE id = ? AND company_id = ?");
                $upd->execute([$new_status, $id, $company_id]);
                set_flash('success', "Status updated to $new_status.");
                redirect(APP_URL . "/modules/departments/index.php");
            }
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Fetch Departments
$departments = $db->prepare("
    SELECT d.*, COUNT(e.id) as staff_count
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'active'
    WHERE d.company_id = ?
    GROUP BY d.id
    ORDER BY d.dept_name ASC
");
$departments->execute([$company_id]);
$dept_list = $departments->fetchAll();

// Fetch Designations
$designations = $db->prepare("
    SELECT des.*, d.dept_name, COUNT(e.id) as staff_count
    FROM designations des
    LEFT JOIN departments d ON des.department_id = d.id
    LEFT JOIN employees e ON des.id = e.designation_id AND e.status = 'active'
    WHERE des.company_id = ?
    GROUP BY des.id
    ORDER BY des.designation_title ASC
");
$designations->execute([$company_id]);
$desig_list = $designations->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Departments & Designations</h1>
    <p class="page-subtitle">Organize your factory floor, production units, and administrative structure</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/staff/index.php" class="btn btn-secondary">
      <span>⬅ Back to Staff Directory</span>
    </a>
  </div>
</div>

<?php if ($message): ?>
  <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<style>
.dept-desig-row {
  display: flex;
  flex-direction: row;
  gap: 1.5rem;
  align-items: flex-start;
  width: 100%;
}
.dept-desig-col {
  flex: 1 1 0;
  min-width: 0;
}
@media (max-width: 900px) {
  .dept-desig-row {
    flex-direction: column !important;
  }
}
</style>

<div class="dept-desig-row">
  
  <!-- Left Column: Departments -->
  <div class="dept-desig-col">
    <!-- Inline Form: Add Department -->
    <div id="deptFormSection" class="card" style="display:none; margin-bottom:1rem; border:1px solid #3b82f6; box-shadow:0 4px 12px rgba(59,130,246,0.12);">
      <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(59,130,246,0.04); border-bottom:1px solid rgba(59,130,246,0.15);">
        <h3 class="card-title" style="color:#1d4ed8; margin:0; font-size:1rem;">➕ Add New Department</h3>
        <button type="button" class="btn btn-sm btn-secondary" onclick="toggleSection('deptFormSection', false)">✕ Close</button>
      </div>
      <form method="POST" action="<?= APP_URL ?>/modules/departments/index.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_department">
        <div class="card-body">
          <div class="form-group" style="margin-bottom:0.75rem;">
            <label class="form-label" for="dept_name">Department Name <span style="color:var(--danger)">*</span></label>
            <input type="text" id="dept_name" name="dept_name" class="form-control" required placeholder="e.g. Cutting & Stitching">
          </div>
          <div class="form-group" style="margin-bottom:0.75rem;">
            <label class="form-label" for="dept_code">Department Code (Optional)</label>
            <input type="text" id="dept_code" name="dept_code" class="form-control" placeholder="e.g. CUT or PROD">
          </div>
          <div class="form-group">
            <label class="form-label" for="dept_desc">Description</label>
            <textarea id="dept_desc" name="description" class="form-control" rows="2" placeholder="Brief notes about department functions..."></textarea>
          </div>
        </div>
        <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
          <button type="button" class="btn btn-secondary" onclick="toggleSection('deptFormSection', false)">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Department</button>
        </div>
      </form>
    </div>

    <div class="card">
      <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <h2 class="card-title">🏢 Departments</h2>
        <button type="button" class="btn btn-sm btn-primary" onclick="toggleSection('deptFormSection', true, 'dept_name')">➕ Add Department</button>
      </div>
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Code</th>
              <th>Department Name</th>
              <th>Staff</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($dept_list)): ?>
              <tr><td colspan="5" style="text-align:center; padding:1.5rem; color:var(--text-muted);">No departments configured yet.</td></tr>
            <?php else: foreach ($dept_list as $d): ?>
              <tr>
                <td><code><?= e($d['dept_code']) ?></code></td>
                <td>
                  <strong><?= e($d['dept_name']) ?></strong>
                  <?php if ($d['description']): ?>
                    <div style="font-size:0.75rem; color:var(--text-muted);"><?= e($d['description']) ?></div>
                  <?php endif; ?>
                </td>
                <td><span class="badge badge-info"><?= (int)$d['staff_count'] ?> active</span></td>
                <td>
                  <span class="badge badge-<?= $d['status'] === 'active' ? 'success' : 'secondary' ?>">
                    <?= ucfirst($d['status']) ?>
                  </span>
                </td>
                <td>
                  <form method="POST" style="display:inline;" onsubmit="return confirm('Toggle department status?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="table" value="departments">
                    <input type="hidden" name="id" value="<?= $d['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-secondary" style="padding:0.2rem 0.5rem; font-size:0.75rem;">
                      <?= $d['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Right Column: Designations -->
  <div class="dept-desig-col">
    <!-- Inline Form: Add Designation -->
    <div id="desigFormSection" class="card" style="display:none; margin-bottom:1rem; border:1px solid #3b82f6; box-shadow:0 4px 12px rgba(59,130,246,0.12);">
      <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(59,130,246,0.04); border-bottom:1px solid rgba(59,130,246,0.15);">
        <h3 class="card-title" style="color:#1d4ed8; margin:0; font-size:1rem;">➕ Add New Designation</h3>
        <button type="button" class="btn btn-sm btn-secondary" onclick="toggleSection('desigFormSection', false)">✕ Close</button>
      </div>
      <form method="POST" action="<?= APP_URL ?>/modules/departments/index.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_designation">
        <div class="card-body">
          <div class="form-group" style="margin-bottom:0.75rem;">
            <label class="form-label" for="designation_title">Designation Title <span style="color:var(--danger)">*</span></label>
            <input type="text" id="designation_title" name="designation_title" class="form-control" required placeholder="e.g. Senior CNC Operator">
          </div>
          <div class="form-group" style="margin-bottom:0.75rem;">
            <label class="form-label" for="designation_code">Designation Code (Optional)</label>
            <input type="text" id="designation_code" name="designation_code" class="form-control" placeholder="e.g. OP-CNC">
          </div>
          <div class="form-group" style="margin-bottom:0.75rem;">
            <label class="form-label" for="desig_department_id">Department</label>
            <select id="desig_department_id" name="department_id" class="form-control">
              <option value="">-- General / No Department --</option>
              <?php foreach ($dept_list as $d): ?>
                <option value="<?= $d['id'] ?>"><?= e($d['dept_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="desig_desc">Description</label>
            <textarea id="desig_desc" name="description" class="form-control" rows="2" placeholder="Responsibilities or skill requirements..."></textarea>
          </div>
        </div>
        <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
          <button type="button" class="btn btn-secondary" onclick="toggleSection('desigFormSection', false)">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Designation</button>
        </div>
      </form>
    </div>

    <div class="card">
      <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <h2 class="card-title">🎖️ Designations & Roles</h2>
        <button type="button" class="btn btn-sm btn-primary" onclick="toggleSection('desigFormSection', true, 'designation_title')">➕ Add Designation</button>
      </div>
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Code</th>
              <th>Designation Title</th>
              <th>Department</th>
              <th>Staff</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($desig_list)): ?>
              <tr><td colspan="6" style="text-align:center; padding:1.5rem; color:var(--text-muted);">No designations configured yet.</td></tr>
            <?php else: foreach ($desig_list as $des): ?>
              <tr>
                <td><code><?= e($des['designation_code']) ?></code></td>
                <td><strong><?= e($des['designation_title']) ?></strong></td>
                <td><?= e($des['dept_name'] ?? '—') ?></td>
                <td><span class="badge badge-info"><?= (int)$des['staff_count'] ?> active</span></td>
                <td>
                  <span class="badge badge-<?= $des['status'] === 'active' ? 'success' : 'secondary' ?>">
                    <?= ucfirst($des['status']) ?>
                  </span>
                </td>
                <td>
                  <form method="POST" style="display:inline;" onsubmit="return confirm('Toggle designation status?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="table" value="designations">
                    <input type="hidden" name="id" value="<?= $des['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-secondary" style="padding:0.2rem 0.5rem; font-size:0.75rem;">
                      <?= $des['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<script>
function toggleSection(sectionId, show, focusId) {
  const sec = document.getElementById(sectionId);
  if (!sec) return;
  if (show === undefined) {
    show = (sec.style.display === 'none');
  }
  sec.style.display = show ? 'block' : 'none';
  if (show) {
    sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (focusId) {
      setTimeout(() => {
        const inp = document.getElementById(focusId);
        if (inp) inp.focus();
      }, 150);
    }
  }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
