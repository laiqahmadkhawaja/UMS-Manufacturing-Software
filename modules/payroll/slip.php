<?php
/**
 * Professional Printable Salary Slip & Wage Voucher
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('payroll', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$companyStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$companyStmt->execute([$company_id]);
$company = $companyStmt->fetch() ?: ['name' => APP_NAME, 'email' => '', 'phone' => '', 'address' => ''];

$item_id = (int)($_GET['id'] ?? 0);
$payroll_id = (int)($_GET['payroll_id'] ?? 0);

if ($item_id > 0) {
    $stmt = $db->prepare("
        SELECT pi.*, p.payroll_number, p.title as payroll_title, p.period_start, p.period_end, p.payment_date, p.status as run_status,
               pc.cycle_name, pc.cycle_code,
               e.employee_code, e.full_name, e.father_name, e.cnic, e.phone, e.payment_method, e.bank_name, e.bank_account_no,
               d.dept_name, des.designation_title
        FROM payroll_items pi
        JOIN payrolls p ON pi.payroll_id = p.id
        JOIN employees e ON pi.employee_id = e.id
        LEFT JOIN payroll_cycles pc ON p.payroll_cycle_id = pc.id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN designations des ON e.designation_id = des.id
        WHERE pi.id = ? AND p.company_id = ?
    ");
    $stmt->execute([$item_id, $company_id]);
    $slips = $stmt->fetchAll();
} elseif ($payroll_id > 0) {
    $stmt = $db->prepare("
        SELECT pi.*, p.payroll_number, p.title as payroll_title, p.period_start, p.period_end, p.payment_date, p.status as run_status,
               pc.cycle_name, pc.cycle_code,
               e.employee_code, e.full_name, e.father_name, e.cnic, e.phone, e.payment_method, e.bank_name, e.bank_account_no,
               d.dept_name, des.designation_title
        FROM payroll_items pi
        JOIN payrolls p ON pi.payroll_id = p.id
        JOIN employees e ON pi.employee_id = e.id
        LEFT JOIN payroll_cycles pc ON p.payroll_cycle_id = pc.id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN designations des ON e.designation_id = des.id
        WHERE p.id = ? AND p.company_id = ?
        ORDER BY e.department_id ASC, e.full_name ASC
    ");
    $stmt->execute([$payroll_id, $company_id]);
    $slips = $stmt->fetchAll();
} else {
    die("Invalid payslip request.");
}

if (empty($slips)) {
    die("No payslip records found.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Salary Slip / Wage Voucher - <?= e($company['name'] ?? APP_NAME) ?></title>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
      margin: 0;
      padding: 20px;
      background: #f4f6f8;
      color: #1e293b;
      font-size: 13px;
      line-height: 1.4;
    }
    .no-print-toolbar {
      max-width: 800px;
      margin: 0 auto 20px auto;
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: #ffffff;
      padding: 12px 20px;
      border-radius: 8px;
      box-shadow: 0 2px 6px rgba(0,0,0,0.08);
    }
    .btn {
      padding: 8px 16px;
      font-weight: 600;
      font-size: 13px;
      border-radius: 6px;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      border: 1px solid transparent;
    }
    .btn-primary { background: #2563eb; color: #ffffff; }
    .btn-secondary { background: #e2e8f0; color: #334155; }
    .payslip-wrapper {
      max-width: 800px;
      margin: 0 auto 30px auto;
      background: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 8px;
      padding: 30px 35px;
      box-shadow: 0 4px 12px rgba(0,0,0,0.05);
      page-break-after: always;
    }
    .payslip-header {
      display: flex;
      justify-content: space-between;
      border-bottom: 2px solid #0f172a;
      padding-bottom: 15px;
      margin-bottom: 20px;
    }
    .company-title {
      font-size: 20px;
      font-weight: 800;
      color: #0f172a;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .company-sub {
      color: #64748b;
      font-size: 11px;
      margin-top: 3px;
    }
    .slip-title-box {
      text-align: right;
    }
    .slip-badge {
      display: inline-block;
      background: #0f172a;
      color: #ffffff;
      padding: 4px 10px;
      font-weight: 700;
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 1px;
      border-radius: 4px;
    }
    .emp-info-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 15px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      padding: 12px 18px;
      margin-bottom: 20px;
    }
    .info-row {
      display: flex;
      margin-bottom: 4px;
    }
    .info-label {
      width: 130px;
      font-weight: 600;
      color: #475569;
    }
    .info-val {
      font-weight: 500;
      color: #0f172a;
    }
    .breakdown-tables {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 15px;
      margin-bottom: 20px;
    }
    .table-box {
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      overflow: hidden;
    }
    .table-box-header {
      background: #f1f5f9;
      font-weight: 700;
      padding: 8px 12px;
      border-bottom: 1px solid #cbd5e1;
      font-size: 12px;
      color: #0f172a;
    }
    .tbl {
      width: 100%;
      border-collapse: collapse;
    }
    .tbl td {
      padding: 7px 12px;
      border-bottom: 1px solid #e2e8f0;
    }
    .tbl tr:last-child td {
      border-bottom: none;
    }
    .tbl .amt {
      text-align: right;
      font-weight: 600;
    }
    .net-box {
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: #eff6ff;
      border: 2px solid #3b82f6;
      border-radius: 6px;
      padding: 12px 20px;
      margin-bottom: 35px;
    }
    .net-label {
      font-size: 14px;
      font-weight: 700;
      color: #1e3a8a;
      text-transform: uppercase;
    }
    .net-amt {
      font-size: 22px;
      font-weight: 900;
      color: #1d4ed8;
    }
    .signatures {
      display: grid;
      grid-template-columns: 1fr 1fr 1fr;
      gap: 20px;
      margin-top: 45px;
      padding-top: 10px;
    }
    .sig-line {
      border-top: 1px dashed #64748b;
      text-align: center;
      padding-top: 6px;
      font-size: 11px;
      font-weight: 600;
      color: #475569;
    }
    @media print {
      body { background: #ffffff; padding: 0; }
      .no-print-toolbar { display: none !important; }
      .payslip-wrapper {
        border: none;
        box-shadow: none;
        padding: 15px;
        margin: 0;
      }
    }
  </style>
</head>
<body>

<div class="no-print-toolbar">
  <div>
    <strong>Printing <?= count($slips) ?> Salary Slip / Wage Voucher(s)</strong>
  </div>
  <div style="display:flex; gap:10px;">
    <button onclick="window.print()" class="btn btn-primary">🖨️ Print Now</button>
    <button onclick="window.close()" class="btn btn-secondary">Close Window</button>
  </div>
</div>

<?php foreach ($slips as $s): ?>
<div class="payslip-wrapper">
  <!-- Header -->
  <div class="payslip-header">
    <div>
      <div class="company-title"><?= e($company['name'] ?? APP_NAME) ?></div>
      <div class="company-sub"><?= e($company['address'] ?? 'Factory Floor & Operations') ?> &bull; Phone: <?= e($company['phone'] ?? '—') ?></div>
    </div>
    <div class="slip-title-box">
      <div class="slip-badge">Wage & Salary Slip</div>
      <div style="font-size:11px; font-weight:700; margin-top:4px;">Payroll # <?= e($s['payroll_number']) ?></div>
      <div style="font-size:10px; color:#64748b;">Disbursed: <?= date('d M Y', strtotime($s['payment_date'])) ?></div>
    </div>
  </div>

  <!-- Employee Info Card -->
  <div class="emp-info-grid">
    <div>
      <div class="info-row">
        <span class="info-label">Staff Name:</span>
        <span class="info-val" style="font-weight:700;"><?= e($s['full_name']) ?></span>
      </div>
      <div class="info-row">
        <span class="info-label">Employee Code:</span>
        <span class="info-val"><code><?= e($s['employee_code']) ?></code></span>
      </div>
      <div class="info-row">
        <span class="info-label">Department:</span>
        <span class="info-val"><?= e($s['dept_name'] ?: 'Production') ?></span>
      </div>
      <div class="info-row">
        <span class="info-label">Designation:</span>
        <span class="info-val"><?= e($s['designation_title'] ?: 'Staff Worker') ?></span>
      </div>
    </div>

    <div>
      <div class="info-row">
        <span class="info-label">Payroll Cycle:</span>
        <span class="info-val" style="text-transform:uppercase; font-weight:700;"><?= e($s['cycle_name']) ?></span>
      </div>
      <div class="info-row">
        <span class="info-label">Pay Period:</span>
        <span class="info-val"><?= date('d M Y', strtotime($s['period_start'])) ?> - <?= date('d M Y', strtotime($s['period_end'])) ?></span>
      </div>
      <div class="info-row">
        <span class="info-label">Days / Units:</span>
        <span class="info-val"><?= number_format($s['days_worked'], 1) ?> worked</span>
      </div>
      <div class="info-row">
        <span class="info-label">Payment Channel:</span>
        <span class="info-val"><?= ucfirst(str_replace('_', ' ', $s['payment_method'])) ?> <?= $s['bank_name'] ? "({$s['bank_name']})" : '' ?></span>
      </div>
    </div>
  </div>

  <!-- Earnings & Deductions Tables -->
  <div class="breakdown-tables">
    
    <!-- Earnings Column -->
    <div class="table-box">
      <div class="table-box-header">EARNINGS & ALLOWANCES</div>
      <table class="tbl">
        <tr>
          <td>Basic Pay Rate (<?= ucfirst(str_replace('_', ' ', $s['rate_type'])) ?>)</td>
          <td class="amt">Rs. <?= number_format($s['basic_rate'], 2) ?></td>
        </tr>
        <tr>
          <td>Earned Basic Wages (<?= number_format($s['days_worked'], 1) ?> units)</td>
          <td class="amt">
            <?php
              $earnedBasic = ($s['rate_type'] === 'daily' || $s['rate_type'] === 'piece_rate')
                ? ($s['basic_rate'] * $s['days_worked'])
                : (($s['days_worked'] >= 30) ? $s['basic_rate'] : ($s['basic_rate'] / 30 * $s['days_worked']));
            ?>
            Rs. <?= number_format($earnedBasic, 2) ?>
          </td>
        </tr>
        <?php if ($s['overtime_amount'] > 0): ?>
        <tr>
          <td>Overtime Shift (<?= number_format($s['overtime_hours'], 1) ?> hrs)</td>
          <td class="amt">Rs. <?= number_format($s['overtime_amount'], 2) ?></td>
        </tr>
        <?php endif; ?>
        <?php if ($s['allowances'] > 0): ?>
        <tr>
          <td>Allowances / Bonus</td>
          <td class="amt">Rs. <?= number_format($s['allowances'], 2) ?></td>
        </tr>
        <?php endif; ?>
        <tr style="background:#f8fafc; font-weight:700;">
          <td>Total Gross Earnings</td>
          <td class="amt">Rs. <?= number_format($s['gross_pay'], 2) ?></td>
        </tr>
      </table>
    </div>

    <!-- Deductions Column -->
    <div class="table-box">
      <div class="table-box-header">DEDUCTIONS & RECOVERIES</div>
      <table class="tbl">
        <tr>
          <td>Advance / Loan Recovery</td>
          <td class="amt">Rs. <?= number_format($s['deductions'], 2) ?></td>
        </tr>
        <tr>
          <td>Statutory / Other Deductions</td>
          <td class="amt">Rs. 0.00</td>
        </tr>
        <tr>
          <td style="color:transparent;">—</td>
          <td class="amt" style="color:transparent;">—</td>
        </tr>
        <?php if ($s['overtime_amount'] > 0 || $s['allowances'] > 0): ?>
        <tr>
          <td style="color:transparent;">—</td>
          <td class="amt" style="color:transparent;">—</td>
        </tr>
        <?php endif; ?>
        <tr style="background:#f8fafc; font-weight:700;">
          <td>Total Deductions</td>
          <td class="amt" style="color:#dc2626;">Rs. <?= number_format($s['deductions'], 2) ?></td>
        </tr>
      </table>
    </div>

  </div>

  <!-- Net Payable Highlight -->
  <div class="net-box">
    <div>
      <div class="net-label">Net Take-Home Pay</div>
      <div style="font-size:11px; color:#475569; margin-top:2px;">Disbursement Status: <strong><?= strtoupper($s['run_status']) ?></strong></div>
    </div>
    <div class="net-amt">
      Rs. <?= number_format($s['net_pay'], 2) ?>
    </div>
  </div>

  <!-- Signatures -->
  <div class="signatures">
    <div class="sig-line">Prepared By (HR / Accounts)</div>
    <div class="sig-line">Checked & Approved By</div>
    <div class="sig-line">Employee Signature / Thumbprint</div>
  </div>

</div>
<?php endforeach; ?>

</body>
</html>
