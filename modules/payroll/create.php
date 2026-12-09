<?php
$page_title = 'Run Payroll';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('payroll', 'create');

$db = get_db_connection();
$company_id = current_company_id();
$user_id = current_user_id();

// Fetch cycles
$cycles = $db->query("SELECT id, cycle_name, cycle_code, frequency_days FROM payroll_cycles WHERE company_id = {$company_id} ORDER BY is_system DESC, id ASC")->fetchAll();

// Selected cycle
$selected_cycle_id = (int)($_GET['cycle_id'] ?? 0);
if ($selected_cycle_id <= 0 && !empty($cycles)) {
    // Default to monthly or first cycle
    foreach ($cycles as $c) {
        if ($c['cycle_code'] === 'monthly') {
            $selected_cycle_id = $c['id'];
            break;
        }
    }
    if ($selected_cycle_id <= 0) $selected_cycle_id = $cycles[0]['id'];
}

// Find current cycle object
$current_cycle = null;
foreach ($cycles as $c) {
    if ($c['id'] == $selected_cycle_id) {
        $current_cycle = $c;
        break;
    }
}

// Compute default dates based on cycle
$today = date('Y-m-d');
$default_start = date('Y-m-01');
$default_end = date('Y-m-t');
$default_title = date('F Y') . ' Staff Payroll';

if ($current_cycle) {
    if ($current_cycle['cycle_code'] === 'daily') {
        $default_start = $today;
        $default_end = $today;
        $default_title = 'Daily Wages - ' . date('d M Y');
    } elseif ($current_cycle['cycle_code'] === 'weekly') {
        $default_start = date('Y-m-d', strtotime('monday this week'));
        $default_end = date('Y-m-d', strtotime('sunday this week'));
        $default_title = 'Weekly Labor Wages (' . date('d M', strtotime($default_start)) . ' - ' . date('d M Y', strtotime($default_end)) . ')';
    } elseif ($current_cycle['cycle_code'] === 'bi_weekly') {
        $default_start = (date('j') <= 15) ? date('Y-m-01') : date('Y-m-16');
        $default_end = (date('j') <= 15) ? date('Y-m-15') : date('Y-m-t');
        $default_title = 'Bi-Weekly Payroll (' . date('d M', strtotime($default_start)) . ' - ' . date('d M Y', strtotime($default_end)) . ')';
    } elseif ($current_cycle['cycle_code'] === 'piece_rate') {
        $default_start = date('Y-m-d', strtotime('-7 days'));
        $default_end = $today;
        $default_title = 'Piece-Rate Job Payout - ' . date('d M Y');
    }
}

$period_start = trim($_GET['period_start'] ?? $default_start);
$period_end   = trim($_GET['period_end'] ?? $default_end);
$payroll_title = trim($_GET['title'] ?? $default_title);
$show_all_staff = isset($_GET['all_staff']) && $_GET['all_staff'] == '1';

// Fetch active employees matching the cycle or all
$empQuery = "
    SELECT e.*, d.dept_name, des.designation_title, pc.cycle_name, pc.cycle_code
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN designations des ON e.designation_id = des.id
    LEFT JOIN payroll_cycles pc ON e.payroll_cycle_id = pc.id
    WHERE e.company_id = ? AND e.status = 'active'
";
$empParams = [$company_id];

if (!$show_all_staff && $selected_cycle_id > 0) {
    $empQuery .= " AND e.payroll_cycle_id = ?";
    $empParams[] = $selected_cycle_id;
}
$empQuery .= " ORDER BY e.department_id ASC, e.full_name ASC";

$empStmt = $db->prepare($empQuery);
$empStmt->execute($empParams);
$active_employees = $empStmt->fetchAll();

// Handle Form Submission
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $cycle_id     = (int)($_POST['payroll_cycle_id'] ?? 0);
    $p_title      = trim($_POST['title'] ?? '');
    $p_start      = trim($_POST['period_start'] ?? '');
    $p_end        = trim($_POST['period_end'] ?? '');
    $p_pay_date   = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $notes        = trim($_POST['notes'] ?? '');
    $save_status  = trim($_POST['save_status'] ?? 'draft');
    $items        = $_POST['items'] ?? [];

    if (empty($p_title)) $errors[] = "Payroll Title is required.";
    if (empty($p_start) || empty($p_end)) $errors[] = "Period Start and End dates are required.";
    if (empty($items)) $errors[] = "At least one employee must be included in the payroll.";

    // Filter checked items
    $selected_items = [];
    $tot_basic = 0.0;
    $tot_ot = 0.0;
    $tot_allow = 0.0;
    $tot_ded = 0.0;
    $tot_gross = 0.0;
    $tot_net = 0.0;

    foreach ($items as $emp_id => $row) {
        if (!isset($row['include']) || $row['include'] != '1') continue;

        $basic_rate   = (float)($row['basic_rate'] ?? 0);
        $rate_type    = trim($row['rate_type'] ?? 'fixed_salary');
        $days_worked  = (float)($row['days_worked'] ?? 0);
        $hours_worked = (float)($row['hours_worked'] ?? 0);
        $ot_hours     = (float)($row['ot_hours'] ?? 0);
        $ot_amount    = (float)($row['ot_amount'] ?? 0);
        $allowances   = (float)($row['allowances'] ?? 0);
        $deductions   = (float)($row['deductions'] ?? 0);
        $gross_pay    = (float)($row['gross_pay'] ?? 0);
        $net_pay      = (float)($row['net_pay'] ?? 0);

        $tot_basic += $basic_rate;
        $tot_ot += $ot_amount;
        $tot_allow += $allowances;
        $tot_ded += $deductions;
        $tot_gross += $gross_pay;
        $tot_net += $net_pay;

        $selected_items[] = [
            'employee_id'     => (int)$emp_id,
            'basic_rate'      => $basic_rate,
            'rate_type'       => $rate_type,
            'days_worked'     => $days_worked,
            'hours_worked'    => $hours_worked,
            'overtime_hours'  => $ot_hours,
            'overtime_amount' => $ot_amount,
            'allowances'      => $allowances,
            'deductions'      => $deductions,
            'gross_pay'       => $gross_pay,
            'net_pay'         => $net_pay,
        ];
    }

    if (empty($selected_items)) {
        $errors[] = "Please select at least one staff member checkbox to include in this payroll sheet.";
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $payroll_num = generate_doc_number('payroll', $company_id);

            $insPayroll = $db->prepare("
                INSERT INTO payrolls (
                    company_id, payroll_number, payroll_cycle_id, title,
                    period_start, period_end, payment_date,
                    total_basic, total_overtime, total_allowances, total_deductions,
                    total_gross, total_net, status, notes, created_by, created_at
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, NOW()
                )
            ");
            $insPayroll->execute([
                $company_id, $payroll_num, $cycle_id, $p_title,
                $p_start, $p_end, $p_pay_date,
                $tot_basic, $tot_ot, $tot_allow, $tot_ded,
                $tot_gross, $tot_net, $save_status, $notes, $user_id
            ]);
            $payroll_id = $db->lastInsertId();

            $insItem = $db->prepare("
                INSERT INTO payroll_items (
                    payroll_id, employee_id, basic_rate, rate_type,
                    days_worked, hours_worked, overtime_hours, overtime_amount,
                    allowances, deductions, gross_pay, net_pay, payment_status
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?, 'pending'
                )
            ");

            foreach ($selected_items as $si) {
                $insItem->execute([
                    $payroll_id, $si['employee_id'], $si['basic_rate'], $si['rate_type'],
                    $si['days_worked'], $si['hours_worked'], $si['overtime_hours'], $si['overtime_amount'],
                    $si['allowances'], $si['deductions'], $si['gross_pay'], $si['net_pay']
                ]);
            }

            $db->commit();
            audit_log('payroll_created', "Created payroll run $payroll_num ($p_title) for " . count($selected_items) . " staff members", 'payrolls', $payroll_id);

            redirect(APP_URL . "/modules/payroll/view.php?id=" . $payroll_id . "&created=1");
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Failed to save payroll: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Generate Payroll Run Sheet</h1>
    <p class="page-subtitle">Configure cycle, dates, and review attendance/rates before approval or disbursement</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/payroll/index.php" class="btn btn-secondary">
      <span>⬅ Back to Payroll List</span>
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

<!-- Step 1: Cycle & Period Filter Box -->
<div class="card" style="margin-bottom:1.5rem; background:var(--bg-card); border-left:4px solid var(--primary);">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h3 class="card-title">1️⃣ Payroll Frequency & Period Setup</h3>
    <div>
      <span class="badge badge-info" style="font-size:0.8rem;"><?= count($active_employees) ?> Staff Available</span>
    </div>
  </div>
  <div class="card-body">
    <form method="GET" id="cycleForm" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:1rem; align-items:flex-end;">
      <div class="form-group">
        <label class="form-label" style="font-weight:600;">Select Payroll Cycle</label>
        <select name="cycle_id" class="form-control" onchange="document.getElementById('cycleForm').submit()" style="font-weight:600;">
          <?php foreach ($cycles as $cyc): ?>
            <option value="<?= $cyc['id'] ?>" <?= ($selected_cycle_id == $cyc['id']) ? 'selected' : '' ?>>
              <?= e($cyc['cycle_name']) ?> (<?= $cyc['frequency_days'] > 0 ? $cyc['frequency_days'] . ' days' : 'Custom' ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Period Start Date</label>
        <input type="date" name="period_start" class="form-control" value="<?= e($period_start) ?>">
      </div>

      <div class="form-group">
        <label class="form-label">Period End Date</label>
        <input type="date" name="period_end" class="form-control" value="<?= e($period_end) ?>">
      </div>

      <div class="form-group">
        <label class="form-label">Include All Staff?</label>
        <select name="all_staff" class="form-control" onchange="document.getElementById('cycleForm').submit()">
          <option value="0" <?= !$show_all_staff ? 'selected' : '' ?>>Only <?= e($current_cycle['cycle_name'] ?? 'This Cycle') ?> Staff</option>
          <option value="1" <?= $show_all_staff ? 'selected' : '' ?>>Include All Active Employees</option>
        </select>
      </div>

      <div>
        <button type="submit" class="btn btn-secondary" style="width:100%;">🔄 Refresh Sheet</button>
      </div>
    </form>
  </div>
</div>

<!-- Step 2: Payroll Computation Sheet -->
<form method="POST" id="payrollSheetForm">
  <?= csrf_field() ?>
  <input type="hidden" name="payroll_cycle_id" value="<?= $selected_cycle_id ?>">

  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
      <div>
        <h3 class="card-title">2️⃣ Payroll Batch Title & Info</h3>
      </div>
      <div style="display:flex; gap:0.5rem; align-items:center;">
        <label style="margin:0; font-size:0.875rem; cursor:pointer;">
          <input type="checkbox" id="selectAllCheckbox" checked onchange="toggleSelectAll(this)"> <strong>Select / Deselect All</strong>
        </label>
      </div>
    </div>
    <div class="card-body">
      <div class="grid grid-3" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">Payroll Run Title *</label>
          <input type="text" name="title" class="form-control" required value="<?= e($payroll_title) ?>" style="font-weight:600;">
        </div>
        <div class="form-group">
          <label class="form-label">Period Start</label>
          <input type="date" name="period_start" class="form-control" value="<?= e($period_start) ?>" readonly style="background:var(--bg-hover);">
        </div>
        <div class="form-group">
          <label class="form-label">Period End</label>
          <input type="date" name="period_end" class="form-control" value="<?= e($period_end) ?>" readonly style="background:var(--bg-hover);">
        </div>
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header">
      <h3 class="card-title">3️⃣ Staff Pay Calculation Sheet</h3>
      <small style="color:var(--text-muted);">Adjust days worked, overtime hours, bonus allowances, or deductions. Net totals recalculate live.</small>
    </div>
    <div class="table-responsive">
      <table class="table" id="payrollTable" style="vertical-align:middle;">
        <thead>
          <tr>
            <th style="width:40px; text-align:center;">Inc</th>
            <th>Staff Member</th>
            <th style="min-width:120px;">Rate & Mode</th>
            <th style="min-width:90px;">Days / Units</th>
            <th style="min-width:80px;">OT Hrs</th>
            <th style="min-width:95px;">OT Pay</th>
            <th style="min-width:100px;">Allowances</th>
            <th style="min-width:100px;">Deductions</th>
            <th style="min-width:115px; text-align:right;">Net Payable</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($active_employees)): ?>
            <tr>
              <td colspan="9" style="text-align:center; padding:2.5rem; color:var(--text-muted);">
                No active staff found assigned to cycle "<?= e($current_cycle['cycle_name'] ?? '') ?>".<br>
                <a href="<?= APP_URL ?>/modules/staff/create.php" class="btn btn-sm btn-primary" style="margin-top:0.75rem;">➕ Register Staff for this Cycle</a>
              </td>
            </tr>
          <?php else: foreach ($active_employees as $idx => $emp): ?>
            <?php
              $is_daily = ($emp['pay_rate_type'] === 'daily' || ($current_cycle['cycle_code'] ?? '') === 'daily');
              $is_weekly = ($current_cycle['cycle_code'] ?? '') === 'weekly';
              $is_piece = ($emp['pay_rate_type'] === 'piece_rate');

              // Default days worked
              $default_days = 30;
              if ($is_daily) $default_days = 1;
              elseif ($is_weekly) $default_days = 6;
              elseif ($is_piece) $default_days = 1;

              $emp_id = $emp['id'];
            ?>
            <tr class="payroll-row" id="row_<?= $emp_id ?>" data-emp-id="<?= $emp_id ?>">
              <!-- Include Checkbox -->
              <td style="text-align:center;">
                <input type="checkbox" name="items[<?= $emp_id ?>][include]" value="1" class="emp-check" checked onchange="calcRow(<?= $emp_id ?>)">
              </td>

              <!-- Staff Info -->
              <td>
                <div style="font-weight:600;"><?= e($emp['full_name']) ?></div>
                <div style="font-size:0.75rem; color:var(--text-muted);">
                  <code><?= e($emp['employee_code']) ?></code> &bull; <?= e($emp['designation_title'] ?? $emp['dept_name']) ?>
                </div>
              </td>

              <!-- Base Rate -->
              <td>
                <div style="font-weight:600;">Rs. <?= number_format($emp['basic_rate'], 2) ?></div>
                <div style="font-size:0.75rem; color:var(--text-muted);">
                  <?= ucfirst(str_replace('_', ' ', $emp['pay_rate_type'])) ?>
                </div>
                <input type="hidden" name="items[<?= $emp_id ?>][basic_rate]" id="base_rate_<?= $emp_id ?>" value="<?= $emp['basic_rate'] ?>">
                <input type="hidden" name="items[<?= $emp_id ?>][rate_type]" id="rate_type_<?= $emp_id ?>" value="<?= e($emp['pay_rate_type']) ?>">
                <input type="hidden" id="hourly_rate_<?= $emp_id ?>" value="<?= $emp['hourly_rate'] ?>">
              </td>

              <!-- Days / Units -->
              <td>
                <input type="number" step="0.5" min="0" name="items[<?= $emp_id ?>][days_worked]" id="days_<?= $emp_id ?>" class="form-control form-control-sm" value="<?= $default_days ?>" oninput="calcRow(<?= $emp_id ?>)" style="padding:0.25rem 0.5rem; text-align:center;">
              </td>

              <!-- OT Hours -->
              <td>
                <input type="number" step="0.5" min="0" name="items[<?= $emp_id ?>][ot_hours]" id="ot_hrs_<?= $emp_id ?>" class="form-control form-control-sm" value="0" oninput="calcRow(<?= $emp_id ?>)" style="padding:0.25rem 0.5rem; text-align:center;">
                <input type="hidden" name="items[<?= $emp_id ?>][hours_worked]" id="hrs_worked_<?= $emp_id ?>" value="0">
              </td>

              <!-- OT Amount -->
              <td>
                <input type="number" step="0.01" min="0" name="items[<?= $emp_id ?>][ot_amount]" id="ot_amt_<?= $emp_id ?>" class="form-control form-control-sm" value="0.00" oninput="calcNetOnly(<?= $emp_id ?>)" style="padding:0.25rem 0.5rem;">
              </td>

              <!-- Allowances -->
              <td>
                <input type="number" step="0.01" min="0" name="items[<?= $emp_id ?>][allowances]" id="allow_<?= $emp_id ?>" class="form-control form-control-sm" value="0.00" oninput="calcNetOnly(<?= $emp_id ?>)" style="padding:0.25rem 0.5rem;">
              </td>

              <!-- Deductions -->
              <td>
                <input type="number" step="0.01" min="0" name="items[<?= $emp_id ?>][deductions]" id="ded_<?= $emp_id ?>" class="form-control form-control-sm" value="0.00" oninput="calcNetOnly(<?= $emp_id ?>)" style="padding:0.25rem 0.5rem; color:var(--danger);">
              </td>

              <!-- Net Payable -->
              <td style="text-align:right;">
                <input type="hidden" name="items[<?= $emp_id ?>][gross_pay]" id="gross_<?= $emp_id ?>" value="0.00">
                <input type="hidden" name="items[<?= $emp_id ?>][net_pay]" id="net_<?= $emp_id ?>" value="0.00">
                <div id="net_display_<?= $emp_id ?>" style="font-weight:700; font-size:1.05rem; color:var(--success);">
                  Rs. 0.00
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Bottom Summary & Action Bar -->
  <div class="card" style="position:sticky; bottom:0.5rem; z-index:100; box-shadow:0 8px 24px rgba(0,0,0,0.18); background:var(--bg-card); border-top:2px solid var(--primary);">
    <div class="card-body" style="padding:1rem 1.5rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1.5rem;">
      <div style="display:flex; gap:1.5rem; align-items:center; flex-wrap:wrap;">
        <div>
          <div style="font-size:0.75rem; color:var(--text-muted); text-transform:uppercase;">Included Staff</div>
          <div id="sumStaff" style="font-size:1.2rem; font-weight:700;">0</div>
        </div>
        <div>
          <div style="font-size:0.75rem; color:var(--text-muted); text-transform:uppercase;">Total Basic Pay</div>
          <div id="sumBasic" style="font-size:1.1rem; font-weight:600;">Rs. 0.00</div>
        </div>
        <div>
          <div style="font-size:0.75rem; color:var(--text-muted); text-transform:uppercase;">Overtime</div>
          <div id="sumOT" style="font-size:1.1rem; font-weight:600;">Rs. 0.00</div>
        </div>
        <div>
          <div style="font-size:0.75rem; color:var(--text-muted); text-transform:uppercase;">Allowances</div>
          <div id="sumAllow" style="font-size:1.1rem; font-weight:600;">Rs. 0.00</div>
        </div>
        <div>
          <div style="font-size:0.75rem; color:var(--text-muted); text-transform:uppercase;">Deductions</div>
          <div id="sumDed" style="font-size:1.1rem; font-weight:600; color:var(--danger);">- Rs. 0.00</div>
        </div>
        <div style="border-left:2px solid var(--border-color); padding-left:1.5rem;">
          <div style="font-size:0.75rem; color:var(--text-muted); text-transform:uppercase;">Total Net Payable</div>
          <div id="sumNet" style="font-size:1.4rem; font-weight:800; color:var(--success);">Rs. 0.00</div>
        </div>
      </div>

      <div style="display:flex; gap:0.75rem;">
        <button type="submit" name="save_status" value="draft" class="btn btn-secondary">
          💾 Save as Draft
        </button>
        <button type="submit" name="save_status" value="approved" class="btn btn-primary" style="padding:0.75rem 1.75rem;">
          ✅ Save & Approve Payroll
        </button>
      </div>
    </div>
  </div>
</form>

<script>
function toggleSelectAll(master) {
  const checks = document.querySelectorAll('.emp-check');
  checks.forEach(c => c.checked = master.checked);
  recalcAll();
}

function calcRow(empId) {
  const check = document.querySelector(`input[name="items[${empId}][include]"]`);
  const row = document.getElementById(`row_${empId}`);
  if (!check || !row) return;

  if (!check.checked) {
    row.style.opacity = '0.4';
    recalcGrandTotals();
    return;
  } else {
    row.style.opacity = '1';
  }

  const baseRate = parseFloat(document.getElementById(`base_rate_${empId}`).value) || 0;
  const rateType = document.getElementById(`rate_type_${empId}`).value;
  const hourlyRate = parseFloat(document.getElementById(`hourly_rate_${empId}`).value) || 0;
  const daysWorked = parseFloat(document.getElementById(`days_${empId}`).value) || 0;
  const otHours = parseFloat(document.getElementById(`ot_hrs_${empId}`).value) || 0;

  // Calculate Overtime amount if hourly rate exists
  let otAmount = parseFloat(document.getElementById(`ot_amt_${empId}`).value) || 0;
  if (otHours > 0) {
    if (hourlyRate > 0) {
      otAmount = otHours * hourlyRate;
    } else if (rateType === 'daily') {
      otAmount = otHours * (baseRate / 8); // 8-hour day
    } else if (rateType === 'fixed_salary') {
      otAmount = otHours * (baseRate / 240); // 30 days * 8 hrs
    }
    document.getElementById(`ot_amt_${empId}`).value = otAmount.toFixed(2);
  }

  // Calculate Base Earnings
  let baseEarnings = 0;
  if (rateType === 'daily' || rateType === 'piece_rate') {
    baseEarnings = baseRate * daysWorked;
  } else if (rateType === 'hourly') {
    baseEarnings = baseRate * (daysWorked * 8);
  } else {
    // Fixed salary: standard 30 day basis
    if (daysWorked >= 30) {
      baseEarnings = baseRate;
    } else {
      baseEarnings = (baseRate / 30) * daysWorked;
    }
  }

  calcNetOnly(empId, baseEarnings);
}

function calcNetOnly(empId, precomputedBase) {
  const baseRate = parseFloat(document.getElementById(`base_rate_${empId}`).value) || 0;
  const rateType = document.getElementById(`rate_type_${empId}`).value;
  const daysWorked = parseFloat(document.getElementById(`days_${empId}`).value) || 0;

  let baseEarnings = precomputedBase;
  if (baseEarnings === undefined) {
    if (rateType === 'daily' || rateType === 'piece_rate') {
      baseEarnings = baseRate * daysWorked;
    } else if (rateType === 'hourly') {
      baseEarnings = baseRate * (daysWorked * 8);
    } else {
      baseEarnings = (daysWorked >= 30) ? baseRate : (baseRate / 30) * daysWorked;
    }
  }

  const otAmount   = parseFloat(document.getElementById(`ot_amt_${empId}`).value) || 0;
  const allowances = parseFloat(document.getElementById(`allow_${empId}`).value) || 0;
  const deductions = parseFloat(document.getElementById(`ded_${empId}`).value) || 0;

  const gross = baseEarnings + otAmount + allowances;
  const net   = Math.max(0, gross - deductions);

  document.getElementById(`gross_${empId}`).value = gross.toFixed(2);
  document.getElementById(`net_${empId}`).value   = net.toFixed(2);
  document.getElementById(`net_display_${empId}`).innerText = 'Rs. ' + net.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

  recalcGrandTotals();
}

function recalcAll() {
  const rows = document.querySelectorAll('.payroll-row');
  rows.forEach(r => {
    const id = r.dataset.empId;
    calcRow(id);
  });
}

function recalcGrandTotals() {
  let staffCount = 0;
  let totBasic = 0;
  let totOT = 0;
  let totAllow = 0;
  let totDed = 0;
  let totNet = 0;

  const rows = document.querySelectorAll('.payroll-row');
  rows.forEach(r => {
    const id = r.dataset.empId;
    const check = document.querySelector(`input[name="items[${id}][include]"]`);
    if (check && check.checked) {
      staffCount++;
      const baseRate = parseFloat(document.getElementById(`base_rate_${id}`).value) || 0;
      const rateType = document.getElementById(`rate_type_${id}`).value;
      const daysWorked = parseFloat(document.getElementById(`days_${id}`).value) || 0;
      
      let baseEarnings = 0;
      if (rateType === 'daily' || rateType === 'piece_rate') {
        baseEarnings = baseRate * daysWorked;
      } else if (rateType === 'hourly') {
        baseEarnings = baseRate * (daysWorked * 8);
      } else {
        baseEarnings = (daysWorked >= 30) ? baseRate : (baseRate / 30) * daysWorked;
      }

      totBasic += baseEarnings;
      totOT    += parseFloat(document.getElementById(`ot_amt_${id}`).value) || 0;
      totAllow += parseFloat(document.getElementById(`allow_${id}`).value) || 0;
      totDed   += parseFloat(document.getElementById(`ded_${id}`).value) || 0;
      totNet   += parseFloat(document.getElementById(`net_${id}`).value) || 0;
    }
  });

  document.getElementById('sumStaff').innerText = staffCount;
  document.getElementById('sumBasic').innerText = 'Rs. ' + totBasic.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  document.getElementById('sumOT').innerText    = 'Rs. ' + totOT.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  document.getElementById('sumAllow').innerText = 'Rs. ' + totAllow.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  document.getElementById('sumDed').innerText   = '- Rs. ' + totDed.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  document.getElementById('sumNet').innerText   = 'Rs. ' + totNet.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

document.addEventListener('DOMContentLoaded', () => {
  recalcAll();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
