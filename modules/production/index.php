<?php
$page_title = 'Manufacturing Orders';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../config/constants.php';

require_permission('production', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$status_filter = trim($_GET['status'] ?? '');
$search = trim($_GET['q'] ?? '');

$query = "
    SELECT mo.*, i.item_code, i.item_name, u.unit_symbol, b.bom_number, w.warehouse_name as target_warehouse
    FROM manufacturing_orders mo
    JOIN items i ON mo.product_item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN boms b ON mo.bom_id = b.id
    JOIN warehouses w ON mo.target_warehouse_id = w.id
    WHERE mo.company_id = ?
";
$params = [$company_id];

if (!empty($status_filter)) {
    $query .= " AND mo.status = ?";
    $params[] = $status_filter;
}

if (!empty($search)) {
    $query .= " AND (mo.order_number LIKE ? OR i.item_code LIKE ? OR i.item_name LIKE ?)";
    $term = "%{$search}%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$query .= " ORDER BY mo.id DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Manufacturing Orders</h1>
    <p class="page-subtitle">Track shopfloor production orders, material issuance, progress and output receipts</p>
  </div>
  <?php if (has_permission('production', 'create')): ?>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/production/create.php" class="btn btn-primary">
      <span>➕ Create Manufacturing Order</span>
    </a>
  </div>
  <?php endif; ?>
</div>

<!-- Filter Bar -->
<div class="card" style="margin-bottom: 1rem;">
  <div class="card-body" style="padding: 0.75rem 1rem;">
    <form method="GET" action="<?= APP_URL ?>/modules/production/index.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
      <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Search Order #, Item..." style="max-width: 250px;">
      
      <select name="status" class="form-select" style="max-width: 200px;">
        <option value="">All Statuses</option>
        <?php foreach (MO_STATUSES as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= ($status_filter === $k) ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <button type="submit" class="btn btn-secondary">Filter</button>
      <?php if (!empty($search) || !empty($status_filter)): ?>
        <a href="<?= APP_URL ?>/modules/production/index.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Order #</th>
            <th>Product Item</th>
            <th>Target WH</th>
            <th>Planned Qty</th>
            <th>Produced Qty</th>
            <th>Progress</th>
            <th>Priority</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($orders)): ?>
            <tr>
              <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No manufacturing orders found.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($orders as $mo): ?>
              <?php
                $pct = ($mo['planned_qty'] > 0) ? min(100, round(($mo['produced_qty'] / $mo['planned_qty']) * 100)) : 0;
                $badgeClass = 'badge-secondary';
                if ($mo['status'] === 'in_progress') $badgeClass = 'badge-warning';
                if ($mo['status'] === 'completed') $badgeClass = 'badge-success';
                if ($mo['status'] === 'approved') $badgeClass = 'badge-info';
              ?>
              <tr>
                <td>
                  <strong><a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo['id'] ?>"><?= e($mo['order_number']) ?></a></strong>
                </td>
                <td>
                  <strong><?= e($mo['item_code']) ?></strong>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($mo['item_name']) ?></div>
                </td>
                <td style="font-size: 0.8rem;"><?= e($mo['target_warehouse']) ?></td>
                <td><?= format_qty($mo['planned_qty']) ?> <?= e($mo['unit_symbol']) ?></td>
                <td>
                  <strong style="color: <?= ($mo['produced_qty'] > 0) ? 'var(--success)' : 'inherit' ?>;">
                    <?= format_qty($mo['produced_qty']) ?>
                  </strong>
                </td>
                <td style="width: 140px;">
                  <div style="font-size: 0.75rem; font-weight: 600; margin-bottom: 2px;"><?= $pct ?>%</div>
                  <div style="background: #e2e8f0; border-radius: 4px; height: 6px; overflow: hidden; width: 100%;">
                    <div style="background: var(--accent); height: 100%; width: <?= $pct ?>%;"></div>
                  </div>
                </td>
                <td>
                  <span class="badge <?= ($mo['priority'] === 'urgent' || $mo['priority'] === 'high') ? 'badge-danger' : 'badge-secondary' ?>">
                    <?= strtoupper(e($mo['priority'])) ?>
                  </span>
                </td>
                <td>
                  <span class="badge <?= $badgeClass ?>"><?= strtoupper(str_replace('_', ' ', $mo['status'])) ?></span>
                </td>
                <td>
                  <div style="display: flex; gap: 0.35rem;">
                    <a href="<?= APP_URL ?>/modules/production/view.php?id=<?= $mo['id'] ?>" class="btn btn-sm btn-secondary">Manage</a>
                    <a href="<?= APP_URL ?>/modules/production/print_mo.php?id=<?= $mo['id'] ?>" target="_blank" class="btn btn-sm btn-primary" title="Print Job Traveler on New Page">🖨️ Print</a>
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

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
