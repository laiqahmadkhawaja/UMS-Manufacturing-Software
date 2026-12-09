<?php
$page_title = 'Staff Profile';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('staff', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$employee_id = (int)($_GET['id'] ?? 0);

if ($employee_id <= 0) {
    redirect(APP_URL . "/modules/staff/index.php");
}

$stmt = $db->prepare("
    SELECT e.*, d.dept_name, d.dept_code, des.designation_title, pc.cycle_name, pc.cycle_code
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN designations des ON e.designation_id = des.id
    LEFT JOIN payroll_cycles pc ON e.payroll_cycle_id = pc.id
    WHERE e.id = ? AND e.company_id = ?
");
$stmt->execute([$employee_id, $company_id]);
$emp = $stmt->fetch();

if (!$emp) {
    redirect(APP_URL . "/modules/staff/index.php");
}

// Fetch historical payroll payslips for this employee
$payslipsStmt = $db->prepare("
    SELECT pi.*, p.payroll_number, p.title as payroll_title, p.period_start, p.period_end, p.payment_date, p.status as run_status
    FROM payroll_items pi
    JOIN payrolls p ON pi.payroll_id = p.id
    WHERE pi.employee_id = ?
    ORDER BY p.period_end DESC, pi.id DESC
");
$payslipsStmt->execute([$employee_id]);
$payslips = $payslipsStmt->fetchAll();

// Calculate total disbursed to this staff
$totalPaid = 0;
foreach ($payslips as $ps) {
    if ($ps['run_status'] === 'paid') {
        $totalPaid += (float)$ps['net_pay'];
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:0.25rem;">
      <h1 class="page-title" style="margin:0;"><?= e($emp['full_name']) ?></h1>
      <code><?= e($emp['employee_code']) ?></code>
      <span class="badge badge-<?= $emp['status'] === 'active' ? 'success' : 'secondary' ?>">
        <?= ucfirst(str_replace('_', ' ', $emp['status'])) ?>
      </span>
    </div>
    <p class="page-subtitle"><?= e($emp['designation_title'] ?? 'Worker') ?> &bull; <?= e($emp['dept_name'] ?? 'General Factory') ?></p>
  </div>
  <div class="page-actions">
    <?php if (has_permission('staff', 'edit')): ?>
      <a href="<?= APP_URL ?>/modules/staff/edit.php?id=<?= $emp['id'] ?>" class="btn btn-primary">
        <span>✏️ Edit Staff</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/staff/index.php" class="btn btn-secondary">
      <span>⬅ Back to List</span>
    </a>
  </div>
</div>

<?php if (isset($_GET['created'])): ?>
  <div class="alert alert-success">Staff member successfully registered!</div>
<?php elseif (isset($_GET['updated'])): ?>
  <div class="alert alert-success">Staff member details updated successfully.</div>
<?php endif; ?>

<!-- Metric KPI Cards -->
<div class="grid grid-4" style="gap: 1rem; margin-bottom: 1.5rem;">
  <div class="card stat-card">
    <div class="stat-label">Payroll Cycle</div>
    <div class="stat-value" style="font-size:1.3rem;"><?= e($emp['cycle_name'] ?? 'Not set') ?></div>
    <div class="stat-sub">Freq: <?= ucfirst(str_replace('_', ' ', $emp['employment_type'])) ?></div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Basic Rate / Wage</div>
    <div class="stat-value" style="font-size:1.3rem;">Rs. <?= number_format($emp['basic_rate'], 2) ?></div>
    <div class="stat-sub">Type: <?= ucfirst(str_replace('_', ' ', $emp['pay_rate_type'])) ?></div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Overtime Rate</div>
    <div class="stat-value" style="font-size:1.3rem;">Rs. <?= number_format($emp['hourly_rate'], 2) ?> / hr</div>
    <div class="stat-sub">Method: <?= ucfirst($emp['payment_method']) ?></div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Total Disbursed</div>
    <div class="stat-value" style="font-size:1.3rem; color:var(--success);">Rs. <?= number_format($totalPaid, 2) ?></div>
    <div class="stat-sub"><?= count($payslips) ?> payroll cycle records</div>
  </div>
</div>

<div class="grid grid-2" style="gap:1.5rem; margin-bottom:2rem; align-items:start;">
  
  <!-- Personal & Contact Details -->
  <div class="card">
    <div class="card-header">
      <h3 class="card-title">👤 Personal & Contact Profile</h3>
    </div>
    <div class="card-body" style="padding:0;">
      <table class="table" style="margin:0;">
        <tbody>
          <tr>
            <td style="width:35%; font-weight:600; color:var(--text-muted);">Full Name</td>
            <td><?= e($emp['full_name']) ?></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Father / Guardian</td>
            <td><?= e($emp['father_name'] ?: '—') ?></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">CNIC / ID</td>
            <td><code><?= e($emp['cnic'] ?: '—') ?></code></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Phone</td>
            <td><?= e($emp['phone'] ?: '—') ?></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Email</td>
            <td><?= e($emp['email'] ?: '—') ?></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Address</td>
            <td><?= nl2br(e($emp['address'] ?: '—')) ?></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Job & Compensation Profile -->
  <div class="card">
    <div class="card-header">
      <h3 class="card-title">💼 Employment & Compensation Terms</h3>
    </div>
    <div class="card-body" style="padding:0;">
      <table class="table" style="margin:0;">
        <tbody>
          <tr>
            <td style="width:35%; font-weight:600; color:var(--text-muted);">Department</td>
            <td><strong><?= e($emp['dept_name'] ?: 'General') ?></strong> (<?= e($emp['dept_code'] ?? '—') ?>)</td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Designation</td>
            <td><?= e($emp['designation_title'] ?: 'Worker / Operator') ?></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Employment Type</td>
            <td><span class="badge badge-info"><?= ucfirst(str_replace('_', ' ', $emp['employment_type'])) ?></span></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Date of Joining</td>
            <td><?= $emp['date_of_joining'] ? date('d M Y', strtotime($emp['date_of_joining'])) : '—' ?></td>
          </tr>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Payment Channel</td>
            <td><strong><?= ucfirst(str_replace('_', ' ', $emp['payment_method'])) ?></strong></td>
          </tr>
          <?php if ($emp['payment_method'] !== 'cash'): ?>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Bank Details</td>
            <td>
              <div><strong><?= e($emp['bank_name'] ?: 'Bank') ?></strong></div>
              <div>Title: <?= e($emp['bank_account_title'] ?: '—') ?></div>
              <div>Account #: <code><?= e($emp['bank_account_no'] ?: '—') ?></code></div>
            </td>
          </tr>
          <?php endif; ?>
          <?php if ($emp['notes']): ?>
          <tr>
            <td style="font-weight:600; color:var(--text-muted);">Notes</td>
            <td style="font-size:0.875rem; color:var(--text-muted);"><?= nl2br(e($emp['notes'])) ?></td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<!-- Payslip / Wage Disbursement History -->
<div class="card">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h3 class="card-title">📑 Salary & Wage Disbursement History</h3>
    <?php if (has_permission('payroll', 'create')): ?>
      <a href="<?= APP_URL ?>/modules/payroll/create.php?cycle_id=<?= $emp['payroll_cycle_id'] ?>" class="btn btn-sm btn-primary">
        <span>➕ Run Payroll for <?= e($emp['cycle_name']) ?></span>
      </a>
    <?php endif; ?>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Payroll #</th>
          <th>Period</th>
          <th>Worked</th>
          <th>Base Pay</th>
          <th>Overtime</th>
          <th>Allowances</th>
          <th>Deductions</th>
          <th>Net Pay</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($payslips)): ?>
          <tr>
            <td colspan="10" style="text-align:center; padding:2rem; color:var(--text-muted);">
              No payroll payslips generated for this staff member yet.
            </td>
          </tr>
        <?php else: foreach ($payslips as $ps): ?>
          <tr>
            <td>
              <a href="<?= APP_URL ?>/modules/payroll/view.php?id=<?= $ps['payroll_id'] ?>" style="font-weight:600;">
                <code><?= e($ps['payroll_number']) ?></code>
              </a>
              <div style="font-size:0.75rem; color:var(--text-muted);"><?= e($ps['payroll_title']) ?></div>
            </td>
            <td>
              <?= date('d M', strtotime($ps['period_start'])) ?> - <?= date('d M Y', strtotime($ps['period_end'])) ?>
            </td>
            <td>
              <div><?= number_format($ps['days_worked'], 1) ?> days</div>
              <?php if ($ps['hours_worked'] > 0): ?>
                <div style="font-size:0.75rem; color:var(--text-muted);"><?= number_format($ps['hours_worked'], 1) ?> hrs</div>
              <?php endif; ?>
            </td>
            <td>Rs. <?= number_format($ps['basic_rate'], 2) ?></td>
            <td>Rs. <?= number_format($ps['overtime_amount'], 2) ?></td>
            <td>Rs. <?= number_format($ps['allowances'], 2) ?></td>
            <td style="color:var(--danger);">- Rs. <?= number_format($ps['deductions'], 2) ?></td>
            <td>
              <strong style="color:var(--success); font-size:1rem;">Rs. <?= number_format($ps['net_pay'], 2) ?></strong>
            </td>
            <td>
              <span class="badge badge-<?= $ps['run_status'] === 'paid' ? 'success' : ($ps['run_status'] === 'approved' ? 'info' : 'secondary') ?>">
                <?= ucfirst($ps['run_status']) ?>
              </span>
            </td>
            <td>
              <a href="<?= APP_URL ?>/modules/payroll/slip.php?id=<?= $ps['id'] ?>" target="_blank" class="btn btn-sm btn-secondary" title="Print Salary Slip">
                🖨️ Slip
              </a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
