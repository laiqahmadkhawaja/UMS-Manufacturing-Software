<?php
$page_title = 'Reports & Analytics';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('reports', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// 1. Stock Valuation by Category
$catValStmt = $db->prepare("
    SELECT c.category_name, COUNT(DISTINCT i.id) as item_count,
           COALESCE(SUM(sb.physical_qty), 0) as total_qty,
           COALESCE(SUM(sb.total_value), 0) as total_value
    FROM item_categories c
    JOIN items i ON c.id = i.category_id AND i.company_id = c.company_id
    LEFT JOIN stock_balances sb ON i.id = sb.item_id AND sb.company_id = i.company_id
    WHERE c.company_id = ?
    GROUP BY c.id
    ORDER BY total_value DESC
");
$catValStmt->execute([$company_id]);
$categories = $catValStmt->fetchAll();

// 2. Production Performance Summary
$moPerfStmt = $db->prepare("
    SELECT mo.status, COUNT(*) as count,
           SUM(mo.planned_qty) as total_planned,
           SUM(mo.produced_qty) as total_produced,
           SUM(mo.rejected_qty) as total_rejected,
           SUM(mo.scrap_qty) as total_scrap
    FROM manufacturing_orders mo
    WHERE mo.company_id = ?
    GROUP BY mo.status
");
$moPerfStmt->execute([$company_id]);
$moStats = $moPerfStmt->fetchAll();

// 3. Trial Balance Summary
$tbStmt = $db->prepare("
    SELECT account_type, COUNT(*) as acc_count, SUM(current_balance) as net_balance
    FROM accounts
    WHERE company_id = ?
    GROUP BY account_type
");
$tbStmt->execute([$company_id]);
$tbStats = $tbStmt->fetchAll();

// 4. Commercial & Financial KPIs
$partyArStmt = $db->prepare("
    SELECT COALESCE(SUM(current_balance), 0) as total_ar, COUNT(*) as cust_count
    FROM parties 
    WHERE company_id = ? AND party_type IN ('customer', 'both') AND current_balance > 0
");
$partyArStmt->execute([$company_id]);
$arParty = $partyArStmt->fetch();
$ar_balance = (float)$arParty['total_ar'];

$partyApStmt = $db->prepare("
    SELECT COALESCE(SUM(ABS(current_balance)), 0) as total_ap, COUNT(*) as supp_count
    FROM parties 
    WHERE company_id = ? AND party_type IN ('supplier', 'both') AND current_balance < 0
");
$partyApStmt->execute([$company_id]);
$apParty = $partyApStmt->fetch();
$ap_balance = (float)$apParty['total_ap'];

$salesStmt = $db->prepare("
    SELECT COALESCE(SUM(grand_total), 0) as total_sales, COUNT(*) as sales_count
    FROM sales_orders 
    WHERE company_id = ? AND status != 'cancelled'
");
$salesStmt->execute([$company_id]);
$salesData = $salesStmt->fetch();

$poStmt = $db->prepare("
    SELECT COALESCE(SUM(grand_total), 0) as total_purchases, COUNT(*) as po_count
    FROM purchase_orders 
    WHERE company_id = ? AND status != 'cancelled'
");
$poStmt->execute([$company_id]);
$poData = $poStmt->fetch();

$total_inventory_val = array_sum(array_column($categories, 'total_value'));
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Executive Reports & Production Intelligence</h1>
    <p class="page-subtitle">Consolidated operational analytics for inventory, manufacturing variance, and financial status</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/reports/print_report.php" target="_blank" class="btn btn-primary">
      <span>🖨️ Print Full Report</span>
    </a>
  </div>
</div>

<!-- Major Executive KPIs Grid -->
<div class="kpi-grid" style="margin-bottom: 1.5rem;">
  <div class="kpi-card success">
    <div class="kpi-title">Accounts Receivable (AR)</div>
    <div class="kpi-value"><?= format_currency($ar_balance) ?></div>
    <div class="kpi-subtext"><?= (int)$arParty['cust_count'] ?> Active Customers Due</div>
  </div>

  <div class="kpi-card <?= ($ap_balance > 0) ? 'warning' : '' ?>">
    <div class="kpi-title">Accounts Payable (AP)</div>
    <div class="kpi-value"><?= format_currency($ap_balance) ?></div>
    <div class="kpi-subtext"><?= (int)$apParty['supp_count'] ?> Active Suppliers Due</div>
  </div>

  <div class="kpi-card" style="border-top-color: #059669;">
    <div class="kpi-title">Total Inventory Valuation</div>
    <div class="kpi-value"><?= format_currency($total_inventory_val) ?></div>
    <div class="kpi-subtext"><?= count($categories) ?> Warehoused Categories</div>
  </div>

  <div class="kpi-card" style="border-top-color: #0284c7;">
    <div class="kpi-title">Sales / Procurement Booked</div>
    <div class="kpi-value"><?= format_currency($salesData['total_sales']) ?></div>
    <div class="kpi-subtext"><?= format_currency($poData['total_purchases']) ?> Procurement Booked</div>
  </div>
</div>

<!-- Financial & Analytical Statements Navigation Hub -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-header">
    <h2 class="card-title">📑 Comprehensive Financial Statements & Business Intelligence</h2>
  </div>
  <div class="card-body">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
      <a href="<?= APP_URL ?>/modules/reports/balance_sheet.php" style="text-decoration:none; color:inherit; display:block; padding:1.25rem; border:1px solid var(--border-color); border-radius:8px; background:var(--bg-card); transition:all 0.2s;" onmouseover="this.style.borderColor='var(--accent)'" onmouseout="this.style.borderColor='var(--border-color)'">
        <div style="font-size:1.5rem; margin-bottom:0.5rem;">⚖️</div>
        <strong style="font-size:1rem; color:var(--text-main);">Balance Sheet</strong>
        <p style="font-size:0.8rem; color:var(--text-muted); margin-top:4px; line-height:1.4;">Assets, liabilities, equity, and accounting equation verification.</p>
      </a>

      <a href="<?= APP_URL ?>/modules/reports/profit_loss.php" style="text-decoration:none; color:inherit; display:block; padding:1.25rem; border:1px solid var(--border-color); border-radius:8px; background:var(--bg-card); transition:all 0.2s;" onmouseover="this.style.borderColor='var(--accent)'" onmouseout="this.style.borderColor='var(--border-color)'">
        <div style="font-size:1.5rem; margin-bottom:0.5rem;">📈</div>
        <strong style="font-size:1rem; color:var(--text-main);">Profit & Loss (P&L)</strong>
        <p style="font-size:0.8rem; color:var(--text-muted); margin-top:4px; line-height:1.4;">Gross revenues, COGS, operating overheads, and net margin.</p>
      </a>

      <a href="<?= APP_URL ?>/modules/reports/trial_balance.php" style="text-decoration:none; color:inherit; display:block; padding:1.25rem; border:1px solid var(--border-color); border-radius:8px; background:var(--bg-card); transition:all 0.2s;" onmouseover="this.style.borderColor='var(--accent)'" onmouseout="this.style.borderColor='var(--border-color)'">
        <div style="font-size:1.5rem; margin-bottom:0.5rem;">🏛️</div>
        <strong style="font-size:1rem; color:var(--text-main);">Trial Balance</strong>
        <p style="font-size:0.8rem; color:var(--text-muted); margin-top:4px; line-height:1.4;">Reconciled worksheet of all debit and credit GL accounts.</p>
      </a>

      <a href="<?= APP_URL ?>/modules/reports/expense_analytics.php" style="text-decoration:none; color:inherit; display:block; padding:1.25rem; border:1px solid var(--border-color); border-radius:8px; background:var(--bg-card); transition:all 0.2s;" onmouseover="this.style.borderColor='var(--accent)'" onmouseout="this.style.borderColor='var(--border-color)'">
        <div style="font-size:1.5rem; margin-bottom:0.5rem;">🧾</div>
        <strong style="font-size:1rem; color:var(--text-main);">Expense Analytics</strong>
        <p style="font-size:0.8rem; color:var(--text-muted); margin-top:4px; line-height:1.4;">Factory overhead distributions, category shares, and top payees.</p>
      </a>

      <a href="<?= APP_URL ?>/modules/reports/sales_analytics.php" style="text-decoration:none; color:inherit; display:block; padding:1.25rem; border:1px solid var(--border-color); border-radius:8px; background:var(--bg-card); transition:all 0.2s;" onmouseover="this.style.borderColor='var(--accent)'" onmouseout="this.style.borderColor='var(--border-color)'">
        <div style="font-size:1.5rem; margin-bottom:0.5rem;">📦</div>
        <strong style="font-size:1rem; color:var(--text-main);">Sales Analytics</strong>
        <p style="font-size:0.8rem; color:var(--text-muted); margin-top:4px; line-height:1.4;">Category-wise and product-wise sales velocity, volume, and revenue.</p>
      </a>
    </div>
  </div>
</div>

<div class="form-row form-row-2">
  <!-- Stock Valuation by Category -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">📦 Inventory Valuation by Category</h2>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Category</th>
              <th>Items</th>
              <th>Total Qty</th>
              <th style="text-align: right;">Valuation (Rs)</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($categories as $cat): ?>
              <tr>
                <td><strong><?= e($cat['category_name']) ?></strong></td>
                <td><?= $cat['item_count'] ?></td>
                <td><?= format_qty($cat['total_qty']) ?></td>
                <td style="text-align: right; font-weight: 700;"><?= format_currency($cat['total_value']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Production Fulfillment & Scrap Rates -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">🏭 Production Performance by Order Status</h2>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Status</th>
              <th>Orders</th>
              <th>Planned Qty</th>
              <th>Produced Qty</th>
              <th>Rejections</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($moStats as $s): ?>
              <tr>
                <td>
                  <span class="badge badge-secondary"><?= strtoupper(str_replace('_', ' ', $s['status'])) ?></span>
                </td>
                <td><strong><?= $s['count'] ?></strong></td>
                <td><?= format_qty($s['total_planned']) ?></td>
                <td style="color: var(--success); font-weight: 700;"><?= format_qty($s['total_produced']) ?></td>
                <td style="color: var(--danger); font-weight: 600;"><?= format_qty($s['total_rejected']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Financial Balance Overview -->
<div class="card">
  <div class="card-header">
    <h2 class="card-title">📊 Financial Balance Sheet Sub-Ledger Summary</h2>
  </div>
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Classification</th>
            <th>Active Accounts</th>
            <th style="text-align: right;">Aggregated Net Ledger Balance</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($tbStats as $tb): ?>
            <tr>
              <td><strong style="text-transform: uppercase;"><?= e($tb['account_type']) ?></strong></td>
              <td><?= $tb['acc_count'] ?> Accounts</td>
              <td style="text-align: right; font-weight: 700;"><?= format_currency($tb['net_balance']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
