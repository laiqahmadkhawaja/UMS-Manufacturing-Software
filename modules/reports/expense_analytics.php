<?php
$page_title = 'Expense Analytics & Overhead Breakdown';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('reports', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$from_date = trim($_GET['from_date'] ?? date('Y-01-01'));
$to_date   = trim($_GET['to_date'] ?? date('Y-m-d'));

// 1. Total expenses in period
$totStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE company_id = ? AND expense_date BETWEEN ? AND ? AND status = 'paid'");
$totStmt->execute([$company_id, $from_date, $to_date]);
$total_expense = (float)$totStmt->fetchColumn();

// 2. Breakdown by Category
$catStmt = $db->prepare("
    SELECT category, COUNT(*) as voucher_count, COALESCE(SUM(amount), 0) as cat_total,
           MIN(amount) as min_amt, MAX(amount) as max_amt, AVG(amount) as avg_amt
    FROM expenses
    WHERE company_id = ? AND expense_date BETWEEN ? AND ? AND status = 'paid'
    GROUP BY category
    ORDER BY cat_total DESC
");
$catStmt->execute([$company_id, $from_date, $to_date]);
$by_category = $catStmt->fetchAll();

// 3. Breakdown by Payment Method
$payStmt = $db->prepare("
    SELECT payment_method, COUNT(*) as count, COALESCE(SUM(amount), 0) as method_total
    FROM expenses
    WHERE company_id = ? AND expense_date BETWEEN ? AND ? AND status = 'paid'
    GROUP BY payment_method
    ORDER BY method_total DESC
");
$payStmt->execute([$company_id, $from_date, $to_date]);
$by_method = $payStmt->fetchAll();

// 4. Top Payees
$payeeStmt = $db->prepare("
    SELECT payee, COUNT(*) as voucher_count, COALESCE(SUM(amount), 0) as payee_total
    FROM expenses
    WHERE company_id = ? AND expense_date BETWEEN ? AND ? AND status = 'paid' AND payee IS NOT NULL AND payee != ''
    GROUP BY payee
    ORDER BY payee_total DESC
    LIMIT 5
");
$payeeStmt->execute([$company_id, $from_date, $to_date]);
$top_payees = $payeeStmt->fetchAll();

// 5. Monthly Trend (last 6 months)
$trendStmt = $db->prepare("
    SELECT DATE_FORMAT(expense_date, '%Y-%m') as month_key,
           COUNT(*) as voucher_count,
           COALESCE(SUM(amount), 0) as month_total
    FROM expenses
    WHERE company_id = ? AND status = 'paid'
    GROUP BY month_key
    ORDER BY month_key DESC
    LIMIT 6
");
$trendStmt->execute([$company_id]);
$monthly_trend = array_reverse($trendStmt->fetchAll());
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Expense Analytics & Overhead Breakdown</h1>
    <p class="page-subtitle">Visual distribution, category ranking, and payment channel insights</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-secondary" onclick="window.print()">🖨️ Print Report</button>
    <a href="<?= APP_URL ?>/modules/expenses/index.php" class="btn btn-secondary">Expense Vouchers</a>
    <a href="<?= APP_URL ?>/modules/reports/index.php" class="btn btn-secondary">Back to Reports</a>
  </div>
</div>

<!-- Date Filter Form -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/modules/reports/expense_analytics.php" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Period From</label>
        <input type="date" name="from_date" class="form-control" value="<?= e($from_date) ?>">
      </div>
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Period To</label>
        <input type="date" name="to_date" class="form-control" value="<?= e($to_date) ?>">
      </div>
      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Filter Analytics</button>
        <a href="<?= APP_URL ?>/modules/reports/expense_analytics.php" class="btn btn-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Summary Cards -->
<div class="kpi-grid" style="margin-bottom: 1.5rem;">
  <div class="kpi-card danger">
    <div class="kpi-title">Total Operational Expenses</div>
    <div class="kpi-value"><?= format_currency($total_expense) ?></div>
    <div class="kpi-subtext"><?= count($by_category) ?> Cost Categories</div>
  </div>

  <div class="kpi-card" style="border-top-color: #3b82f6;">
    <div class="kpi-title">Primary Expense Driver</div>
    <div class="kpi-value" style="font-size: 1.15rem;"><?= !empty($by_category) ? e($by_category[0]['category']) : 'N/A' ?></div>
    <div class="kpi-subtext"><?= !empty($by_category) ? format_currency($by_category[0]['cat_total']) : '' ?></div>
  </div>

  <div class="kpi-card" style="border-top-color: #10b981;">
    <div class="kpi-title">Top Payee / Contractor</div>
    <div class="kpi-value" style="font-size: 1.15rem;"><?= !empty($top_payees) ? e($top_payees[0]['payee']) : 'General Cash' ?></div>
    <div class="kpi-subtext"><?= !empty($top_payees) ? format_currency($top_payees[0]['payee_total']) : '' ?></div>
  </div>

  <div class="kpi-card" style="border-top-color: #8b5cf6;">
    <div class="kpi-title">Average Voucher Size</div>
    <div class="kpi-value">
      <?php 
        $tot_count = array_sum(array_column($by_category, 'voucher_count'));
        echo format_currency($tot_count > 0 ? ($total_expense / $tot_count) : 0);
      ?>
    </div>
    <div class="kpi-subtext">Across <?= $tot_count ?> Disbursed Vouchers</div>
  </div>
</div>

<div class="form-row form-row-2">
  <!-- Category Breakdown Table with Progress Bars -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">📊 Category-wise Expense Distribution</h2>
    </div>
    <div class="card-body" style="padding: 0;">
      <table class="table">
        <thead>
          <tr>
            <th>Expense Category</th>
            <th class="text-center">Count</th>
            <th style="width: 25%;">Share %</th>
            <th style="text-align: right;">Total Disbursed</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($by_category)): ?>
            <tr><td colspan="4" class="text-center" style="padding: 2rem; color: var(--text-muted);">No expense records in this period.</td></tr>
          <?php else: ?>
            <?php foreach ($by_category as $cat): 
              $pct = ($total_expense > 0) ? round(($cat['cat_total'] / $total_expense) * 100, 1) : 0;
            ?>
              <tr>
                <td><strong><?= e($cat['category']) ?></strong></td>
                <td class="text-center"><?= $cat['voucher_count'] ?></td>
                <td>
                  <div style="display:flex; justify-content:space-between; font-size:0.75rem; margin-bottom:2px;">
                    <span><?= $pct ?>%</span>
                  </div>
                  <div style="background:#e2e8f0; border-radius:4px; height:6px; overflow:hidden;">
                    <div style="background:#dc2626; height:100%; width: <?= $pct ?>%;"></div>
                  </div>
                </td>
                <td style="text-align: right; font-weight: 700; color: var(--danger);">
                  <?= format_currency($cat['cat_total']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Payment Channels & Top Payees -->
  <div>
    <!-- Payment Mode Card -->
    <div class="card" style="margin-bottom: 1.5rem;">
      <div class="card-header">
        <h2 class="card-title">💳 Disbursements by Payment Method</h2>
      </div>
      <div class="card-body" style="padding: 0;">
        <table class="table">
          <thead>
            <tr>
              <th>Payment Channel</th>
              <th class="text-center">Vouchers</th>
              <th style="text-align: right;">Total Amount</th>
              <th class="text-center">Share</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($by_method as $m): 
              $pct = ($total_expense > 0) ? round(($m['method_total'] / $total_expense) * 100, 1) : 0;
            ?>
              <tr>
                <td><strong style="text-transform: capitalize;"><?= str_replace('_', ' ', e($m['payment_method'])) ?></strong></td>
                <td class="text-center"><?= $m['count'] ?></td>
                <td style="text-align: right; font-weight: 600;"><?= format_currency($m['method_total']) ?></td>
                <td class="text-center"><span class="badge badge-info"><?= $pct ?>%</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Top Payees Card -->
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">🏢 Top Recipients / Contractors</h2>
      </div>
      <div class="card-body" style="padding: 0;">
        <table class="table">
          <thead>
            <tr>
              <th>Vendor / Payee</th>
              <th class="text-center">Payments</th>
              <th style="text-align: right;">Total Paid</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($top_payees)): ?>
              <tr><td colspan="3" class="text-center" style="padding: 1rem; color: var(--text-muted);">No vendor payees recorded.</td></tr>
            <?php else: ?>
              <?php foreach ($top_payees as $p): ?>
                <tr>
                  <td><strong><?= e($p['payee']) ?></strong></td>
                  <td class="text-center"><?= $p['voucher_count'] ?></td>
                  <td style="text-align: right; font-weight: 700; color: var(--text-main);"><?= format_currency($p['payee_total']) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
