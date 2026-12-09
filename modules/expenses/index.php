<?php
$page_title = 'Expense Management';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('expenses', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// Handle deletion
if (isset($_GET['delete_id'])) {
    validate_csrf_request();
    require_permission('expenses', 'delete');
    $del_id = (int)$_GET['delete_id'];

    $stmt = $db->prepare("SELECT expense_number, amount, reference_no FROM expenses WHERE id = ? AND company_id = ?");
    $stmt->execute([$del_id, $company_id]);
    $exp = $stmt->fetch();

    if ($exp) {
        if (!empty($exp['reference_no']) && strpos($exp['reference_no'], 'PAY-') === 0) {
            set_flash('error', "Expense voucher '{$exp['expense_number']}' is linked to Payroll disbursement {$exp['reference_no']} and cannot be deleted directly from Expenses.");
        } else {
            $del = $db->prepare("DELETE FROM expenses WHERE id = ? AND company_id = ?");
            $del->execute([$del_id, $company_id]);
            log_audit('expenses', 'delete', $del_id, "Deleted expense voucher {$exp['expense_number']}");
            set_flash('success', "Expense voucher '{$exp['expense_number']}' deleted successfully.");
        }
    } else {
        set_flash('error', "Expense voucher not found.");
    }
    redirect(APP_URL . "/modules/expenses/index.php");
}

// Filters
$category_filter = trim($_GET['category'] ?? '');
$payment_filter  = trim($_GET['payment_method'] ?? '');
$from_date       = trim($_GET['from_date'] ?? date('Y-m-01'));
$to_date         = trim($_GET['to_date'] ?? date('Y-m-d'));
$search          = trim($_GET['search'] ?? '');

$query = "SELECT e.*, usr.full_name as created_by_name 
          FROM expenses e
          LEFT JOIN users usr ON e.created_by = usr.id
          WHERE e.company_id = ? AND e.expense_date BETWEEN ? AND ?";
$params = [$company_id, $from_date, $to_date];

if (!empty($category_filter)) {
    $query .= " AND e.category = ?";
    $params[] = $category_filter;
}
if (!empty($payment_filter)) {
    $query .= " AND e.payment_method = ?";
    $params[] = $payment_filter;
}
if (!empty($search)) {
    $query .= " AND (e.expense_number LIKE ? OR e.payee LIKE ? OR e.description LIKE ? OR e.reference_no LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query .= " ORDER BY e.expense_date DESC, e.id DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

// Expense KPIs for filtered period
$kpiStmt = $db->prepare("
    SELECT 
        COALESCE(SUM(amount), 0) as total_expenses,
        COUNT(*) as total_vouchers,
        COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN amount ELSE 0 END), 0) as cash_expenses,
        COALESCE(SUM(CASE WHEN payment_method IN ('bank_transfer', 'cheque', 'online') THEN amount ELSE 0 END), 0) as bank_expenses
    FROM expenses 
    WHERE company_id = ? AND expense_date BETWEEN ? AND ?
");
$kpiStmt->execute([$company_id, $from_date, $to_date]);
$kpis = $kpiStmt->fetch();

// Distinct categories for dropdown
$categories = $db->query("SELECT DISTINCT category FROM expenses WHERE company_id = {$company_id} ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Expense Management & Factory Overheads</h1>
    <p class="page-subtitle">Track operational, manufacturing, administrative, and utility disbursements</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/reports/expense_analytics.php" class="btn btn-secondary">
      <span>📊 Expense Analytics</span>
    </a>
    <?php if (has_permission('expenses', 'create')): ?>
    <a href="<?= APP_URL ?>/modules/expenses/create.php" class="btn btn-primary">
      <span>➕ Record New Expense</span>
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- KPI Summary Cards -->
<div class="kpi-grid" style="margin-bottom: 1.5rem;">
  <div class="kpi-card danger">
    <div class="kpi-title">Total Period Expenses</div>
    <div class="kpi-value"><?= format_currency($kpis['total_expenses']) ?></div>
    <div class="kpi-subtext"><?= (int)$kpis['total_vouchers'] ?> Payment Vouchers</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Paid Via Cash</div>
    <div class="kpi-value"><?= format_currency($kpis['cash_expenses']) ?></div>
    <div class="kpi-subtext">Direct Petty Cash Payments</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Paid Via Bank / Cheque</div>
    <div class="kpi-value"><?= format_currency($kpis['bank_expenses']) ?></div>
    <div class="kpi-subtext">Bank Transfers & Online Portal</div>
  </div>

  <div class="kpi-card" style="border-top-color: #6366f1;">
    <div class="kpi-title">Active Categories</div>
    <div class="kpi-value"><?= count($categories) ?> Types</div>
    <div class="kpi-subtext"><a href="<?= APP_URL ?>/modules/reports/expense_analytics.php" style="color:inherit; text-decoration:underline;">View Distribution Chart &rarr;</a></div>
  </div>
</div>

<!-- Filter Box -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/modules/expenses/index.php" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">From Date</label>
        <input type="date" name="from_date" class="form-control" value="<?= e($from_date) ?>">
      </div>
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">To Date</label>
        <input type="date" name="to_date" class="form-control" value="<?= e($to_date) ?>">
      </div>
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Category</label>
        <select name="category" class="form-select">
          <option value="">All Categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= e($cat) ?>" <?= ($category_filter === $cat) ? 'selected' : '' ?>><?= e($cat) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Payment Method</label>
        <select name="payment_method" class="form-select">
          <option value="">All Payment Modes</option>
          <option value="cash" <?= ($payment_filter === 'cash') ? 'selected' : '' ?>>Cash</option>
          <option value="bank_transfer" <?= ($payment_filter === 'bank_transfer') ? 'selected' : '' ?>>Bank Transfer</option>
          <option value="cheque" <?= ($payment_filter === 'cheque') ? 'selected' : '' ?>>Cheque</option>
          <option value="online" <?= ($payment_filter === 'online') ? 'selected' : '' ?>>Online Payment</option>
        </select>
      </div>
      <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 180px;">
        <label class="form-label">Search Payee / Description / Bill #</label>
        <input type="text" name="search" class="form-control" placeholder="Search keywords..." value="<?= e($search) ?>">
      </div>
      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <a href="<?= APP_URL ?>/modules/expenses/index.php" class="btn btn-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Expenses Table -->
<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Voucher #</th>
            <th>Date</th>
            <th>Category</th>
            <th>Payee / Vendor</th>
            <th>Description & Bill Ref</th>
            <th>Payment Mode</th>
            <th style="text-align: right;">Amount</th>
            <th style="text-align: right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($expenses)): ?>
            <tr>
              <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No expenses found matching the filter criteria.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($expenses as $exp): ?>
              <tr>
                <td><strong><?= e($exp['expense_number']) ?></strong></td>
                <td><?= format_date($exp['expense_date']) ?></td>
                <td>
                  <span class="badge badge-info"><?= e($exp['category']) ?></span>
                </td>
                <td><strong><?= e($exp['payee'] ?: 'General / Cash Expense') ?></strong></td>
                <td>
                  <div><?= e($exp['description']) ?></div>
                  <?php if (!empty($exp['reference_no'])): ?>
                    <?php if (strpos($exp['reference_no'], 'PAY-') === 0): ?>
                      <div style="margin-top:0.3rem;">
                        <a href="<?= APP_URL ?>/modules/payroll/view.php?payroll_num=<?= urlencode($exp['reference_no']) ?>" class="badge badge-primary" style="font-size:0.75rem; text-decoration:none;" title="View Linked Payroll Disbursement">
                          📋 Payroll: <?= e($exp['reference_no']) ?>
                        </a>
                      </div>
                    <?php else: ?>
                      <small style="color: var(--text-muted);">Bill/Inv: <?= e($exp['reference_no']) ?></small>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td>
                  <span style="font-size: 0.8rem; text-transform: capitalize;">
                    <?= str_replace('_', ' ', e($exp['payment_method'])) ?>
                  </span>
                </td>
                <td style="text-align: right; font-weight: 700; color: var(--danger);">
                  <?= format_currency($exp['amount']) ?>
                </td>
                <td style="text-align: right;">
                  <div style="display: inline-flex; gap: 0.35rem; justify-content: flex-end;">
                    <a href="<?= APP_URL ?>/modules/expenses/print.php?id=<?= $exp['id'] ?>" target="_blank" class="btn btn-sm btn-secondary" title="Print Expense Payment Voucher on New Page">
                      🖨️
                    </a>
                    <?php if (has_permission('expenses', 'edit')): ?>
                      <a href="<?= APP_URL ?>/modules/expenses/edit.php?id=<?= $exp['id'] ?>" class="btn btn-sm btn-secondary">
                        Edit
                      </a>
                    <?php endif; ?>
                    <?php if (has_permission('expenses', 'delete')): ?>
                      <a href="<?= APP_URL ?>/modules/expenses/index.php?delete_id=<?= $exp['id'] ?>&csrf_token=<?= e(csrf_token()) ?>" 
                         class="btn btn-sm btn-danger" 
                         onclick="return confirm('Are you sure you want to delete expense <?= e(addslashes($exp['expense_number'])) ?>?');">
                        Delete
                      </a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
        <tfoot>
          <tr style="font-weight: 700; background: #f8fafc;">
            <td colspan="6" style="text-align: right;">TOTAL DISBURSED:</td>
            <td style="text-align: right; color: var(--danger); font-size: 1.1rem;"><?= format_currency($kpis['total_expenses']) ?></td>
            <td></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
