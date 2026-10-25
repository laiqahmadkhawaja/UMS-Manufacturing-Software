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
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Executive Reports & Production Intelligence</h1>
    <p class="page-subtitle">Consolidated operational analytics for inventory, manufacturing variance, and financial status</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-secondary" onclick="window.print()">🖨️ Print Report</button>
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
