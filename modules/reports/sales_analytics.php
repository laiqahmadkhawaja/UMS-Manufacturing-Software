<?php
$page_title = 'Sales Analytics: Category & Product Performance';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('reports', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$from_date = trim($_GET['from_date'] ?? date('Y-01-01'));
$to_date   = trim($_GET['to_date'] ?? date('Y-m-d'));
$tab       = trim($_GET['tab'] ?? 'product'); // 'product' or 'category'

// Total Sales Revenue in Period
$totStmt = $db->prepare("
    SELECT COALESCE(SUM(so.grand_total), 0) as total_sales, COUNT(DISTINCT so.id) as order_count
    FROM sales_orders so
    WHERE so.company_id = ? AND so.order_date BETWEEN ? AND ? AND so.status != 'cancelled'
");
$totStmt->execute([$company_id, $from_date, $to_date]);
$totData = $totStmt->fetch();
$total_sales_revenue = (float)$totData['total_sales'];
$total_orders = (int)$totData['order_count'];

// 1. Category-Wise Sales
$catStmt = $db->prepare("
    SELECT 
        COALESCE(c.category_name, 'Uncategorized') as category_name,
        COUNT(DISTINCT so.id) as orders_count,
        COUNT(DISTINCT soi.item_id) as products_count,
        COALESCE(SUM(soi.ordered_qty), 0) as total_units_sold,
        COALESCE(SUM(soi.total_price), 0) as category_revenue
    FROM sales_order_items soi
    JOIN sales_orders so ON soi.sales_order_id = so.id
    JOIN items i ON soi.item_id = i.id
    LEFT JOIN item_categories c ON i.category_id = c.id
    WHERE so.company_id = ? AND so.order_date BETWEEN ? AND ? AND so.status != 'cancelled'
    GROUP BY c.id
    ORDER BY category_revenue DESC
");
$catStmt->execute([$company_id, $from_date, $to_date]);
$category_sales = $catStmt->fetchAll();

// 2. Product-Wise Sales
$prodStmt = $db->prepare("
    SELECT 
        i.id as item_id,
        i.item_code,
        i.item_name,
        i.standard_cost,
        u.unit_symbol,
        COALESCE(c.category_name, 'Uncategorized') as category_name,
        COUNT(DISTINCT so.id) as order_occurrences,
        COALESCE(SUM(soi.ordered_qty), 0) as total_units_sold,
        COALESCE(AVG(soi.unit_price), 0) as avg_selling_price,
        COALESCE(SUM(soi.total_price), 0) as product_revenue
    FROM sales_order_items soi
    JOIN sales_orders so ON soi.sales_order_id = so.id
    JOIN items i ON soi.item_id = i.id
    LEFT JOIN units u ON i.base_unit_id = u.id
    LEFT JOIN item_categories c ON i.category_id = c.id
    WHERE so.company_id = ? AND so.order_date BETWEEN ? AND ? AND so.status != 'cancelled'
    GROUP BY i.id
    ORDER BY product_revenue DESC
");
$prodStmt->execute([$company_id, $from_date, $to_date]);
$product_sales = $prodStmt->fetchAll();

$total_units_overall = array_sum(array_column($product_sales, 'total_units_sold'));
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Sales Analytics & Fulfillment Intelligence</h1>
    <p class="page-subtitle">Product-level velocity, category sales volume, and gross revenue contribution</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-secondary" onclick="window.print()">🖨️ Print Analytics</button>
    <a href="<?= APP_URL ?>/modules/sales/index.php" class="btn btn-secondary">Sales Orders</a>
    <a href="<?= APP_URL ?>/modules/reports/index.php" class="btn btn-secondary">Back to Reports</a>
  </div>
</div>

<!-- Date Filter Form -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/modules/reports/sales_analytics.php" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Period From</label>
        <input type="date" name="from_date" class="form-control" value="<?= e($from_date) ?>">
      </div>
      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label">Period To</label>
        <input type="date" name="to_date" class="form-control" value="<?= e($to_date) ?>">
      </div>
      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Filter Sales</button>
        <a href="<?= APP_URL ?>/modules/reports/sales_analytics.php?tab=<?= e($tab) ?>" class="btn btn-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Summary KPIs -->
<div class="kpi-grid" style="margin-bottom: 1.5rem;">
  <div class="kpi-card" style="border-top-color: #0284c7;">
    <div class="kpi-title">Gross Sales Revenue</div>
    <div class="kpi-value"><?= format_currency($total_sales_revenue) ?></div>
    <div class="kpi-subtext"><?= $total_orders ?> Orders Executed</div>
  </div>

  <div class="kpi-card success">
    <div class="kpi-title">Total Units Delivered</div>
    <div class="kpi-value"><?= format_qty($total_units_overall) ?></div>
    <div class="kpi-subtext">Across <?= count($product_sales) ?> Active Products</div>
  </div>

  <div class="kpi-card" style="border-top-color: #f59e0b;">
    <div class="kpi-title">Top Revenue Category</div>
    <div class="kpi-value" style="font-size: 1.15rem;"><?= !empty($category_sales) ? e($category_sales[0]['category_name']) : 'N/A' ?></div>
    <div class="kpi-subtext"><?= !empty($category_sales) ? format_currency($category_sales[0]['category_revenue']) : '' ?></div>
  </div>

  <div class="kpi-card" style="border-top-color: #8b5cf6;">
    <div class="kpi-title">Top Selling SKU</div>
    <div class="kpi-value" style="font-size: 1.15rem;"><?= !empty($product_sales) ? e($product_sales[0]['item_code']) : 'N/A' ?></div>
    <div class="kpi-subtext"><?= !empty($product_sales) ? format_qty($product_sales[0]['total_units_sold']) . ' units' : '' ?></div>
  </div>
</div>

<!-- Tab Navigation -->
<div style="display: flex; gap: 0.5rem; margin-bottom: 1rem; border-bottom: 2px solid #e2e8f0;">
  <a href="<?= APP_URL ?>/modules/reports/sales_analytics.php?tab=product&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>" 
     class="btn <?= ($tab === 'product') ? 'btn-primary' : 'btn-secondary' ?>" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">
    📦 Product-Wise Sales (SKU Performance)
  </a>
  <a href="<?= APP_URL ?>/modules/reports/sales_analytics.php?tab=category&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>" 
     class="btn <?= ($tab === 'category') ? 'btn-primary' : 'btn-secondary' ?>" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">
    📁 Category-Wise Sales (Product Families)
  </a>
</div>

<?php if ($tab === 'product'): ?>
  <!-- Product-Wise Sales Table -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">📦 Product-Level Velocity & Revenue Analysis</h2>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th style="width: 15%;">Product SKU</th>
              <th style="width: 30%;">Product Description</th>
              <th style="width: 15%;">Category</th>
              <th style="width: 12%; text-align: right;">Units Sold</th>
              <th style="width: 13%; text-align: right;">Avg Price (ASP)</th>
              <th style="width: 15%; text-align: right;">Total Revenue</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($product_sales)): ?>
              <tr><td colspan="6" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No product sales recorded in this period.</td></tr>
            <?php else: ?>
              <?php foreach ($product_sales as $p): 
                $pct = ($total_sales_revenue > 0) ? round(($p['product_revenue'] / $total_sales_revenue) * 100, 1) : 0;
              ?>
                <tr>
                  <td><strong><?= e($p['item_code']) ?></strong></td>
                  <td>
                    <div><strong><?= e($p['item_name']) ?></strong></div>
                    <small style="color: var(--text-muted);">In <?= $p['order_occurrences'] ?> commercial contract(s)</small>
                  </td>
                  <td><span class="badge badge-secondary"><?= e($p['category_name']) ?></span></td>
                  <td style="text-align: right; font-weight: 600;">
                    <?= format_qty($p['total_units_sold']) ?> <?= e($p['unit_symbol']) ?>
                  </td>
                  <td style="text-align: right;"><?= format_currency($p['avg_selling_price']) ?></td>
                  <td style="text-align: right; font-weight: 700; color: #0284c7;">
                    <?= format_currency($p['product_revenue']) ?>
                    <div style="font-size: 0.72rem; color: var(--text-muted);"><?= $pct ?>% of total</div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
          <tfoot>
            <tr style="font-weight: 700; background: #f8fafc;">
              <td colspan="3" style="text-align: right;">TOTAL PRODUCT REVENUE:</td>
              <td style="text-align: right;"><?= format_qty($total_units_overall) ?> Units</td>
              <td></td>
              <td style="text-align: right; color: #0284c7; font-size: 1.1rem;"><?= format_currency($total_sales_revenue) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>

<?php else: ?>
  <!-- Category-Wise Sales Table -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">📁 Category-Level Sales Volume & Contribution</h2>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th style="width: 30%;">Product Category</th>
              <th style="width: 15%; text-align: center;">Active SKUs</th>
              <th style="width: 15%; text-align: center;">Orders Count</th>
              <th style="width: 15%; text-align: right;">Total Units Sold</th>
              <th style="width: 25%; text-align: right;">Gross Category Revenue</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($category_sales)): ?>
              <tr><td colspan="5" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No category sales recorded in this period.</td></tr>
            <?php else: ?>
              <?php foreach ($category_sales as $c): 
                $pct = ($total_sales_revenue > 0) ? round(($c['category_revenue'] / $total_sales_revenue) * 100, 1) : 0;
              ?>
                <tr>
                  <td>
                    <strong><?= e($c['category_name']) ?></strong>
                    <div style="background:#e2e8f0; border-radius:4px; height:5px; margin-top:4px; overflow:hidden;">
                      <div style="background:#0284c7; height:100%; width: <?= $pct ?>%;"></div>
                    </div>
                  </td>
                  <td class="text-center"><?= $c['products_count'] ?></td>
                  <td class="text-center"><?= $c['orders_count'] ?></td>
                  <td style="text-align: right; font-weight: 600;"><?= format_qty($c['total_units_sold']) ?></td>
                  <td style="text-align: right; font-weight: 700; color: #0284c7;">
                    <?= format_currency($c['category_revenue']) ?>
                    <div style="font-size: 0.75rem; color: var(--text-muted);"><?= $pct ?>% share</div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
          <tfoot>
            <tr style="font-weight: 700; background: #f8fafc;">
              <td colspan="4" style="text-align: right;">TOTAL CONSOLIDATED SALES:</td>
              <td style="text-align: right; color: #0284c7; font-size: 1.1rem;"><?= format_currency($total_sales_revenue) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
