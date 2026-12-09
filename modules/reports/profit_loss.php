<?php
$page_title = 'Profit & Loss Statement (P&L)';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('reports', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$from_date = trim($_GET['from_date'] ?? date('Y-01-01'));
$to_date   = trim($_GET['to_date'] ?? date('Y-m-d'));

// 1. Operating Sales Revenue
$salesStmt = $db->prepare("
    SELECT COALESCE(SUM(grand_total), 0) as total_sales, COUNT(*) as orders_count
    FROM sales_orders 
    WHERE company_id = ? AND order_date BETWEEN ? AND ? AND status != 'cancelled'
");
$salesStmt->execute([$company_id, $from_date, $to_date]);
$sales = $salesStmt->fetch();
$total_revenue = (float)$sales['total_sales'];

// 2. Cost of Goods Sold (COGS) / Manufacturing Material Costs
// Calculate total cost of materials issued to production or procurement consumed
$cogsStmt = $db->prepare("
    SELECT COALESCE(SUM(pe.total_production_cost), 0) as total_prod_cost
    FROM production_entries pe
    JOIN manufacturing_orders mo ON pe.manufacturing_order_id = mo.id
    WHERE mo.company_id = ? AND DATE(pe.created_at) BETWEEN ? AND ?
");
$cogsStmt->execute([$company_id, $from_date, $to_date]);
$prodCost = (float)$cogsStmt->fetchColumn();

// If no direct production entries yet, estimate standard cost from items sold or procurement
if ($prodCost <= 0) {
    $cogsEstStmt = $db->prepare("
        SELECT COALESCE(SUM(soi.ordered_qty * i.standard_cost), 0) as est_cogs
        FROM sales_order_items soi
        JOIN sales_orders so ON soi.sales_order_id = so.id
        JOIN items i ON soi.item_id = i.id
        WHERE so.company_id = ? AND so.order_date BETWEEN ? AND ? AND so.status != 'cancelled'
    ");
    $cogsEstStmt->execute([$company_id, $from_date, $to_date]);
    $prodCost = (float)$cogsEstStmt->fetchColumn();
}
$cogs = $prodCost;
$gross_profit = $total_revenue - $cogs;
$gross_margin_pct = ($total_revenue > 0) ? round(($gross_profit / $total_revenue) * 100, 1) : 0;

// 3. Operating & Factory Expenses (grouped by category)
$expStmt = $db->prepare("
    SELECT category, COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as voucher_count
    FROM expenses
    WHERE company_id = ? AND expense_date BETWEEN ? AND ? AND status = 'paid'
    GROUP BY category
    ORDER BY total_amount DESC
");
$expStmt->execute([$company_id, $from_date, $to_date]);
$expenses_by_cat = $expStmt->fetchAll();
$total_operating_expenses = array_sum(array_column($expenses_by_cat, 'total_amount'));

// 4. Net Profit / Operating Surplus
$net_profit = $gross_profit - $total_operating_expenses;
$net_margin_pct = ($total_revenue > 0) ? round(($net_profit / $total_revenue) * 100, 1) : 0;
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Statement of Profit & Loss (P&L / Income Statement)</h1>
    <p class="page-subtitle">Commercial revenue, cost of goods manufactured/sold, and net operational earnings</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-secondary" onclick="window.print()">🖨️ Print Statement</button>
    <a href="<?= APP_URL ?>/modules/reports/index.php" class="btn btn-secondary">Back to Reports</a>
  </div>
</div>

<!-- Date Filter Form -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/modules/reports/profit_loss.php" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Period From</label>
        <input type="date" name="from_date" class="form-control" value="<?= e($from_date) ?>">
      </div>
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Period To</label>
        <input type="date" name="to_date" class="form-control" value="<?= e($to_date) ?>">
      </div>
      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Generate P&L</button>
        <a href="<?= APP_URL ?>/modules/reports/profit_loss.php" class="btn btn-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Executive Summary Cards -->
<div class="kpi-grid" style="margin-bottom: 1.5rem;">
  <div class="kpi-card" style="border-top-color: #0284c7;">
    <div class="kpi-title">Gross Revenue</div>
    <div class="kpi-value"><?= format_currency($total_revenue) ?></div>
    <div class="kpi-subtext"><?= (int)$sales['orders_count'] ?> Orders Booked</div>
  </div>

  <div class="kpi-card" style="border-top-color: #d97706;">
    <div class="kpi-title">Cost of Goods (COGS)</div>
    <div class="kpi-value"><?= format_currency($cogs) ?></div>
    <div class="kpi-subtext">Direct Material & Factory Costs</div>
  </div>

  <div class="kpi-card danger">
    <div class="kpi-title">Operating Expenses</div>
    <div class="kpi-value"><?= format_currency($total_operating_expenses) ?></div>
    <div class="kpi-subtext"><?= count($expenses_by_cat) ?> Overhead Categories</div>
  </div>

  <div class="kpi-card <?= ($net_profit >= 0) ? 'success' : 'danger' ?>">
    <div class="kpi-title">Net Operating Profit</div>
    <div class="kpi-value"><?= format_currency($net_profit) ?></div>
    <div class="kpi-subtext"><?= $net_margin_pct ?>% Net Margin</div>
  </div>
</div>

<!-- Detailed P&L Statement Sheet -->
<div class="card" style="max-width: 900px; margin: 0 auto;">
  <div class="card-header" style="background: #f8fafc; border-bottom: 2px solid #0f172a;">
    <h2 class="card-title">Statement for Period: <?= format_date($from_date) ?> &mdash; <?= format_date($to_date) ?></h2>
  </div>
  <div class="card-body" style="padding: 0;">
    <table class="table">
      <thead>
        <tr>
          <th style="width: 70%;">Particulars / Account Description</th>
          <th style="width: 30%; text-align: right;">Amount (PKR)</th>
        </tr>
      </thead>
      <tbody>
        <!-- 1. Revenue -->
        <tr style="background: #f1f5f9; font-weight: 700;">
          <td colspan="2">1. OPERATING REVENUE & SALES</td>
        </tr>
        <tr>
          <td style="padding-left: 28px;">Manufacturing Sales & Commercial Invoices</td>
          <td style="text-align: right;"><?= format_currency($total_revenue) ?></td>
        </tr>
        <tr style="font-weight: 700; background: #fafafa;">
          <td style="padding-left: 28px;">Total Operating Revenue</td>
          <td style="text-align: right; color: #0284c7;"><?= format_currency($total_revenue) ?></td>
        </tr>

        <!-- 2. COGS -->
        <tr style="background: #f1f5f9; font-weight: 700;">
          <td colspan="2">2. COST OF GOODS SOLD (COGS) & DIRECT MANUFACTURING</td>
        </tr>
        <tr>
          <td style="padding-left: 28px;">Raw Materials Consumed & Direct Production Overhead</td>
          <td style="text-align: right;">(<?= format_currency($cogs) ?>)</td>
        </tr>
        <tr style="font-weight: 800; background: #ecfdf5; font-size: 1rem;">
          <td>GROSS PROFIT (Margin: <?= $gross_margin_pct ?>%)</td>
          <td style="text-align: right; color: #059669;"><?= format_currency($gross_profit) ?></td>
        </tr>

        <!-- 3. Operating Expenses -->
        <tr style="background: #f1f5f9; font-weight: 700;">
          <td colspan="2">3. OPERATIONAL & FACTORY OVERHEAD EXPENSES</td>
        </tr>
        <?php if (empty($expenses_by_cat)): ?>
          <tr>
            <td colspan="2" style="text-align: center; color: var(--text-muted); padding: 1rem;">No operating expenses recorded in this period.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($expenses_by_cat as $exp): ?>
            <tr>
              <td style="padding-left: 28px;">
                <?= e($exp['category']) ?> 
                <small style="color: var(--text-muted);">(<?= $exp['voucher_count'] ?> voucher<?= $exp['voucher_count'] > 1 ? 's' : '' ?>)</small>
              </td>
              <td style="text-align: right; color: var(--danger);">(<?= format_currency($exp['total_amount']) ?>)</td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        <tr style="font-weight: 700; background: #fafafa;">
          <td style="padding-left: 28px;">Total Operating Expenses</td>
          <td style="text-align: right; color: var(--danger);">(<?= format_currency($total_operating_expenses) ?>)</td>
        </tr>

        <!-- 4. Net Profit -->
        <tr style="font-weight: 800; background: #fef3c7; font-size: 1.15rem; border-top: 2px solid #0f172a; border-bottom: 2px solid #0f172a;">
          <td>NET PROFIT / (LOSS) FOR THE PERIOD</td>
          <td style="text-align: right; color: <?= ($net_profit >= 0) ? '#059669' : '#dc2626' ?>;">
            <?= format_currency($net_profit) ?>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
