<?php
$page_title = 'Operational Dashboard';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';

require_permission('dashboard', 'view');

require_once __DIR__ . '/includes/header.php';

$db = get_db_connection();
$company_id = current_company_id();

// 1. Stock Values by Warehouse Type & Total Inventory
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
$total_inventory_value = array_sum($valMap);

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

// 4. Accounts Receivable (Trade Debtors from Parties & GL)
$partyArStmt = $db->prepare("
    SELECT COALESCE(SUM(current_balance), 0) as total_ar, COUNT(*) as cust_count
    FROM parties 
    WHERE company_id = ? AND party_type IN ('customer', 'both') AND current_balance > 0
");
$partyArStmt->execute([$company_id]);
$arParty = $partyArStmt->fetch();

$glArStmt = $db->prepare("SELECT current_balance FROM accounts WHERE company_id = ? AND account_code = '1050'");
$glArStmt->execute([$company_id]);
$glAr = (float)($glArStmt->fetchColumn() ?: 0);
$ar_balance = max($glAr, (float)$arParty['total_ar']);
$active_customers = (int)$arParty['cust_count'];

// 5. Accounts Payable (Trade Creditors from Parties & GL)
$partyApStmt = $db->prepare("
    SELECT COALESCE(SUM(ABS(current_balance)), 0) as total_ap, COUNT(*) as supp_count
    FROM parties 
    WHERE company_id = ? AND party_type IN ('supplier', 'both') AND current_balance < 0
");
$partyApStmt->execute([$company_id]);
$apParty = $partyApStmt->fetch();

$glApStmt = $db->prepare("SELECT current_balance FROM accounts WHERE company_id = ? AND account_code = '2010'");
$glApStmt->execute([$company_id]);
$glAp = (float)($glApStmt->fetchColumn() ?: 0);
$ap_balance = max($glAp, (float)$apParty['total_ap']);
$active_suppliers = (int)$apParty['supp_count'];

// 6. Total Sales Booked
$salesStmt = $db->prepare("
    SELECT COALESCE(SUM(grand_total), 0) as total_sales, COUNT(*) as sales_count
    FROM sales_orders 
    WHERE company_id = ? AND status != 'cancelled'
");
$salesStmt->execute([$company_id]);
$salesData = $salesStmt->fetch();
$total_sales = (float)$salesData['total_sales'];
$total_sales_count = (int)$salesData['sales_count'];

// 7. Total Procurement Booked
$poStmt = $db->prepare("
    SELECT COALESCE(SUM(grand_total), 0) as total_purchases, COUNT(*) as po_count
    FROM purchase_orders 
    WHERE company_id = ? AND status != 'cancelled'
");
$poStmt->execute([$company_id]);
$poData = $poStmt->fetch();
$total_purchases = (float)$poData['total_purchases'];
$total_po_count = (int)$poData['po_count'];

// 8. Total Operating & Factory Expenses
$expStmt = $db->prepare("
    SELECT COALESCE(SUM(amount), 0) as total_expenses, COUNT(*) as exp_count
    FROM expenses 
    WHERE company_id = ? AND status = 'paid'
");
$expStmt->execute([$company_id]);
$expData = $expStmt->fetch();
$total_expenses = (float)$expData['total_expenses'];
$total_exp_count = (int)$expData['exp_count'];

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
    <button type="button" class="btn btn-secondary" id="eyeToggleBtn" onclick="toggleDashboardAmounts()" title="Toggle Amount Privacy Visibility" style="display:inline-flex; align-items:center; gap:6px;">
      <span id="eyeIcon">👁️</span>
      <span id="eyeLabel">Show Amounts</span>
    </button>
    <a href="<?= APP_URL ?>/modules/production/create.php" class="btn btn-primary">
      <span>➕ New Production Order</span>
    </a>
    <a href="<?= APP_URL ?>/modules/inventory/transfer.php" class="btn btn-secondary">
      <span>🔄 Warehouse Transfer</span>
    </a>
  </div>
</div>

<!-- 1. Commercial & Financial KPIs -->
<div style="margin-bottom: 0.5rem; font-size: 0.82rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted); display:flex; justify-content:space-between; align-items:center;">
  <span>💰 Financial & Commercial Position</span>
  <small style="text-transform:none; font-weight:normal; color:var(--text-muted);">(Amounts masked by default &bull; Click 👁️ to reveal)</small>
</div>
<div class="kpi-grid" style="margin-bottom: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));">
  <div class="kpi-card success">
    <div class="kpi-title">Accounts Receivable (AR)</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($ar_balance) ?>">••••••••</span></div>
    <div class="kpi-subtext">
      <a href="<?= APP_URL ?>/modules/parties/index.php?type=customer" style="color: inherit; text-decoration: underline;">
        <?= $active_customers ?> Customer(s) Outstanding &rarr;
      </a>
    </div>
  </div>

  <div class="kpi-card <?= ($ap_balance > 0) ? 'warning' : '' ?>">
    <div class="kpi-title">Accounts Payable (AP)</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($ap_balance) ?>">••••••••</span></div>
    <div class="kpi-subtext">
      <a href="<?= APP_URL ?>/modules/parties/index.php?type=supplier" style="color: inherit; text-decoration: underline;">
        <?= $active_suppliers ?> Supplier(s) Payable &rarr;
      </a>
    </div>
  </div>

  <div class="kpi-card" style="border-top-color: #0284c7;">
    <div class="kpi-title">Total Sales Booked</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($total_sales) ?>">••••••••</span></div>
    <div class="kpi-subtext">
      <a href="<?= APP_URL ?>/modules/sales/index.php" style="color: inherit; text-decoration: underline;">
        <?= $total_sales_count ?> Order(s) Executed &rarr;
      </a>
    </div>
  </div>

  <div class="kpi-card danger">
    <div class="kpi-title">Total Expenses Paid</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($total_expenses) ?>">••••••••</span></div>
    <div class="kpi-subtext">
      <a href="<?= APP_URL ?>/modules/expenses/index.php" style="color: inherit; text-decoration: underline;">
        <?= $total_exp_count ?> Expense Vouchers &rarr;
      </a>
    </div>
  </div>

  <div class="kpi-card" style="border-top-color: #6366f1;">
    <div class="kpi-title">Total Procurement</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($total_purchases) ?>">••••••••</span></div>
    <div class="kpi-subtext">
      <a href="<?= APP_URL ?>/modules/purchases/index.php" style="color: inherit; text-decoration: underline;">
        <?= $total_po_count ?> Purchase Order(s) &rarr;
      </a>
    </div>
  </div>
</div>

<!-- 2. Manufacturing & Inventory KPIs -->
<div style="margin-bottom: 0.5rem; font-size: 0.82rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted);">
  🏭 Factory Inventory & Production
</div>
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-title">Total Stock Valuation</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($total_inventory_value) ?>">••••••••</span></div>
    <div class="kpi-subtext">Across all warehouse locations</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Raw Material Stock</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($valMap['raw_material']) ?>">••••••••</span></div>
    <div class="kpi-subtext">On-hand in Raw WH</div>
  </div>

  <div class="kpi-card" style="border-top-color: #3b82f6;">
    <div class="kpi-title">Work In Progress (WIP)</div>
    <div class="kpi-value"><span class="kpi-amount" data-real-amount="<?= format_currency($valMap['wip']) ?>">••••••••</span></div>
    <div class="kpi-subtext">Active on shopfloor lines</div>
  </div>

  <div class="kpi-card <?= ($active_mos > 0) ? 'warning' : 'success' ?>">
    <div class="kpi-title">Active Production & Stock</div>
    <div class="kpi-value"><?= $active_mos ?> Orders Active</div>
    <div class="kpi-subtext"><span class="kpi-amount" data-real-amount="<?= format_currency($valMap['finished_goods']) ?>">••••••••</span> FG &bull; <?= $low_stock_count ?> low stock</div>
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
                    <div style="display: flex; gap: 0.35rem;">
                      <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo['id'] ?>" class="btn btn-sm btn-secondary">Manage</a>
                      <?php if ($mo['status'] !== 'completed' && $mo['status'] !== 'cancelled'): ?>
                        <a href="<?= APP_URL ?>/modules/production/edit.php?id=<?= $mo['id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
                      <?php endif; ?>
                    </div>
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

<style>
.kpi-amount {
  transition: all 0.2s ease-in-out;
}
.kpi-amount.masked {
  letter-spacing: 0.15em;
  opacity: 0.7;
  font-family: monospace;
}
</style>

<script>
let amountsVisible = false;

function toggleDashboardAmounts() {
  amountsVisible = !amountsVisible;
  const elements = document.querySelectorAll('.kpi-amount');
  const eyeIcon = document.getElementById('eyeIcon');
  const eyeLabel = document.getElementById('eyeLabel');

  elements.forEach(el => {
    if (amountsVisible) {
      el.textContent = el.getAttribute('data-real-amount');
      el.classList.remove('masked');
    } else {
      el.textContent = '••••••••';
      el.classList.add('masked');
    }
  });

  if (eyeIcon && eyeLabel) {
    eyeIcon.textContent = amountsVisible ? '🙈' : '👁️';
    eyeLabel.textContent = amountsVisible ? 'Hide Amounts' : 'Show Amounts';
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
