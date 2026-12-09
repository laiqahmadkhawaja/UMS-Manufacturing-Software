<?php
$page_title = 'Register Staff Member';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('staff', 'create');

$db = get_db_connection();
$company_id = current_company_id();

// Fetch options
$departments = $db->query("SELECT id, dept_name, dept_code FROM departments WHERE company_id = {$company_id} AND status = 'active' ORDER BY dept_name ASC")->fetchAll();
$designations = $db->query("SELECT id, designation_title, designation_code, department_id FROM designations WHERE company_id = {$company_id} AND status = 'active' ORDER BY designation_title ASC")->fetchAll();
$cycles = $db->query("SELECT id, cycle_name, cycle_code, frequency_days FROM payroll_cycles WHERE company_id = {$company_id} ORDER BY is_system DESC, id ASC")->fetchAll();

$errors = [];
$auto_code = generate_doc_number('employee', $company_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $employee_code      = trim($_POST['employee_code'] ?? '');
    $full_name          = trim($_POST['full_name'] ?? '');
    $father_name        = trim($_POST['father_name'] ?? '');
    $cnic               = trim($_POST['cnic'] ?? '');
    $phone              = trim($_POST['phone'] ?? '');
    $email              = trim($_POST['email'] ?? '');
    $address            = trim($_POST['address'] ?? '');
    $department_id      = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
    $designation_id     = !empty($_POST['designation_id']) ? (int)$_POST['designation_id'] : null;
    $employment_type    = trim($_POST['employment_type'] ?? 'permanent');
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

    if (empty($employee_code)) $errors[] = "Employee Code is required.";
    if (empty($full_name)) $errors[] = "Full Name is required.";
    if (empty($payroll_cycle_id)) $errors[] = "Payroll Cycle is required.";
    if ($basic_rate < 0) $errors[] = "Basic Rate cannot be negative.";

    // Check duplicate code
    if (empty($errors)) {
        $check = $db->prepare("SELECT id FROM employees WHERE company_id = ? AND employee_code = ?");
        $check->execute([$company_id, $employee_code]);
        if ($check->fetch()) {
            $errors[] = "Employee Code '{$employee_code}' already exists.";
        }
    }

    if (empty($errors)) {
        $insert = $db->prepare("
            INSERT INTO employees (
                company_id, employee_code, full_name, father_name, cnic, phone, email, address,
                department_id, designation_id, employment_type, payroll_cycle_id,
                pay_rate_type, basic_rate, hourly_rate, payment_method,
                bank_name, bank_account_title, bank_account_no, date_of_joining,
                status, notes, created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?, ?,
                'active', ?, NOW()
            )
        ");
        $insert->execute([
            $company_id, $employee_code, $full_name, $father_name, $cnic, $phone, $email, $address,
            $department_id, $designation_id, $employment_type, $payroll_cycle_id,
            $pay_rate_type, $basic_rate, $hourly_rate, $payment_method,
            $bank_name, $bank_account_title, $bank_account_no, $date_of_joining,
            $notes
        ]);

        $employee_id = $db->lastInsertId();
        audit_log('staff_created', "Registered staff member $full_name ($employee_code)", 'employees', $employee_id);

        redirect(APP_URL . "/modules/staff/view.php?id=" . $employee_id . "&created=1");
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Register New Staff Member</h1>
    <p class="page-subtitle">Add personnel, factory operators, daily wage laborers, or administrative staff</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/staff/index.php" class="btn btn-secondary">
      <span>⬅ Back to Staff Directory</span>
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
          <label class="form-label">Employee Code *</label>
          <input type="text" name="employee_code" class="form-control" required value="<?= e($_POST['employee_code'] ?? $auto_code) ?>" style="font-weight:600;">
          <small class="form-text" style="color:var(--text-muted);">Auto-generated sequence, or enter custom badge ID.</small>
        </div>

        <div class="form-group">
          <label class="form-label">Full Name *</label>
          <input type="text" name="full_name" class="form-control" required placeholder="e.g. Muhammad Aslam" value="<?= e($_POST['full_name'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Father / Guardian Name</label>
          <input type="text" name="father_name" class="form-control" placeholder="e.g. Abdul Ghaffar" value="<?= e($_POST['father_name'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">CNIC / National ID</label>
          <input type="text" name="cnic" class="form-control" placeholder="35201-XXXXXXX-X" value="<?= e($_POST['cnic'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Phone Number</label>
          <input type="text" name="phone" class="form-control" placeholder="0300-XXXXXXX" value="<?= e($_POST['phone'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Email Address</label>
          <input type="email" name="email" class="form-control" placeholder="aslam@factory.com" value="<?= e($_POST['email'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group" style="margin-top:1rem;">
        <label class="form-label">Residential Address</label>
        <textarea name="address" class="form-control" rows="2" placeholder="Street address, city, postal code..."><?= e($_POST['address'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <!-- Section 2: Department & Employment Role -->
  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header">
      <h3 class="card-title">🏢 Department & Role Assignment</h3>
    </div>
    <div class="card-body">
      <div class="grid grid-3" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">Department</label>
          <select name="department_id" id="department_id" class="form-control">
            <option value="">-- Select Department --</option>
            <?php foreach ($departments as $dept): ?>
              <option value="<?= $dept['id'] ?>" <?= (isset($_POST['department_id']) && $_POST['department_id'] == $dept['id']) ? 'selected' : '' ?>>
                <?= e($dept['dept_name']) ?> (<?= e($dept['dept_code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Designation</label>
          <select name="designation_id" id="designation_id" class="form-control">
            <option value="">-- Select Designation --</option>
            <?php foreach ($designations as $des): ?>
              <option value="<?= $des['id'] ?>" data-dept="<?= $des['department_id'] ?>" <?= (isset($_POST['designation_id']) && $_POST['designation_id'] == $des['id']) ? 'selected' : '' ?>>
                <?= e($des['designation_title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Employment Type *</label>
          <select name="employment_type" id="employment_type" class="form-control" required onchange="handleTypeChange()">
            <option value="permanent" <?= (($_POST['employment_type'] ?? '') === 'permanent') ? 'selected' : '' ?>>Permanent Staff</option>
            <option value="contract" <?= (($_POST['employment_type'] ?? '') === 'contract') ? 'selected' : '' ?>>Contractual / Fixed Term</option>
            <option value="daily_wages" <?= (($_POST['employment_type'] ?? '') === 'daily_wages') ? 'selected' : '' ?>>Daily Wages (Dihari / Labor)</option>
            <option value="piece_rate" <?= (($_POST['employment_type'] ?? '') === 'piece_rate') ? 'selected' : '' ?>>Piece-Rate (Per unit/job)</option>
            <option value="intern" <?= (($_POST['employment_type'] ?? '') === 'intern') ? 'selected' : '' ?>>Apprentice / Intern</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Date of Joining</label>
          <input type="date" name="date_of_joining" class="form-control" value="<?= e($_POST['date_of_joining'] ?? date('Y-m-d')) ?>">
        </div>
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
          <select name="payroll_cycle_id" id="payroll_cycle_id" class="form-control" required onchange="handleCycleChange()">
            <?php foreach ($cycles as $cyc): ?>
              <option value="<?= $cyc['id'] ?>" data-code="<?= e($cyc['cycle_code']) ?>" <?= (isset($_POST['payroll_cycle_id']) && $_POST['payroll_cycle_id'] == $cyc['id']) ? 'selected' : (($cyc['cycle_code'] === 'monthly') ? 'selected' : '') ?>>
                <?= e($cyc['cycle_name']) ?> (<?= $cyc['frequency_days'] > 0 ? "Every {$cyc['frequency_days']} days" : 'Flexible / Output based' ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <small class="form-text" style="color:var(--text-muted);">Determines which payroll run batches this employee is included in.</small>
        </div>

        <div class="form-group">
          <label class="form-label">Pay Calculation Mode *</label>
          <select name="pay_rate_type" id="pay_rate_type" class="form-control" required onchange="updateRateLabels()">
            <option value="fixed_salary" <?= (($_POST['pay_rate_type'] ?? '') === 'fixed_salary') ? 'selected' : '' ?>>Fixed Base Salary (Monthly)</option>
            <option value="daily" <?= (($_POST['pay_rate_type'] ?? '') === 'daily') ? 'selected' : '' ?>>Daily Rate (Per Day Worked)</option>
            <option value="hourly" <?= (($_POST['pay_rate_type'] ?? '') === 'hourly') ? 'selected' : '' ?>>Hourly Wage</option>
            <option value="piece_rate" <?= (($_POST['pay_rate_type'] ?? '') === 'piece_rate') ? 'selected' : '' ?>>Piece-Rate (Per Unit Produced)</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" id="basic_rate_label">Basic Pay Rate (Rs.) *</label>
          <input type="number" step="0.01" name="basic_rate" id="basic_rate" class="form-control" required value="<?= e($_POST['basic_rate'] ?? '0.00') ?>" style="font-size:1.1rem; font-weight:700;">
          <small id="basic_rate_hint" class="form-text" style="color:var(--text-muted);">Amount per cycle or standard day.</small>
        </div>

        <div class="form-group">
          <label class="form-label">Overtime / Extra Hourly Rate (Rs.)</label>
          <input type="number" step="0.01" name="hourly_rate" id="hourly_rate" class="form-control" value="<?= e($_POST['hourly_rate'] ?? '0.00') ?>">
          <small class="form-text" style="color:var(--text-muted);">Rate per hour for overtime shifts.</small>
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
          <select name="payment_method" class="form-control" id="payment_method" onchange="toggleBankFields()">
            <option value="cash" <?= (($_POST['payment_method'] ?? '') === 'cash') ? 'selected' : '' ?>>Cash on Hand (Voucher)</option>
            <option value="bank_transfer" <?= (($_POST['payment_method'] ?? '') === 'bank_transfer') ? 'selected' : '' ?>>Direct Bank Transfer</option>
            <option value="cheque" <?= (($_POST['payment_method'] ?? '') === 'cheque') ? 'selected' : '' ?>>Bank Cheque</option>
          </select>
        </div>

        <div class="form-group bank-field">
          <label class="form-label">Bank Name</label>
          <input type="text" name="bank_name" class="form-control" placeholder="e.g. Meezan Bank, HBL" value="<?= e($_POST['bank_name'] ?? '') ?>">
        </div>

        <div class="form-group bank-field">
          <label class="form-label">Account Title</label>
          <input type="text" name="bank_account_title" class="form-control" placeholder="Account Holder Name" value="<?= e($_POST['bank_account_title'] ?? '') ?>">
        </div>

        <div class="form-group bank-field">
          <label class="form-label">IBAN / Account Number</label>
          <input type="text" name="bank_account_no" class="form-control" placeholder="PK00MEZN0000000000000000" value="<?= e($_POST['bank_account_no'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group" style="margin-top:1rem;">
        <label class="form-label">Notes & Remarks</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="Any additional background, skills, or emergency contact info..."><?= e($_POST['notes'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <!-- Form Actions -->
  <div style="display:flex; justify-content:flex-end; gap:1rem; margin-bottom:2rem;">
    <a href="<?= APP_URL ?>/modules/staff/index.php" class="btn btn-secondary">Cancel</a>
    <button type="submit" class="btn btn-primary" style="padding:0.75rem 2rem; font-size:1rem;">
      💾 Save & Register Staff Member
    </button>
  </div>
</form>

<script>
function handleTypeChange() {
  const empType = document.getElementById('employment_type').value;
  const cycleSelect = document.getElementById('payroll_cycle_id');
  const rateSelect = document.getElementById('pay_rate_type');

  if (empType === 'daily_wages') {
    // Select daily cycle
    for (let opt of cycleSelect.options) {
      if (opt.dataset.code === 'daily') {
        cycleSelect.value = opt.value;
        break;
      }
    }
    rateSelect.value = 'daily';
  } else if (empType === 'piece_rate') {
    for (let opt of cycleSelect.options) {
      if (opt.dataset.code === 'piece_rate') {
        cycleSelect.value = opt.value;
        break;
      }
    }
    rateSelect.value = 'piece_rate';
  } else if (empType === 'permanent') {
    for (let opt of cycleSelect.options) {
      if (opt.dataset.code === 'monthly') {
        cycleSelect.value = opt.value;
        break;
      }
    }
    rateSelect.value = 'fixed_salary';
  }
  updateRateLabels();
}

function handleCycleChange() {
  const cycleSelect = document.getElementById('payroll_cycle_id');
  const selectedOpt = cycleSelect.options[cycleSelect.selectedIndex];
  const code = selectedOpt ? selectedOpt.dataset.code : '';
  const rateSelect = document.getElementById('pay_rate_type');

  if (code === 'daily') {
    rateSelect.value = 'daily';
  } else if (code === 'piece_rate') {
    rateSelect.value = 'piece_rate';
  } else if (code === 'monthly') {
    rateSelect.value = 'fixed_salary';
  }
  updateRateLabels();
}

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

function toggleBankFields() {
  const method = document.getElementById('payment_method').value;
  const bankFields = document.querySelectorAll('.bank-field');
  bankFields.forEach(el => {
    el.style.opacity = (method === 'cash') ? '0.6' : '1';
  });
}

document.addEventListener('DOMContentLoaded', () => {
  updateRateLabels();
  toggleBankFields();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
