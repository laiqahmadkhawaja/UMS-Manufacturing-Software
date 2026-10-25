<?php
$page_title = 'Operational Dashboard';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';

require_permission('dashboard', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// 1. Stock Values by Warehouse Type
$stockVals = $db->prepare("
    SELECT w.warehouse_type, COALESCE(SUM(sb.total_value), 0) as total_val
    FROM warehouses w
    LEFT JOIN stock_balances sb ON w.id = sb.warehouse_id AND sb.company_id = ?
    WHERE w.company_id = ?
    GROUP BY w.warehouse_type
");
$stockVals->execute([$company_id, $company_id]);
$valMap = [
    'raw_material'   => 0.0,
    'wip'            => 0.0,
    'finished_goods' => 0.0,
    'scrap'          => 0.0
];
while ($row = $stockVals->fetch()) {
    $valMap[$row['warehouse_type']] = (float)$row['total_val'];
}

// 2. Total active manufacturing orders
$moCountStmt = $db->prepare("SELECT COUNT(*) FROM manufacturing_orders WHERE company_id = ? AND status IN ('approved', 'in_progress')");
$moCountStmt->execute([$company_id]);
$active_mos = (int)$moCountStmt->fetchColumn();

// 3. Low stock items
$lowStockStmt = $db->prepare("
    SELECT COUNT(*) 
    FROM items i
    JOIN (
        SELECT item_id, SUM(physical_qty) as total_qty
        FROM stock_balances
        WHERE company_id = ?
        GROUP BY item_id
    ) sb ON i.id = sb.item_id
    WHERE i.company_id = ? AND sb.total_qty <= i.reorder_level AND i.reorder_level > 0
");
$lowStockStmt->execute([$company_id, $company_id]);
$low_stock_count = (int)$lowStockStmt->fetchColumn();

// 4. Payables & Receivables from Accounts
$arStmt = $db->prepare("SELECT current_balance FROM accounts WHERE company_id = ? AND account_code = '1050'");
$arStmt->execute([$company_id]);
$ar_balance = (float)($arStmt->fetchColumn() ?: 0);

$apStmt = $db->prepare("SELECT current_balance FROM accounts WHERE company_id = ? AND account_code = '2010'");
$apStmt->execute([$company_id]);
$ap_balance = (float)($apStmt->fetchColumn() ?: 0);

// 5. Active Manufacturing Orders List
$activeMOs = $db->prepare("
    SELECT mo.*, i.item_name, i.item_code, u.unit_symbol, w.warehouse_name as target_wh
    FROM manufacturing_orders mo
    JOIN items i ON mo.product_item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN warehouses w ON mo.target_warehouse_id = w.id
    WHERE mo.company_id = ?
    ORDER BY mo.id DESC
    LIMIT 5
");
$activeMOs->execute([$company_id]);
$mos = $activeMOs->fetchAll();

// 6. Recent Stock Movements
$recentMovs = $db->prepare("
    SELECT sm.*, i.item_name, i.item_code, w.warehouse_name
    FROM stock_movements sm
    JOIN items i ON sm.item_id = i.id
    JOIN warehouses w ON sm.warehouse_id = w.id
    WHERE sm.company_id = ?
    ORDER BY sm.id DESC
    LIMIT 8
");
$recentMovs->execute([$company_id]);
$movements = $recentMovs->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Executive Manufacturing Overview</h1>
    <p class="page-subtitle">Real-time status of production, factory warehouses, and financial balances</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/production/create.php" class="btn btn-primary">
      <span>➕ New Production Order</span>
    </a>
    <a href="<?= APP_URL ?>/modules/inventory/transfer.php" class="btn btn-secondary">
      <span>🔄 Warehouse Transfer</span>
    </a>
  </div>
</div>

<!-- KPI Metric Cards Grid -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-title">Raw Material Stock</div>
    <div class="kpi-value"><?= format_currency($valMap['raw_material']) ?></div>
    <div class="kpi-subtext">On-hand in Raw WH</div>
  </div>

  <div class="kpi-card" style="border-top-color: #3b82f6;">
    <div class="kpi-title">Work In Progress (WIP)</div>
    <div class="kpi-value"><?= format_currency($valMap['wip']) ?></div>
    <div class="kpi-subtext">Active on shopfloor</div>
  </div>

  <div class="kpi-card success">
    <div class="kpi-title">Finished Goods Stock</div>
    <div class="kpi-value"><?= format_currency($valMap['finished_goods']) ?></div>
    <div class="kpi-subtext">Ready for sale & dispatch</div>
  </div>

  <div class="kpi-card <?= ($active_mos > 0) ? 'warning' : '' ?>">
    <div class="kpi-title">Active Production Orders</div>
    <div class="kpi-value"><?= $active_mos ?> Orders</div>
    <div class="kpi-subtext"><?= $low_stock_count ?> items at/below reorder</div>
  </div>
</div>

<div class="form-row form-row-2">
  <!-- Active MO Table -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">🏭 Active Manufacturing Orders</h2>
      <a href="<?= APP_URL ?>/modules/production/index.php" class="btn btn-sm btn-secondary">View All</a>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Order #</th>
              <th>Product</th>
              <th>Planned</th>
              <th>Produced</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($mos)): ?>
              <tr>
                <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2rem;">No active manufacturing orders found.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($mos as $mo): ?>
                <tr>
                  <td>
                    <strong><a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo['id'] ?>"><?= e($mo['order_number']) ?></a></strong>
                  </td>
                  <td>
                    <div><strong><?= e($mo['item_code']) ?></strong></div>
                    <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($mo['item_name']) ?></div>
                  </td>
                  <td><?= format_qty($mo['planned_qty']) ?> <?= e($mo['unit_symbol']) ?></td>
                  <td>
                    <span style="font-weight: 600; color: <?= ($mo['produced_qty'] > 0) ? 'var(--success)' : 'inherit' ?>;">
                      <?= format_qty($mo['produced_qty']) ?>
                    </span>
                  </td>
                  <td>
                    <?php
                      $badgeClass = 'badge-secondary';
                      if ($mo['status'] === 'in_progress') $badgeClass = 'badge-warning';
                      if ($mo['status'] === 'completed') $badgeClass = 'badge-success';
                      if ($mo['status'] === 'approved') $badgeClass = 'badge-info';
                    ?>
                    <span class="badge <?= $badgeClass ?>"><?= strtoupper(str_replace('_', ' ', $mo['status'])) ?></span>
                  </td>
                  <td>
                    <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo['id'] ?>" class="btn btn-sm btn-secondary">Manage</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Recent Stock Movements -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">📦 Recent Stock Ledger Movements</h2>
      <a href="<?= APP_URL ?>/modules/inventory/ledger.php" class="btn btn-sm btn-secondary">Full Ledger</a>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Ref #</th>
              <th>Type</th>
              <th>Item</th>
              <th>Warehouse</th>
              <th>Qty In/Out</th>
              <th>Balance</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($movements)): ?>
              <tr>
                <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2rem;">No stock movements recorded yet.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($movements as $m): ?>
                <tr>
                  <td>
                    <span style="font-size: 0.78rem; font-family: monospace;"><?= e($m['movement_number']) ?></span>
                  </td>
                  <td>
                    <span style="font-size: 0.75rem; text-transform: capitalize; color: var(--text-muted);">
                      <?= str_replace('_', ' ', e($m['movement_type'])) ?>
                    </span>
                  </td>
                  <td>
                    <span style="font-weight: 600;"><?= e($m['item_code']) ?></span>
                  </td>
                  <td style="font-size: 0.8rem;"><?= e($m['warehouse_name']) ?></td>
                  <td>
                    <?php if ($m['qty_in'] > 0): ?>
                      <span style="color: var(--success); font-weight: 600;">+<?= format_qty($m['qty_in']) ?></span>
                    <?php else: ?>
                      <span style="color: var(--danger); font-weight: 600;">-<?= format_qty($m['qty_out']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td style="font-weight: 600;"><?= format_qty($m['balance_after']) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
