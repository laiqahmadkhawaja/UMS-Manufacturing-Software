<?php
$page_title = 'Staff Management';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('staff', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// Filters
$cycle_filter = (int)($_GET['cycle_id'] ?? 0);
$dept_filter  = (int)($_GET['department_id'] ?? 0);
$type_filter  = trim($_GET['employment_type'] ?? '');
$status_filter = trim($_GET['status'] ?? 'active');
$search       = trim($_GET['q'] ?? '');

// Fetch departments & cycles for filter dropdowns
$departments = $db->query("SELECT id, dept_name, dept_code FROM departments WHERE company_id = {$company_id} AND status = 'active' ORDER BY dept_name ASC")->fetchAll();
$cycles = $db->query("SELECT id, cycle_name, cycle_code FROM payroll_cycles WHERE company_id = {$company_id} ORDER BY is_system DESC, id ASC")->fetchAll();

// Base query
$query = "
    SELECT e.*, d.dept_name, d.dept_code, des.designation_title, pc.cycle_name, pc.cycle_code
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN designations des ON e.designation_id = des.id
    LEFT JOIN payroll_cycles pc ON e.payroll_cycle_id = pc.id
    WHERE e.company_id = ?
";
$params = [$company_id];

if ($cycle_filter > 0) {
    $query .= " AND e.payroll_cycle_id = ?";
    $params[] = $cycle_filter;
}

if ($dept_filter > 0) {
    $query .= " AND e.department_id = ?";
    $params[] = $dept_filter;
}

if (!empty($type_filter)) {
    $query .= " AND e.employment_type = ?";
    $params[] = $type_filter;
}

if (!empty($status_filter) && $status_filter !== 'all') {
    $query .= " AND e.status = ?";
    $params[] = $status_filter;
}

if (!empty($search)) {
    $query .= " AND (e.employee_code LIKE ? OR e.full_name LIKE ? OR e.cnic LIKE ? OR e.phone LIKE ?)";
    $term = "%{$search}%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$query .= " ORDER BY e.id DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$employees = $stmt->fetchAll();

// KPI counts
$statsStmt = $db->prepare("
    SELECT 
        COUNT(*) as total_staff,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_staff,
        SUM(CASE WHEN payroll_cycle_id = (SELECT id FROM payroll_cycles WHERE cycle_code = 'daily' AND company_id = ?) THEN 1 ELSE 0 END) as daily_staff,
        SUM(CASE WHEN payroll_cycle_id = (SELECT id FROM payroll_cycles WHERE cycle_code = 'weekly' AND company_id = ?) THEN 1 ELSE 0 END) as weekly_staff,
        SUM(CASE WHEN payroll_cycle_id = (SELECT id FROM payroll_cycles WHERE cycle_code = 'monthly' AND company_id = ?) THEN 1 ELSE 0 END) as monthly_staff
    FROM employees
    WHERE company_id = ?
");
$statsStmt->execute([$company_id, $company_id, $company_id, $company_id]);
$stats = $statsStmt->fetch();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Staff Management & Personnel Directory</h1>
    <p class="page-subtitle">Manage factory workers, machine operators, supervisors, and administrative personnel</p>
  </div>
  <div class="page-actions">
    <?php if (has_permission('staff', 'create')): ?>
      <a href="<?= APP_URL ?>/modules/staff/create.php" class="btn btn-primary">
        <span>➕ Register New Staff</span>
      </a>
    <?php endif; ?>
    <?php if (has_permission('payroll', 'create')): ?>
      <a href="<?= APP_URL ?>/modules/payroll/create.php" class="btn btn-secondary">
        <span>💵 Run Payroll</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/departments/index.php" class="btn btn-secondary">
      <span>🏢 Departments</span>
    </a>
  </div>
</div>

<!-- KPI Cards -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-title">Total Active Staff</div>
    <div class="kpi-value"><?= (int)$stats['active_staff'] ?> Persons</div>
    <div class="kpi-subtext">Total headcount: <?= (int)$stats['total_staff'] ?></div>
  </div>

  <div class="kpi-card success">
    <div class="kpi-title">Monthly Salaried Staff</div>
    <div class="kpi-value"><?= (int)$stats['monthly_staff'] ?> Staff</div>
    <div class="kpi-subtext">Standard calendar salary</div>
  </div>

  <div class="kpi-card" style="border-top-color: #3b82f6;">
    <div class="kpi-title">Weekly Wage Staff</div>
    <div class="kpi-value"><?= (int)$stats['weekly_staff'] ?> Workers</div>
    <div class="kpi-subtext">Weekly payroll cycle</div>
  </div>

  <div class="kpi-card warning">
    <div class="kpi-title">Daily Wage Workers</div>
    <div class="kpi-value"><?= (int)$stats['daily_staff'] ?> Labour</div>
    <div class="kpi-subtext">Daily shift settlement</div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card" style="margin-bottom: 1rem;">
  <div class="card-body" style="padding: 0.75rem 1rem;">
    <form method="GET" action="<?= APP_URL ?>/modules/staff/index.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center;">
      <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Search Code, Name, CNIC, Phone..." style="max-width: 250px;">
      
      <select name="cycle_id" class="form-select" style="max-width: 190px;">
        <option value="">All Payroll Cycles</option>
        <?php foreach ($cycles as $c): ?>
          <option value="<?= $c['id'] ?>" <?= ($cycle_filter === (int)$c['id']) ? 'selected' : '' ?>>
            <?= e($c['cycle_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="department_id" class="form-select" style="max-width: 190px;">
        <option value="">All Departments</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= $d['id'] ?>" <?= ($dept_filter === (int)$d['id']) ? 'selected' : '' ?>>
            <?= e($d['dept_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="employment_type" class="form-select" style="max-width: 160px;">
        <option value="">All Types</option>
        <option value="permanent" <?= ($type_filter === 'permanent') ? 'selected' : '' ?>>Permanent</option>
        <option value="contract" <?= ($type_filter === 'contract') ? 'selected' : '' ?>>Contract</option>
        <option value="daily_wages" <?= ($type_filter === 'daily_wages') ? 'selected' : '' ?>>Daily Wages</option>
        <option value="piece_rate" <?= ($type_filter === 'piece_rate') ? 'selected' : '' ?>>Piece Rate</option>
      </select>

      <select name="status" class="form-select" style="max-width: 130px;">
        <option value="all" <?= ($status_filter === 'all') ? 'selected' : '' ?>>All Status</option>
        <option value="active" <?= ($status_filter === 'active') ? 'selected' : '' ?>>Active</option>
        <option value="on_leave" <?= ($status_filter === 'on_leave') ? 'selected' : '' ?>>On Leave</option>
        <option value="resigned" <?= ($status_filter === 'resigned') ? 'selected' : '' ?>>Resigned</option>
        <option value="terminated" <?= ($status_filter === 'terminated') ? 'selected' : '' ?>>Terminated</option>
      </select>

      <button type="submit" class="btn btn-secondary">Filter</button>
      <?php if (!empty($search) || $cycle_filter > 0 || $dept_filter > 0 || !empty($type_filter) || $status_filter !== 'active'): ?>
        <a href="<?= APP_URL ?>/modules/staff/index.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Employee Table -->
<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Employee Code</th>
            <th>Full Name & Contact</th>
            <th>Department & Designation</th>
            <th>Employment Type</th>
            <th>Payroll Cycle</th>
            <th>Rate / Salary</th>
            <th>Joining Date</th>
            <th>Status</th>
            <th style="text-align: right;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($employees)): ?>
            <tr>
              <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No staff records found matching the selected filter criteria.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($employees as $emp): ?>
              <tr>
                <td>
                  <strong><a href="<?= APP_URL ?>/modules/staff/view.php?id=<?= $emp['id'] ?>"><?= e($emp['employee_code']) ?></a></strong>
                </td>
                <td>
                  <div style="font-weight: 600; color: var(--text-main);"><?= e($emp['full_name']) ?></div>
                  <div style="font-size: 0.75rem; color: var(--text-muted);">
                    <?= e($emp['phone'] ?: 'No Phone') ?><?= $emp['cnic'] ? ' &bull; ' . e($emp['cnic']) : '' ?>
                  </div>
                </td>
                <td>
                  <div><strong><?= e($emp['designation_title'] ?: 'Unassigned') ?></strong></div>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($emp['dept_name'] ?: 'General') ?></div>
                </td>
                <td>
                  <span class="badge badge-secondary" style="text-transform: capitalize;">
                    <?= str_replace('_', ' ', e($emp['employment_type'])) ?>
                  </span>
                </td>
                <td>
                  <?php
                    $cycleBadge = 'badge-info';
                    if ($emp['cycle_code'] === 'daily') $cycleBadge = 'badge-warning';
                    if ($emp['cycle_code'] === 'weekly') $cycleBadge = 'badge-secondary';
                    if ($emp['cycle_code'] === 'monthly') $cycleBadge = 'badge-success';
                  ?>
                  <span class="badge <?= $cycleBadge ?>"><?= e($emp['cycle_name']) ?></span>
                </td>
                <td>
                  <strong><?= format_currency($emp['basic_rate']) ?></strong>
                  <div style="font-size: 0.7rem; color: var(--text-muted); text-transform: capitalize;">
                    <?= str_replace('_', ' ', e($emp['pay_rate_type'])) ?>
                  </div>
                </td>
                <td><?= format_date($emp['date_of_joining']) ?></td>
                <td>
                  <span class="badge <?= ($emp['status'] === 'active') ? 'badge-success' : 'badge-danger' ?>">
                    <?= strtoupper(str_replace('_', ' ', e($emp['status']))) ?>
                  </span>
                </td>
                <td style="text-align: right;">
                  <div style="display: inline-flex; gap: 0.35rem;">
                    <a href="<?= APP_URL ?>/modules/staff/view.php?id=<?= $emp['id'] ?>" class="btn btn-sm btn-secondary" title="View Profile">View</a>
                    <?php if (has_permission('staff', 'edit')): ?>
                      <a href="<?= APP_URL ?>/modules/staff/edit.php?id=<?= $emp['id'] ?>" class="btn btn-sm btn-secondary" title="Edit Staff">Edit</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
