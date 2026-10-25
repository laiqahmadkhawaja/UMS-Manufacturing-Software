<?php
$page_title = 'Universal Item Master';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('items', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$type_filter = trim($_GET['type'] ?? '');
$search = trim($_GET['q'] ?? '');

// Fetch dynamic types
$typeRows = $db->query("SELECT type_code, type_name FROM item_types WHERE company_id = {$company_id} ORDER BY is_system DESC, type_name ASC")->fetchAll();
$typeMap = [];
foreach ($typeRows as $tr) {
    $typeMap[$tr['type_code']] = $tr['type_name'];
}

$query = "
    SELECT i.*, c.category_name, u.unit_symbol, COALESCE(SUM(sb.physical_qty), 0) as on_hand_qty
    FROM items i
    LEFT JOIN item_categories c ON i.category_id = c.id
    LEFT JOIN units u ON i.base_unit_id = u.id
    LEFT JOIN stock_balances sb ON i.id = sb.item_id AND sb.company_id = i.company_id
    WHERE i.company_id = ?
";
$params = [$company_id];

if (!empty($type_filter)) {
    $query .= " AND i.item_type = ?";
    $params[] = $type_filter;
}

if (!empty($search)) {
    $query .= " AND (i.item_code LIKE ? OR i.item_name LIKE ? OR i.barcode LIKE ?)";
    $term = "%{$search}%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$query .= " GROUP BY i.id ORDER BY i.item_code ASC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$items = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Universal Item Master</h1>
    <p class="page-subtitle">Centralized catalog for raw materials, WIP, finished goods, and consumables</p>
  </div>
  <div class="page-actions">
    <?php if (has_permission('items', 'create')): ?>
      <a href="<?= APP_URL ?>/modules/items/create.php" class="btn btn-primary">
        <span>➕ Create New Item</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/categories/index.php" class="btn btn-secondary">
      <span>📁 Categories</span>
    </a>
    <a href="<?= APP_URL ?>/modules/units/index.php" class="btn btn-secondary">
      <span>📏 Units</span>
    </a>
    <a href="<?= APP_URL ?>/modules/item_types/index.php" class="btn btn-secondary">
      <span>🏷️ Item Types</span>
    </a>
  </div>
</div>

<!-- Filters -->
<div class="card" style="margin-bottom: 1rem;">
  <div class="card-body" style="padding: 0.75rem 1rem;">
    <form method="GET" action="<?= APP_URL ?>/modules/items/index.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
      <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Search by Code, Name, Barcode..." style="max-width: 300px;">
      
      <select name="type" class="form-select" style="max-width: 200px;">
        <option value="">All Item Types</option>
        <?php foreach ($typeMap as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= ($type_filter === $k) ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <button type="submit" class="btn btn-secondary">Filter</button>
      <?php if (!empty($search) || !empty($type_filter)): ?>
        <a href="<?= APP_URL ?>/modules/items/index.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Items Table -->
<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Item Code</th>
            <th>Item Name & Category</th>
            <th>Type</th>
            <th>Base Unit</th>
            <th>Standard Cost</th>
            <th>Selling Price</th>
            <th>On-Hand Stock</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($items)): ?>
            <tr>
              <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No items found matching the selected filter criteria.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($items as $item): ?>
              <tr>
                <td><strong><?= e($item['item_code']) ?></strong></td>
                <td>
                  <div><strong><?= e($item['item_name']) ?></strong></div>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($item['category_name'] ?: 'Uncategorized') ?></div>
                </td>
                <td>
                  <span class="badge badge-info"><?= e($typeMap[$item['item_type']] ?? ucwords(str_replace('_', ' ', $item['item_type']))) ?></span>
                </td>
                <td><?= e($item['unit_symbol'] ?: 'Pcs') ?></td>
                <td><?= format_currency($item['standard_cost']) ?></td>
                <td><?= ($item['selling_price'] > 0) ? format_currency($item['selling_price']) : '-' ?></td>
                <td>
                  <span style="font-weight: 700; color: <?= ($item['on_hand_qty'] <= $item['reorder_level'] && $item['reorder_level'] > 0) ? 'var(--danger)' : 'var(--text-main)' ?>;">
                    <?= format_qty($item['on_hand_qty']) ?>
                  </span>
                  <?php if ($item['on_hand_qty'] <= $item['reorder_level'] && $item['reorder_level'] > 0): ?>
                    <span class="badge badge-warning" style="font-size: 0.65rem;">Low Stock</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge <?= ($item['status'] === 'active') ? 'badge-success' : 'badge-danger' ?>">
                    <?= strtoupper(e($item['status'])) ?>
                  </span>
                </td>
                <td>
                  <a href="<?= APP_URL ?>/modules/items/edit.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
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
