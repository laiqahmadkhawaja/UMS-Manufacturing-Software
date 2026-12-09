<?php
$page_title = 'Payroll Run Details';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('payroll', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$user_id = current_user_id();
$payroll_id = (int)($_GET['id'] ?? 0);

if ($payroll_id <= 0 && !empty($_GET['payroll_num'])) {
    $fStmt = $db->prepare("SELECT id FROM payrolls WHERE payroll_number = ? AND company_id = ?");
    $fStmt->execute([trim($_GET['payroll_num']), $company_id]);
    $payroll_id = (int)$fStmt->fetchColumn();
}

if ($payroll_id <= 0) {
    redirect(APP_URL . "/modules/payroll/index.php");
}

$message = '';
$error = '';

// Handle Actions (Approve, Disburse / Post to Accounting)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    $action = trim($_POST['action'] ?? '');

    try {
        if ($action === 'approve') {
            require_permission('payroll', 'create');
            $upd = $db->prepare("UPDATE payrolls SET status = 'approved', updated_at = NOW() WHERE id = ? AND company_id = ? AND status = 'draft'");
            $upd->execute([$payroll_id, $company_id]);
            audit_log('payroll_approved', "Approved payroll run #$payroll_id", 'payrolls', $payroll_id);
            $message = "Payroll run approved successfully. Ready for payment disbursement.";

        } elseif ($action === 'disburse_and_post') {
            require_permission('payroll', 'pay');

            $pay_acc_id   = (int)($_POST['payment_account_id'] ?? 0);
            $exp_acc_id   = (int)($_POST['expense_account_id'] ?? 0);
            $pay_date     = trim($_POST['payment_date'] ?? date('Y-m-d'));
            $pay_ref      = trim($_POST['payment_reference'] ?? '');
            $exp_category = trim($_POST['expense_category'] ?? 'Salaries & Staff Wages');
            $pay_method   = trim($_POST['payment_method'] ?? 'bank_transfer');

            if ($pay_acc_id <= 0) throw new Exception("Please select a valid Cash or Bank payment account.");
            if ($exp_acc_id <= 0) throw new Exception("Please select an Expense account for wage debit.");

            // Get current payroll details
            $check = $db->prepare("SELECT * FROM payrolls WHERE id = ? AND company_id = ? FOR UPDATE");
            $check->execute([$payroll_id, $company_id]);
            $pData = $check->fetch();

            if (!$pData) throw new Exception("Payroll record not found.");
            if ($pData['status'] === 'paid') throw new Exception("This payroll run has already been paid and posted.");

            $total_net = (float)$pData['total_net'];
            if ($total_net <= 0) throw new Exception("Cannot post a payroll with Rs. 0.00 net payable.");

            // 1. Post double-entry journal entry
            // Debit: Expense Account (5020 Direct Labour / 6010 Salaries)
            // Credit: Payment Account (1010 Cash / 1020 Bank)
            $journal_res = post_journal_entry([
                'company_id'       => $company_id,
                'entry_date'       => $pay_date,
                'reference_type'   => 'Payroll',
                'reference_id'     => $payroll_id,
                'reference_number' => $pData['payroll_number'],
                'narration'        => "Payroll Disbursement: {$pData['title']} ({$pData['payroll_number']}) " . ($pay_ref ? "Ref: $pay_ref" : ""),
                'created_by'       => $user_id,
                'lines'            => [
                    [
                        'account_id' => $exp_acc_id,
                        'debit'      => $total_net,
                        'credit'     => 0.0,
                        'narration'  => "Wage & Salary Expense ({$pData['payroll_number']})"
                    ],
                    [
                        'account_id' => $pay_acc_id,
                        'debit'      => 0.0,
                        'credit'     => $total_net,
                        'narration'  => "Disbursement for {$pData['title']}"
                    ]
                ]
            ]);
            $journal_id = is_array($journal_res) ? ($journal_res['entry_id'] ?? null) : $journal_res;

            // 2. Note and record as Operational Expense
            $expense_number = generate_doc_number('expense', $company_id);
            $emp_count = (int)$db->query("SELECT COUNT(*) FROM payroll_items WHERE payroll_id = {$payroll_id}")->fetchColumn();
            $payee = "Staff Payroll (" . ($emp_count > 0 ? "{$emp_count} Staff Members" : "Staff Wages") . ")";
            $exp_desc = "Payroll Disbursement: {$pData['title']} [{$pData['payroll_number']}]" . ($pay_ref ? " - Ref: $pay_ref" : "");

            $insExp = $db->prepare("
                INSERT INTO expenses (
                    company_id, expense_number, expense_date, category,
                    expense_account_id, payment_account_id, amount, tax_amount,
                    payment_method, payee, reference_no, description, status,
                    created_by, created_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, 0.00,
                    ?, ?, ?, ?, 'paid',
                    ?, NOW(), NOW()
                )
            ");
            $insExp->execute([
                $company_id,
                $expense_number,
                $pay_date,
                $exp_category,
                $exp_acc_id,
                $pay_acc_id,
                $total_net,
                $pay_method,
                $payee,
                $pData['payroll_number'],
                $exp_desc,
                $user_id
            ]);
            $expense_id = (int)$db->lastInsertId();

            // 3. Update Payroll Record with GL Journal and Expense ID
            $upd = $db->prepare("
                UPDATE payrolls SET
                    status = 'paid',
                    payment_date = ?,
                    payment_account_id = ?,
                    expense_account_id = ?,
                    journal_entry_id = ?,
                    expense_id = ?,
                    paid_at = NOW(),
                    updated_at = NOW()
                WHERE id = ? AND company_id = ?
            ");
            $upd->execute([$pay_date, $pay_acc_id, $exp_acc_id, $journal_id, $expense_id, $payroll_id, $company_id]);

            // 4. Mark all items as paid
            $db->prepare("UPDATE payroll_items SET payment_status = 'paid' WHERE payroll_id = ?")->execute([$payroll_id]);

            audit_log('payroll_disbursed', "Disbursed payroll {$pData['payroll_number']} (Rs. " . number_format($total_net, 2) . ") with GL #$journal_id and Expense Voucher #$expense_number", 'payrolls', $payroll_id);
            log_audit('expenses', 'create', $expense_id, "Recorded salary expense voucher {$expense_number} of Rs. {$total_net} from Payroll {$pData['payroll_number']}");
            $message = "Payroll disbursed, Expense Voucher {$expense_number} noted, and double-entry General Ledger entry posted successfully!";
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Fetch Payroll Details
$stmt = $db->prepare("
    SELECT p.*, pc.cycle_name, pc.cycle_code, u.full_name as author_name,
           je.entry_number as journal_number,
           exp.expense_number as expense_voucher_number,
           acc_pay.account_name as payment_account_name, acc_pay.account_code as payment_account_code,
           acc_exp.account_name as expense_account_name, acc_exp.account_code as expense_account_code
    FROM payrolls p
    LEFT JOIN payroll_cycles pc ON p.payroll_cycle_id = pc.id
    LEFT JOIN users u ON p.created_by = u.id
    LEFT JOIN journal_entries je ON p.journal_entry_id = je.id
    LEFT JOIN expenses exp ON p.expense_id = exp.id
    LEFT JOIN accounts acc_pay ON p.payment_account_id = acc_pay.id
    LEFT JOIN accounts acc_exp ON p.expense_account_id = acc_exp.id
    WHERE p.id = ? AND p.company_id = ?
");
$stmt->execute([$payroll_id, $company_id]);
$payroll = $stmt->fetch();

if (!$payroll) {
    redirect(APP_URL . "/modules/payroll/index.php");
}

// Fetch Line Items
$itemsStmt = $db->prepare("
    SELECT pi.*, e.employee_code, e.full_name, e.payment_method, e.bank_name, e.bank_account_no,
           d.dept_name, des.designation_title
    FROM payroll_items pi
    JOIN employees e ON pi.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN designations des ON e.designation_id = des.id
    WHERE pi.payroll_id = ?
    ORDER BY e.department_id ASC, e.full_name ASC
");
$itemsStmt->execute([$payroll_id]);
$items = $itemsStmt->fetchAll();

// Cash & Bank accounts for payment
$paymentAccounts = $db->query("
    SELECT id, account_code, account_name, current_balance 
    FROM accounts 
    WHERE company_id = {$company_id} AND account_type = 'Asset' AND (account_code LIKE '101%' OR account_code LIKE '102%')
    ORDER BY account_code ASC
")->fetchAll();

// Expense accounts for wage debit
$expenseAccounts = $db->query("
    SELECT id, account_code, account_name 
    FROM accounts 
    WHERE company_id = {$company_id} AND account_type IN ('Expense', 'Cost of Goods Sold')
    ORDER BY account_code ASC
")->fetchAll();

// Expense categories for classification
$expenseCategories = $db->query("
    SELECT category_name FROM expense_categories WHERE company_id = {$company_id}
    UNION
    SELECT 'Salaries & Staff Wages'
    UNION
    SELECT 'Direct Factory Labour & Wages'
    ORDER BY category_name ASC
")->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:0.25rem;">
      <h1 class="page-title" style="margin:0;"><?= e($payroll['title']) ?></h1>
      <code><?= e($payroll['payroll_number']) ?></code>
      <span class="badge badge-<?= $payroll['status'] === 'paid' ? 'success' : ($payroll['status'] === 'approved' ? 'info' : 'secondary') ?>">
        <?= ucfirst($payroll['status']) ?>
      </span>
      <span class="badge badge-info" style="text-transform:uppercase;">
        <?= e($payroll['cycle_name']) ?>
      </span>
    </div>
    <p class="page-subtitle">
      Period: <strong><?= date('d M Y', strtotime($payroll['period_start'])) ?></strong> to <strong><?= date('d M Y', strtotime($payroll['period_end'])) ?></strong>
      &bull; Payment Date: <?= date('d M Y', strtotime($payroll['payment_date'])) ?>
    </p>
  </div>
  <div class="page-actions">
    <?php if ($payroll['status'] === 'draft' && has_permission('payroll', 'create')): ?>
      <form method="POST" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="approve">
        <button type="submit" class="btn btn-info">✅ Approve Payroll</button>
      </form>
    <?php endif; ?>

    <?php if ($payroll['status'] !== 'paid' && has_permission('payroll', 'pay')): ?>
      <button type="button" class="btn btn-primary" onclick="toggleDisburseSection(true)">
        💵 Disburse & Post to GL
      </button>
    <?php endif; ?>

    <a href="<?= APP_URL ?>/modules/payroll/slip.php?payroll_id=<?= $payroll['id'] ?>" target="_blank" class="btn btn-secondary">
      🖨️ Print All Slips
    </a>
    <a href="<?= APP_URL ?>/modules/payroll/index.php" class="btn btn-secondary">
      ⬅ Back to Runs
    </a>
  </div>
</div>

<?php if ($message): ?>
  <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<!-- Summary Cards -->
<div class="grid grid-5" style="gap: 1rem; margin-bottom: 1.5rem;">
  <div class="card stat-card">
    <div class="stat-label">Total Staff</div>
    <div class="stat-value"><?= count($items) ?></div>
    <div class="stat-sub"><?= e($payroll['cycle_name']) ?> cycle</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Basic Earnings</div>
    <div class="stat-value">Rs. <?= number_format($payroll['total_basic'], 2) ?></div>
    <div class="stat-sub">Standard days/hours</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Overtime Pay</div>
    <div class="stat-value">Rs. <?= number_format($payroll['total_overtime'], 2) ?></div>
    <div class="stat-sub">Extra shift hours</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Deductions</div>
    <div class="stat-value" style="color:var(--danger);">- Rs. <?= number_format($payroll['total_deductions'], 2) ?></div>
    <div class="stat-sub">Advances & taxes</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Total Net Disbursement</div>
    <div class="stat-value" style="color:var(--success); font-size:1.35rem;">Rs. <?= number_format($payroll['total_net'], 2) ?></div>
    <div class="stat-sub"><?= ucfirst($payroll['status']) ?></div>
  </div>
</div>

<!-- GL Posting & Expense Audit Alert if Paid -->
<?php if ($payroll['status'] === 'paid'): ?>
  <div class="card" style="margin-bottom:1.5rem; background:rgba(34, 197, 94, 0.05); border-left:4px solid var(--success);">
    <div class="card-body" style="padding:1rem 1.25rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
      <div>
        <div style="font-weight:700; color:var(--success); font-size:1rem;">✅ Disbursed, Noted as Operational Expense & GL Posted</div>
        <div style="font-size:0.875rem; color:var(--text-muted); margin-top:0.25rem;">
          Disbursed from <strong><?= e($payroll['payment_account_name']) ?> (<?= e($payroll['payment_account_code']) ?>)</strong> 
          debited to <strong><?= e($payroll['expense_account_name']) ?> (<?= e($payroll['expense_account_code']) ?>)</strong> on <?= date('d M Y', strtotime($payroll['payment_date'])) ?>.
        </div>
      </div>
      <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <?php if (!empty($payroll['expense_id'])): ?>
          <a href="<?= APP_URL ?>/modules/expenses/print.php?id=<?= $payroll['expense_id'] ?>" target="_blank" class="btn btn-sm btn-primary">
            🧾 Expense Voucher (<?= e($payroll['expense_voucher_number'] ?: 'EXP') ?>)
          </a>
        <?php endif; ?>
        <?php if (!empty($payroll['journal_entry_id'])): ?>
          <a href="<?= APP_URL ?>/modules/accounts/view_entry.php?id=<?= $payroll['journal_entry_id'] ?>" class="btn btn-sm btn-secondary">
            📜 GL Journal Entry (<?= e($payroll['journal_number']) ?>)
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Staff Calculation Breakdown Table -->
<div class="card">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h3 class="card-title">👥 Employee Wage Breakdown & Slip Vouchers</h3>
    <span style="font-size:0.875rem; color:var(--text-muted);"><?= count($items) ?> employee records</span>
  </div>
  <div class="table-responsive">
    <table class="table" style="vertical-align:middle;">
      <thead>
        <tr>
          <th>Staff Details</th>
          <th>Mode / Base Rate</th>
          <th>Days/Units</th>
          <th>OT Hrs & Pay</th>
          <th>Allowances</th>
          <th>Deductions</th>
          <th>Gross Pay</th>
          <th>Net Pay</th>
          <th>Payment Mode</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td>
              <a href="<?= APP_URL ?>/modules/staff/view.php?id=<?= $it['employee_id'] ?>" style="font-weight:600;">
                <?= e($it['full_name']) ?>
              </a>
              <div style="font-size:0.75rem; color:var(--text-muted);">
                <code><?= e($it['employee_code']) ?></code> &bull; <?= e($it['designation_title'] ?? $it['dept_name']) ?>
              </div>
            </td>
            <td>
              <div>Rs. <?= number_format($it['basic_rate'], 2) ?></div>
              <div style="font-size:0.75rem; color:var(--text-muted);"><?= ucfirst(str_replace('_', ' ', $it['rate_type'])) ?></div>
            </td>
            <td><strong><?= number_format($it['days_worked'], 1) ?></strong></td>
            <td>
              <?php if ($it['overtime_hours'] > 0 || $it['overtime_amount'] > 0): ?>
                <div><?= number_format($it['overtime_hours'], 1) ?> hrs</div>
                <div style="font-size:0.75rem; color:var(--text-muted);">Rs. <?= number_format($it['overtime_amount'], 2) ?></div>
              <?php else: ?>
                <span style="color:var(--text-muted);">—</span>
              <?php endif; ?>
            </td>
            <td><?= $it['allowances'] > 0 ? 'Rs. ' . number_format($it['allowances'], 2) : '—' ?></td>
            <td style="color:var(--danger);"><?= $it['deductions'] > 0 ? '- Rs. ' . number_format($it['deductions'], 2) : '—' ?></td>
            <td>Rs. <?= number_format($it['gross_pay'], 2) ?></td>
            <td>
              <strong style="color:var(--success); font-size:1.05rem;">Rs. <?= number_format($it['net_pay'], 2) ?></strong>
            </td>
            <td>
              <span class="badge badge-info" style="font-size:0.75rem;"><?= ucfirst($it['payment_method']) ?></span>
              <?php if ($it['bank_account_no']): ?>
                <div style="font-size:0.7rem; color:var(--text-muted);"><?= e($it['bank_name']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <a href="<?= APP_URL ?>/modules/payroll/slip.php?id=<?= $it['id'] ?>" target="_blank" class="btn btn-sm btn-secondary" title="Print Salary Slip">
                🖨️ Slip
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot style="font-weight:700; background:var(--bg-hover);">
        <tr>
          <td colspan="2">Grand Totals:</td>
          <td></td>
          <td>Rs. <?= number_format($payroll['total_overtime'], 2) ?></td>
          <td>Rs. <?= number_format($payroll['total_allowances'], 2) ?></td>
          <td style="color:var(--danger);">- Rs. <?= number_format($payroll['total_deductions'], 2) ?></td>
          <td>Rs. <?= number_format($payroll['total_gross'], 2) ?></td>
          <td style="color:var(--success); font-size:1.1rem;">Rs. <?= number_format($payroll['total_net'], 2) ?></td>
          <td colspan="2"></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<!-- Inline Expandable Form: Disburse, Note Expense & Post to GL -->
<div id="disburseFormSection" class="card" style="display:none; margin-top:1.5rem; margin-bottom:1.5rem; border:1px solid #10b981; box-shadow:0 4px 16px rgba(16,185,129,0.15);">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(16,185,129,0.05); border-bottom:1px solid rgba(16,185,129,0.2);">
    <h3 class="card-title" style="color:#047857; margin:0;">💵 Disburse Payroll, Note Expense & Post GL Entry</h3>
    <button type="button" class="btn btn-sm btn-secondary" onclick="toggleDisburseSection(false)">✕ Close</button>
  </div>
  <form method="POST" action="<?= APP_URL ?>/modules/payroll/view.php?id=<?= $payroll['id'] ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="disburse_and_post">
    <div class="card-body">
      <div class="alert alert-info" style="margin-bottom:1.25rem;">
        This operation will disburse <strong>Rs. <?= number_format($payroll['total_net'], 2) ?></strong>, automatically record an <strong>Operational Expense Voucher</strong>, and post a balanced double-entry General Ledger entry debiting the Expense account and crediting the Disbursing account.
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label" for="payment_date">Payment Date *</label>
          <input type="date" id="payment_date" name="payment_date" class="form-control" required value="<?= date('Y-m-d') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="payment_reference">Payment Reference / Cheque #</label>
          <input type="text" id="payment_reference" name="payment_reference" class="form-control" placeholder="e.g. Chq #092182 or Cash Voucher #882">
        </div>
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label" for="payment_account_id">Disbursing Account (Cash or Bank Credit) *</label>
          <select id="payment_account_id" name="payment_account_id" class="form-control" required>
            <?php foreach ($paymentAccounts as $pa): ?>
              <option value="<?= $pa['id'] ?>">
                <?= e($pa['account_code']) ?> - <?= e($pa['account_name']) ?> (Bal: Rs. <?= number_format($pa['current_balance'], 2) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="expense_account_id">GL Expense Account (Labour / Salary Debit) *</label>
          <select id="expense_account_id" name="expense_account_id" class="form-control" required>
            <?php foreach ($expenseAccounts as $ea): ?>
              <option value="<?= $ea['id'] ?>" <?= (strpos($ea['account_name'], 'Labour') !== false || strpos($ea['account_name'], 'Salaries') !== false) ? 'selected' : '' ?>>
                <?= e($ea['account_code']) ?> - <?= e($ea['account_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="grid grid-2" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label" for="payment_method">Payment Mode *</label>
          <select id="payment_method" name="payment_method" class="form-control" required>
            <option value="bank_transfer" selected>Bank Transfer / Online Portal</option>
            <option value="cash">Direct Cash Payment</option>
            <option value="cheque">Bank Cheque</option>
            <option value="other">Other Payment Mode</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="expense_category">Expense Classification / Category *</label>
          <select id="expense_category" name="expense_category" class="form-control" required>
            <?php foreach ($expenseCategories as $ec): ?>
              <option value="<?= e($ec) ?>" <?= ($ec === 'Salaries & Staff Wages' || $ec === 'Direct Factory Labour & Wages') ? 'selected' : '' ?>>
                <?= e($ec) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
    <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
      <button type="button" class="btn btn-secondary" onclick="toggleDisburseSection(false)">Cancel</button>
      <button type="submit" class="btn btn-primary" style="padding:0.6rem 1.5rem;">
        Confirm Disbursement & Note Expense
      </button>
    </div>
  </form>
</div>

<script>
function toggleDisburseSection(show) {
  const sec = document.getElementById('disburseFormSection');
  if (!sec) return;
  sec.style.display = show ? 'block' : 'none';
  if (show) {
    sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
