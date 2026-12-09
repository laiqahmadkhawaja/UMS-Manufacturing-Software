<?php
$page_title = 'Manufacturing Order Details';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('production', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT mo.*, i.item_code, i.item_name, u.unit_symbol, b.bom_number, b.bom_version,
           w.warehouse_name as target_warehouse_name, usr.full_name as created_by_name
    FROM manufacturing_orders mo
    JOIN items i ON mo.product_item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN boms b ON mo.bom_id = b.id
    JOIN warehouses w ON mo.target_warehouse_id = w.id
    LEFT JOIN users usr ON mo.created_by = usr.id
    WHERE mo.id = ? AND mo.company_id = ?
");
$stmt->execute([$id, $company_id]);
$mo = $stmt->fetch();

if (!$mo) {
    set_flash('error', "Manufacturing Order not found.");
    redirect(APP_URL . "/modules/production/index.php");
}

// Fetch Material Issues
$issuesStmt = $db->prepare("
    SELECT mi.*, w.warehouse_name, usr.full_name as issued_by_name
    FROM material_issues mi
    JOIN warehouses w ON mi.source_warehouse_id = w.id
    LEFT JOIN users usr ON mi.issued_by = usr.id
    WHERE mi.manufacturing_order_id = ?
    ORDER BY mi.id DESC
");
$issuesStmt->execute([$id]);
$issues = $issuesStmt->fetchAll();

// Fetch Production Entries
$entriesStmt = $db->prepare("
    SELECT pe.*, usr.full_name as recorded_by_name
    FROM production_entries pe
    LEFT JOIN users usr ON pe.recorded_by = usr.id
    WHERE pe.manufacturing_order_id = ?
    ORDER BY pe.id DESC
");
$entriesStmt->execute([$id]);
$entries = $entriesStmt->fetchAll();

$pct = ($mo['planned_qty'] > 0) ? min(100, round(($mo['produced_qty'] / $mo['planned_qty']) * 100)) : 0;

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Order: <?= e($mo['order_number']) ?></h1>
    <p class="page-subtitle"><?= e($mo['item_code']) ?> - <?= e($mo['item_name']) ?> &bull; BOM <?= e($mo['bom_number']) ?></p>
  </div>
  <div class="page-actions">
    <?php if ($mo['status'] !== 'completed' && $mo['status'] !== 'cancelled'): ?>
      <a href="<?= APP_URL ?>/modules/production/edit.php?id=<?= $mo['id'] ?>" class="btn btn-secondary">
        <span>✏️ Edit Order</span>
      </a>
      <?php if (has_permission('production', 'issue')): ?>
        <a href="<?= APP_URL ?>/modules/production/issue.php?id=<?= $mo['id'] ?>" class="btn btn-secondary">
          <span>📦 Issue Raw Materials</span>
        </a>
      <?php endif; ?>
      <?php if (has_permission('production', 'entry')): ?>
        <a href="<?= APP_URL ?>/modules/production/entry.php?id=<?= $mo['id'] ?>" class="btn btn-primary">
          <span>⚙️ Log Production Output</span>
        </a>
      <?php endif; ?>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/production/print_mo.php?id=<?= $mo['id'] ?>" target="_blank" class="btn btn-secondary">
      <span>🖨️ Print Job Traveler</span>
    </a>
    <a href="<?= APP_URL ?>/modules/production/index.php" class="btn btn-secondary">Back to Orders</a>
  </div>
</div>

<!-- Order Status Overview -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-title">Planned Output</div>
    <div class="kpi-value"><?= format_qty($mo['planned_qty']) ?> <?= e($mo['unit_symbol']) ?></div>
    <div class="kpi-subtext">Due <?= format_date($mo['planned_end_date']) ?></div>
  </div>

  <div class="kpi-card success">
    <div class="kpi-title">Good Units Produced</div>
    <div class="kpi-value"><?= format_qty($mo['produced_qty']) ?> <?= e($mo['unit_symbol']) ?></div>
    <div class="kpi-subtext"><?= $pct ?>% Complete</div>
  </div>

  <div class="kpi-card <?= ($mo['rejected_qty'] > 0) ? 'danger' : '' ?>">
    <div class="kpi-title">Rejected / Rework</div>
    <div class="kpi-value"><?= format_qty($mo['rejected_qty']) ?> <?= e($mo['unit_symbol']) ?></div>
    <div class="kpi-subtext">Scrap: <?= format_qty($mo['scrap_qty']) ?></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Order Status</div>
    <div class="kpi-value" style="font-size: 1.25rem;">
      <span class="badge badge-info"><?= strtoupper(str_replace('_', ' ', $mo['status'])) ?></span>
    </div>
    <div class="kpi-subtext">Target: <?= e($mo['target_warehouse_name']) ?></div>
  </div>
</div>

<!-- Progress bar -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <div style="display: flex; justify-content: space-between; font-weight: 600; font-size: 0.85rem; margin-bottom: 0.5rem;">
      <span>Production Fulfillment</span>
      <span><?= $pct ?>% (<?= format_qty($mo['produced_qty']) ?> / <?= format_qty($mo['planned_qty']) ?> <?= e($mo['unit_symbol']) ?>)</span>
    </div>
    <div style="background: #e2e8f0; border-radius: 6px; height: 10px; overflow: hidden; width: 100%;">
      <div style="background: var(--success); height: 100%; width: <?= $pct ?>%; transition: width 0.3s ease;"></div>
    </div>
  </div>
</div>

<!-- Material Issue Vouchers -->
<div class="card">
  <div class="card-header">
    <h2 class="card-title">📦 Material Issue Vouchers (Shopfloor Issues)</h2>
    <?php if ($mo['status'] !== 'completed'): ?>
      <a href="<?= APP_URL ?>/modules/production/issue.php?id=<?= $mo['id'] ?>" class="btn btn-sm btn-secondary">+ Issue Materials</a>
    <?php endif; ?>
  </div>
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Issue Voucher #</th>
            <th>Issue Date</th>
            <th>Source Warehouse</th>
            <th>Total Cost Value</th>
            <th>Status</th>
            <th>Issued By</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($issues)): ?>
            <tr>
              <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2rem;">No materials issued to this order yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($issues as $iss): ?>
              <tr>
                <td><strong><?= e($iss['issue_number']) ?></strong></td>
                <td><?= format_date($iss['issue_date'], true) ?></td>
                <td><?= e($iss['warehouse_name']) ?></td>
                <td style="font-weight: 600;"><?= format_currency($iss['total_issue_cost']) ?></td>
                <td><span class="badge badge-success"><?= strtoupper(e($iss['status'])) ?></span></td>
                <td><?= e($iss['issued_by_name'] ?: 'System') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Production Completion Output Entries -->
<div class="card">
  <div class="card-header">
    <h2 class="card-title">⚙️ Production Completion Entries (Finished Goods Receipt)</h2>
    <?php if ($mo['status'] !== 'completed'): ?>
      <a href="<?= APP_URL ?>/modules/production/entry.php?id=<?= $mo['id'] ?>" class="btn btn-sm btn-primary">+ Record Output</a>
    <?php endif; ?>
  </div>
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Entry Voucher #</th>
            <th>Date</th>
            <th>Good Qty Produced</th>
            <th>Rejected Qty</th>
            <th>Scrap Qty</th>
            <th>Labour Hours</th>
            <th>Machine Hours</th>
            <th>Recorded By</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($entries)): ?>
            <tr>
              <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2rem;">No production entries logged yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($entries as $pe): ?>
              <tr>
                <td><strong><?= e($pe['entry_number']) ?></strong></td>
                <td><?= format_date($pe['entry_date'], true) ?></td>
                <td><strong style="color: var(--success);">+<?= format_qty($pe['good_qty']) ?> <?= e($mo['unit_symbol']) ?></strong></td>
                <td style="color: var(--danger); font-weight: 600;"><?= format_qty($pe['rejected_qty']) ?></td>
                <td><?= format_qty($pe['scrap_qty']) ?></td>
                <td><?= format_qty($pe['labour_hours']) ?> hrs</td>
                <td><?= format_qty($pe['machine_hours']) ?> hrs</td>
                <td><?= e($pe['recorded_by_name'] ?: 'System') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
