<?php
$page_title = 'Warehouse Stock Overview';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../config/constants.php';

require_permission('inventory', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$wh_filter = (int)($_GET['warehouse_id'] ?? 0);
$type_filter = trim($_GET['type'] ?? '');
$search = trim($_GET['q'] ?? '');

$warehouses = $db->query("SELECT * FROM warehouses WHERE company_id = {$company_id} ORDER BY id ASC")->fetchAll();

$typeRows = $db->query("SELECT type_code, type_name FROM item_types WHERE company_id = {$company_id} ORDER BY is_system DESC, type_name ASC")->fetchAll();
$typeMap = [];
foreach ($typeRows as $tr) {
    $typeMap[$tr['type_code']] = $tr['type_name'];
}

$query = "
    SELECT sb.*, i.item_code, i.item_name, i.item_type, u.unit_symbol, w.warehouse_name, w.warehouse_code, w.warehouse_type
    FROM stock_balances sb
    JOIN items i ON sb.item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN warehouses w ON sb.warehouse_id = w.id
    WHERE sb.company_id = ?
";
$params = [$company_id];

if ($wh_filter > 0) {
    $query .= " AND sb.warehouse_id = ?";
    $params[] = $wh_filter;
}

if (!empty($type_filter)) {
    $query .= " AND i.item_type = ?";
    $params[] = $type_filter;
}

if (!empty($search)) {
    $query .= " AND (i.item_code LIKE ? OR i.item_name LIKE ?)";
    $term = "%{$search}%";
    $params[] = $term;
    $params[] = $term;
}

$query .= " ORDER BY w.id ASC, i.item_code ASC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$balances = $stmt->fetchAll();

// Total valuation
$totalValuation = 0.0;
foreach ($balances as $b) {
    $totalValuation += (float)$b['total_value'];
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Warehouse Inventory Balances</h1>
    <p class="page-subtitle">Track physical, reserved, available inventory and valuation across all storage facilities</p>
  </div>
  <div class="page-actions">
    <?php if (has_permission('inventory', 'transfer')): ?>
      <a href="<?= APP_URL ?>/modules/inventory/transfer.php" class="btn btn-primary">
        <span>🔄 Stock Transfer</span>
      </a>
    <?php endif; ?>
    <?php if (has_permission('inventory', 'adjust')): ?>
      <a href="<?= APP_URL ?>/modules/inventory/adjust.php" class="btn btn-secondary">
        <span>⚖️ Stock Adjustment</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/inventory/ledger.php" class="btn btn-secondary">
      <span>📑 Movement Ledger</span>
    </a>
  </div>
</div>

<!-- Filters Bar -->
<div class="card" style="margin-bottom: 1rem;">
  <div class="card-body" style="padding: 0.75rem 1rem;">
    <form method="GET" action="<?= APP_URL ?>/modules/inventory/index.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
      <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Search Code, Name..." style="max-width: 250px;">
      
      <select name="warehouse_id" class="form-select" style="max-width: 220px;">
        <option value="">All Warehouses</option>
        <?php foreach ($warehouses as $wh): ?>
          <option value="<?= $wh['id'] ?>" <?= ($wh_filter === (int)$wh['id']) ? 'selected' : '' ?>>
            <?= e($wh['warehouse_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="type" class="form-select" style="max-width: 200px;">
        <option value="">All Item Types</option>
        <?php foreach ($typeMap as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= ($type_filter === $k) ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <button type="submit" class="btn btn-secondary">Filter</button>
      <?php if (!empty($search) || $wh_filter > 0 || !empty($type_filter)): ?>
        <a href="<?= APP_URL ?>/modules/inventory/index.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>

      <div style="margin-left: auto; display: flex; align-items: center; font-size: 0.9rem; font-weight: 600;">
        Total Filtered Value:&nbsp;<span style="color: var(--accent);"><?= format_currency($totalValuation) ?></span>
      </div>
    </form>
  </div>
</div>

<!-- Inventory Table -->
<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Warehouse</th>
            <th>Item SKU & Description</th>
            <th>Type</th>
            <th>Physical Qty</th>
            <th>Reserved</th>
            <th>Available</th>
            <th>Avg Unit Cost</th>
            <th>Total Value</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($balances)): ?>
            <tr>
              <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No stock balance records found.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($balances as $b): ?>
              <?php
                $avail = max(0, (float)$b['physical_qty'] - (float)$b['reserved_qty'] - (float)$b['quarantine_qty']);
              ?>
              <tr>
                <td>
                  <strong><?= e($b['warehouse_code']) ?></strong>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($b['warehouse_name']) ?></div>
                </td>
                <td>
                  <strong><?= e($b['item_code']) ?></strong>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($b['item_name']) ?></div>
                </td>
                <td>
                  <span class="badge badge-secondary"><?= e($typeMap[$b['item_type']] ?? ucwords(str_replace('_', ' ', $b['item_type']))) ?></span>
                </td>
                <td>
                  <strong><?= format_qty($b['physical_qty']) ?></strong> <?= e($b['unit_symbol']) ?>
                </td>
                <td style="color: var(--warning); font-weight: 600;">
                  <?= format_qty($b['reserved_qty']) ?>
                </td>
                <td>
                  <span style="font-weight: 700; color: <?= ($avail > 0) ? 'var(--success)' : 'var(--danger)' ?>;">
                    <?= format_qty($avail) ?> <?= e($b['unit_symbol']) ?>
                  </span>
                </td>
                <td><?= format_currency($b['avg_cost']) ?></td>
                <td style="font-weight: 600;"><?= format_currency($b['total_value']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
