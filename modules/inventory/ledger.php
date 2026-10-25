<?php
$page_title = 'Stock Ledger';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../config/constants.php';

require_permission('inventory', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$item_filter = (int)($_GET['item_id'] ?? 0);
$wh_filter = (int)($_GET['warehouse_id'] ?? 0);
$mov_filter = trim($_GET['movement_type'] ?? '');
$from_date = trim($_GET['from_date'] ?? '');
$to_date = trim($_GET['to_date'] ?? '');

$items = $db->query("SELECT id, item_code, item_name FROM items WHERE company_id = {$company_id} ORDER BY item_code ASC")->fetchAll();
$warehouses = $db->query("SELECT id, warehouse_name, warehouse_code FROM warehouses WHERE company_id = {$company_id} ORDER BY id ASC")->fetchAll();

$query = "
    SELECT sm.*, i.item_code, i.item_name, u.unit_symbol, w.warehouse_name, w.warehouse_code, usr.full_name as user_name
    FROM stock_movements sm
    JOIN items i ON sm.item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN warehouses w ON sm.warehouse_id = w.id
    LEFT JOIN users usr ON sm.created_by = usr.id
    WHERE sm.company_id = ?
";
$params = [$company_id];

if ($item_filter > 0) {
    $query .= " AND sm.item_id = ?";
    $params[] = $item_filter;
}

if ($wh_filter > 0) {
    $query .= " AND sm.warehouse_id = ?";
    $params[] = $wh_filter;
}

if (!empty($mov_filter)) {
    $query .= " AND sm.movement_type = ?";
    $params[] = $mov_filter;
}

if (!empty($from_date)) {
    $query .= " AND DATE(sm.movement_date) >= ?";
    $params[] = $from_date;
}

if (!empty($to_date)) {
    $query .= " AND DATE(sm.movement_date) <= ?";
    $params[] = $to_date;
}

$query .= " ORDER BY sm.id DESC LIMIT 100";
$stmt = $db->prepare($query);
$stmt->execute($params);
$movements = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Stock Ledger & Audit Trail</h1>
    <p class="page-subtitle">Granular chronological movements with running balances and source document references</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/inventory/index.php" class="btn btn-secondary">Current Balances</a>
  </div>
</div>

<!-- Filters -->
<div class="card" style="margin-bottom: 1rem;">
  <div class="card-body" style="padding: 0.75rem 1rem;">
    <form method="GET" action="<?= APP_URL ?>/modules/inventory/ledger.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
      <select name="item_id" class="form-select" style="max-width: 250px;">
        <option value="">All Items</option>
        <?php foreach ($items as $it): ?>
          <option value="<?= $it['id'] ?>" <?= ($item_filter === (int)$it['id']) ? 'selected' : '' ?>>
            <?= e($it['item_code']) ?> - <?= e($it['item_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="warehouse_id" class="form-select" style="max-width: 200px;">
        <option value="">All Warehouses</option>
        <?php foreach ($warehouses as $wh): ?>
          <option value="<?= $wh['id'] ?>" <?= ($wh_filter === (int)$wh['id']) ? 'selected' : '' ?>>
            <?= e($wh['warehouse_code']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="movement_type" class="form-select" style="max-width: 200px;">
        <option value="">All Movement Types</option>
        <?php foreach (STOCK_MOVEMENT_TYPES as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= ($mov_filter === $k) ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <input type="date" name="from_date" value="<?= e($from_date) ?>" class="form-control" style="max-width: 150px;" title="From Date">
      <input type="date" name="to_date" value="<?= e($to_date) ?>" class="form-control" style="max-width: 150px;" title="To Date">

      <button type="submit" class="btn btn-secondary">Filter</button>
      <?php if ($item_filter > 0 || $wh_filter > 0 || !empty($mov_filter) || !empty($from_date) || !empty($to_date)): ?>
        <a href="<?= APP_URL ?>/modules/inventory/ledger.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Ledger Table -->
<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Date & Time</th>
            <th>Movement #</th>
            <th>Item & Warehouse</th>
            <th>Type</th>
            <th>Reference</th>
            <th>In</th>
            <th>Out</th>
            <th>Balance After</th>
            <th>Unit Cost</th>
            <th>Total Value</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($movements)): ?>
            <tr>
              <td colspan="10" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No stock movements matching the filter criteria.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($movements as $m): ?>
              <tr>
                <td><?= format_date($m['movement_date'], true) ?></td>
                <td><span style="font-family: monospace; font-weight: 600;"><?= e($m['movement_number']) ?></span></td>
                <td>
                  <div><strong><?= e($m['item_code']) ?></strong></div>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($m['warehouse_code']) ?> &bull; <?= e($m['unit_symbol']) ?></div>
                </td>
                <td>
                  <span class="badge badge-secondary"><?= e(STOCK_MOVEMENT_TYPES[$m['movement_type']] ?? $m['movement_type']) ?></span>
                </td>
                <td>
                  <span style="font-size: 0.75rem;">
                    <?= e($m['reference_type']) ?><?= $m['reference_number'] ? ' (' . e($m['reference_number']) . ')' : '' ?>
                  </span>
                </td>
                <td>
                  <?php if ($m['qty_in'] > 0): ?>
                    <span style="color: var(--success); font-weight: 700;">+<?= format_qty($m['qty_in']) ?></span>
                  <?php else: ?>
                    -
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($m['qty_out'] > 0): ?>
                    <span style="color: var(--danger); font-weight: 700;">-<?= format_qty($m['qty_out']) ?></span>
                  <?php else: ?>
                    -
                  <?php endif; ?>
                </td>
                <td><strong><?= format_qty($m['balance_after']) ?></strong></td>
                <td><?= format_currency($m['unit_cost']) ?></td>
                <td><?= format_currency($m['total_value']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
