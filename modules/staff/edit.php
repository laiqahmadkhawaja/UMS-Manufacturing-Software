<?php
$page_title = 'Edit Staff Member';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('staff', 'edit');

$db = get_db_connection();
$company_id = current_company_id();
$employee_id = (int)($_GET['id'] ?? 0);

if ($employee_id <= 0) {
    redirect(APP_URL . "/modules/staff/index.php");
}

$stmt = $db->prepare("SELECT * FROM employees WHERE id = ? AND company_id = ?");
$stmt->execute([$employee_id, $company_id]);
$emp = $stmt->fetch();

if (!$emp) {
    redirect(APP_URL . "/modules/staff/index.php");
}

// Fetch options
$departments = $db->query("SELECT id, dept_name, dept_code FROM departments WHERE company_id = {$company_id} AND status = 'active' ORDER BY dept_name ASC")->fetchAll();
$designations = $db->query("SELECT id, designation_title, designation_code, department_id FROM designations WHERE company_id = {$company_id} AND status = 'active' ORDER BY designation_title ASC")->fetchAll();
$cycles = $db->query("SELECT id, cycle_name, cycle_code, frequency_days FROM payroll_cycles WHERE company_id = {$company_id} ORDER BY is_system DESC, id ASC")->fetchAll();

$errors = [];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $full_name          = trim($_POST['full_name'] ?? '');
    $father_name        = trim($_POST['father_name'] ?? '');
    $cnic               = trim($_POST['cnic'] ?? '');
    $phone              = trim($_POST['phone'] ?? '');
    $email              = trim($_POST['email'] ?? '');
    $address            = trim($_POST['address'] ?? '');
    $department_id      = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
    $designation_id     = !empty($_POST['designation_id']) ? (int)$_POST['designation_id'] : null;
    $employment_type    = trim($_POST['employment_type'] ?? 'permanent');
    $status             = trim($_POST['status'] ?? 'active');
    $payroll_cycle_id   = !empty($_POST['payroll_cycle_id']) ? (int)$_POST['payroll_cycle_id'] : null;
    $pay_rate_type      = trim($_POST['pay_rate_type'] ?? 'fixed_salary');
    $basic_rate         = (float)($_POST['basic_rate'] ?? 0);
    $hourly_rate        = (float)($_POST['hourly_rate'] ?? 0);
    $payment_method     = trim($_POST['payment_method'] ?? 'cash');
    $bank_name          = trim($_POST['bank_name'] ?? '');
    $bank_account_title = trim($_POST['bank_account_title'] ?? '');
    $bank_account_no    = trim($_POST['bank_account_no'] ?? '');
    $date_of_joining    = !empty($_POST['date_of_joining']) ? $_POST['date_of_joining'] : date('Y-m-d');
    $notes              = trim($_POST['notes'] ?? '');

    if (empty($full_name)) $errors[] = "Full Name is required.";
    if (empty($payroll_cycle_id)) $errors[] = "Payroll Cycle is required.";
    if ($basic_rate < 0) $errors[] = "Basic Rate cannot be negative.";

    if (empty($errors)) {
        $update = $db->prepare("
            UPDATE employees SET
                full_name = ?,
                father_name = ?,
                cnic = ?,
                phone = ?,
                email = ?,
                address = ?,
                department_id = ?,
                designation_id = ?,
                employment_type = ?,
                status = ?,
                payroll_cycle_id = ?,
                pay_rate_type = ?,
                basic_rate = ?,
                hourly_rate = ?,
                payment_method = ?,
                bank_name = ?,
                bank_account_title = ?,
                bank_account_no = ?,
                date_of_joining = ?,
                notes = ?,
                updated_at = NOW()
            WHERE id = ? AND company_id = ?
        ");
        $update->execute([
            $full_name, $father_name, $cnic, $phone, $email, $address,
            $department_id, $designation_id, $employment_type, $status,
            $payroll_cycle_id, $pay_rate_type, $basic_rate, $hourly_rate,
            $payment_method, $bank_name, $bank_account_title, $bank_account_no,
            $date_of_joining, $notes,
            $employee_id, $company_id
        ]);

        audit_log('staff_updated', "Updated staff details for {$emp['employee_code']} ({$full_name})", 'employees', $employee_id);

        redirect(APP_URL . "/modules/staff/view.php?id=" . $employee_id . "&updated=1");
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Edit Staff: <?= e($emp['full_name']) ?> (<code><?= e($emp['employee_code']) ?></code>)</h1>
    <p class="page-subtitle">Update employee records, compensation rates, or department assignments</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/staff/view.php?id=<?= $emp['id'] ?>" class="btn btn-secondary">
      <span>👁️ View Profile</span>
    </a>
    <a href="<?= APP_URL ?>/modules/staff/index.php" class="btn btn-secondary">
      <span>⬅ Back to List</span>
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

<form method="POST" class="form-container">
  <?= csrf_field() ?>

  <!-- Section 1: Identification & Personal Info -->
  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header">
      <h3 class="card-title">👤 Personal & Contact Information</h3>
    </div>
    <div class="card-body">
      <div class="grid grid-3" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">Employee Code</label>
          <input type="text" class="form-control" value="<?= e($emp['employee_code']) ?>" readonly style="background:var(--bg-hover); font-weight:600;">
        </div>

        <div class="form-group">
          <label class="form-label">Full Name *</label>
          <input type="text" name="full_name" class="form-control" required value="<?= e($emp['full_name']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Father / Guardian Name</label>
          <input type="text" name="father_name" class="form-control" value="<?= e($emp['father_name'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">CNIC / National ID</label>
          <input type="text" name="cnic" class="form-control" value="<?= e($emp['cnic'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Phone Number</label>
          <input type="text" name="phone" class="form-control" value="<?= e($emp['phone'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" value="<?= e($emp['email'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group" style="margin-top:1rem;">
        <label class="form-label">Residential Address</label>
        <textarea name="address" class="form-control" rows="2"><?= e($emp['address'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <!-- Section 2: Department & Employment Role -->
  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header">
      <h3 class="card-title">🏢 Department & Role Assignment</h3>
    </div>
    <div class="card-body">
      <div class="grid grid-4" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">Department</label>
          <select name="department_id" class="form-control">
            <option value="">-- Select Department --</option>
            <?php foreach ($departments as $dept): ?>
              <option value="<?= $dept['id'] ?>" <?= ($emp['department_id'] == $dept['id']) ? 'selected' : '' ?>>
                <?= e($dept['dept_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Designation</label>
          <select name="designation_id" class="form-control">
            <option value="">-- Select Designation --</option>
            <?php foreach ($designations as $des): ?>
              <option value="<?= $des['id'] ?>" <?= ($emp['designation_id'] == $des['id']) ? 'selected' : '' ?>>
                <?= e($des['designation_title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Employment Type *</label>
          <select name="employment_type" id="employment_type" class="form-control" required>
            <option value="permanent" <?= ($emp['employment_type'] === 'permanent') ? 'selected' : '' ?>>Permanent Staff</option>
            <option value="contract" <?= ($emp['employment_type'] === 'contract') ? 'selected' : '' ?>>Contractual / Fixed Term</option>
            <option value="daily_wages" <?= ($emp['employment_type'] === 'daily_wages') ? 'selected' : '' ?>>Daily Wages (Dihari / Labor)</option>
            <option value="piece_rate" <?= ($emp['employment_type'] === 'piece_rate') ? 'selected' : '' ?>>Piece-Rate (Per unit/job)</option>
            <option value="intern" <?= ($emp['employment_type'] === 'intern') ? 'selected' : '' ?>>Apprentice / Intern</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Employment Status *</label>
          <select name="status" class="form-control" required style="font-weight:600;">
            <option value="active" <?= ($emp['status'] === 'active') ? 'selected' : '' ?>>Active (Currently Working)</option>
            <option value="on_leave" <?= ($emp['status'] === 'on_leave') ? 'selected' : '' ?>>On Leave</option>
            <option value="resigned" <?= ($emp['status'] === 'resigned') ? 'selected' : '' ?>>Resigned</option>
            <option value="terminated" <?= ($emp['status'] === 'terminated') ? 'selected' : '' ?>>Terminated / Inactive</option>
          </select>
        </div>
      </div>

      <div class="form-group" style="margin-top:1rem; max-width:300px;">
        <label class="form-label">Date of Joining</label>
        <input type="date" name="date_of_joining" class="form-control" value="<?= e($emp['date_of_joining'] ?? '') ?>">
      </div>
    </div>
  </div>

  <!-- Section 3: Payroll Frequency & Pay Rates -->
  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header">
      <h3 class="card-title">💵 Compensation & Payroll Cycle</h3>
    </div>
    <div class="card-body">
      <div class="grid grid-3" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">Payroll Cycle *</label>
          <select name="payroll_cycle_id" id="payroll_cycle_id" class="form-control" required>
            <?php foreach ($cycles as $cyc): ?>
              <option value="<?= $cyc['id'] ?>" <?= ($emp['payroll_cycle_id'] == $cyc['id']) ? 'selected' : '' ?>>
                <?= e($cyc['cycle_name']) ?> (<?= $cyc['frequency_days'] > 0 ? "Every {$cyc['frequency_days']} days" : 'Flexible / Output' ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Pay Calculation Mode *</label>
          <select name="pay_rate_type" id="pay_rate_type" class="form-control" required onchange="updateRateLabels()">
            <option value="fixed_salary" <?= ($emp['pay_rate_type'] === 'fixed_salary') ? 'selected' : '' ?>>Fixed Base Salary (Monthly)</option>
            <option value="daily" <?= ($emp['pay_rate_type'] === 'daily') ? 'selected' : '' ?>>Daily Rate (Per Day Worked)</option>
            <option value="hourly" <?= ($emp['pay_rate_type'] === 'hourly') ? 'selected' : '' ?>>Hourly Wage</option>
            <option value="piece_rate" <?= ($emp['pay_rate_type'] === 'piece_rate') ? 'selected' : '' ?>>Piece-Rate (Per Unit Produced)</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" id="basic_rate_label">Basic Pay Rate (Rs.) *</label>
          <input type="number" step="0.01" name="basic_rate" id="basic_rate" class="form-control" required value="<?= e($emp['basic_rate']) ?>" style="font-size:1.1rem; font-weight:700;">
          <small id="basic_rate_hint" class="form-text" style="color:var(--text-muted);">Amount per cycle or standard day.</small>
        </div>

        <div class="form-group">
          <label class="form-label">Overtime / Extra Hourly Rate (Rs.)</label>
          <input type="number" step="0.01" name="hourly_rate" id="hourly_rate" class="form-control" value="<?= e($emp['hourly_rate']) ?>">
        </div>
      </div>
    </div>
  </div>

  <!-- Section 4: Payment Method & Banking Details -->
  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header">
      <h3 class="card-title">🏦 Payment Method & Bank Account</h3>
    </div>
    <div class="card-body">
      <div class="grid grid-4" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">Disbursement Mode *</label>
          <select name="payment_method" class="form-control" id="payment_method">
            <option value="cash" <?= ($emp['payment_method'] === 'cash') ? 'selected' : '' ?>>Cash on Hand (Voucher)</option>
            <option value="bank_transfer" <?= ($emp['payment_method'] === 'bank_transfer') ? 'selected' : '' ?>>Direct Bank Transfer</option>
            <option value="cheque" <?= ($emp['payment_method'] === 'cheque') ? 'selected' : '' ?>>Bank Cheque</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Bank Name</label>
          <input type="text" name="bank_name" class="form-control" value="<?= e($emp['bank_name'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Account Title</label>
          <input type="text" name="bank_account_title" class="form-control" value="<?= e($emp['bank_account_title'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">IBAN / Account Number</label>
          <input type="text" name="bank_account_no" class="form-control" value="<?= e($emp['bank_account_no'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group" style="margin-top:1rem;">
        <label class="form-label">Notes & Remarks</label>
        <textarea name="notes" class="form-control" rows="2"><?= e($emp['notes'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <!-- Form Actions -->
  <div style="display:flex; justify-content:flex-end; gap:1rem; margin-bottom:2rem;">
    <a href="<?= APP_URL ?>/modules/staff/view.php?id=<?= $emp['id'] ?>" class="btn btn-secondary">Cancel</a>
    <button type="submit" class="btn btn-primary" style="padding:0.75rem 2rem; font-size:1rem;">
      💾 Update Staff Record
    </button>
  </div>
</form>

<script>
function updateRateLabels() {
  const mode = document.getElementById('pay_rate_type').value;
  const label = document.getElementById('basic_rate_label');
  const hint = document.getElementById('basic_rate_hint');

  if (mode === 'daily') {
    label.innerText = 'Daily Wage Rate (Rs. / day) *';
    hint.innerText = 'Standard wage for 1 working day.';
  } else if (mode === 'hourly') {
    label.innerText = 'Hourly Rate (Rs. / hr) *';
    hint.innerText = 'Standard pay per regular hour.';
  } else if (mode === 'piece_rate') {
    label.innerText = 'Rate Per Piece / Job (Rs.) *';
    hint.innerText = 'Standard wage per unit produced.';
  } else {
    label.innerText = 'Basic Monthly Salary (Rs.) *';
    hint.innerText = 'Fixed monthly package amount.';
  }
}
document.addEventListener('DOMContentLoaded', updateRateLabels);
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
