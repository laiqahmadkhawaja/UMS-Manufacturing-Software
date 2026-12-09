<?php
$page_title = 'View BOM Details';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('bom', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT b.*, i.item_code, i.item_name, u.unit_symbol, u.unit_name, usr.full_name as created_by_name
    FROM boms b
    JOIN items i ON b.output_item_id = i.id
    JOIN units u ON b.output_unit_id = u.id
    LEFT JOIN users usr ON b.created_by = usr.id
    WHERE b.id = ? AND b.company_id = ?
");
$stmt->execute([$id, $company_id]);
$bom = $stmt->fetch();

if (!$bom) {
    set_flash('error', "BOM not found.");
    redirect(APP_URL . "/modules/bom/index.php");
}

$compStmt = $db->prepare("
    SELECT bc.*, i.item_code, i.item_name, u.unit_symbol
    FROM bom_components bc
    JOIN items i ON bc.component_item_id = i.id
    JOIN units u ON bc.unit_id = u.id
    WHERE bc.bom_id = ?
");
$compStmt->execute([$id]);
$components = $compStmt->fetchAll();

$total_material = 0.0;
foreach ($components as $c) {
    $total_material += (float)$c['subtotal_cost'];
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">BOM: <?= e($bom['bom_number']) ?></h1>
    <p class="page-subtitle">Product: <?= e($bom['item_code']) ?> - <?= e($bom['item_name']) ?> &bull; Version <?= e($bom['bom_version']) ?></p>
  </div>
  <div class="page-actions">
    <?php if (has_permission('bom', 'edit')): ?>
      <a href="<?= APP_URL ?>/modules/bom/edit.php?id=<?= $bom['id'] ?>" class="btn btn-secondary">
        <span>✏️ Edit BOM</span>
      </a>
    <?php endif; ?>
    <?php if (has_permission('production', 'create')): ?>
      <a href="<?= APP_URL ?>/modules/production/create.php?bom_id=<?= $bom['id'] ?>" class="btn btn-primary">
        <span>🏭 Create Manufacturing Order</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/bom/index.php" class="btn btn-secondary">Back to BOMs</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-title">Raw Material Cost</div>
    <div class="kpi-value"><?= format_currency($total_material) ?></div>
    <div class="kpi-subtext"><?= count($components) ?> Components</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Labour & Overheads</div>
    <div class="kpi-value"><?= format_currency($bom['labour_cost_estimate'] + $bom['machine_cost_estimate'] + $bom['overhead_cost_estimate']) ?></div>
    <div class="kpi-subtext">Estimated Factory Conversion</div>
  </div>

  <div class="kpi-card success">
    <div class="kpi-title">Total Estimated Unit Cost</div>
    <div class="kpi-value"><?= format_currency($bom['total_estimated_cost']) ?></div>
    <div class="kpi-subtext">Per <?= format_qty($bom['output_qty']) ?> <?= e($bom['unit_symbol']) ?></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Status</div>
    <div class="kpi-value" style="font-size: 1.25rem;">
      <span class="badge badge-success"><?= strtoupper(e($bom['status'])) ?></span>
    </div>
    <div class="kpi-subtext">Created <?= format_date($bom['created_at']) ?></div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2 class="card-title">Component Formulation Breakdown</h2>
  </div>
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Component Item</th>
            <th>Required Qty</th>
            <th>Unit</th>
            <th>Wastage %</th>
            <th>Unit Cost</th>
            <th>Effective Subtotal Cost</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($components as $c): ?>
            <tr>
              <td>
                <strong><?= e($c['item_code']) ?></strong>
                <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($c['item_name']) ?></div>
              </td>
              <td><strong><?= format_qty($c['quantity']) ?></strong></td>
              <td><?= e($c['unit_symbol']) ?></td>
              <td><?= format_qty($c['wastage_percent']) ?>%</td>
              <td><?= format_currency($c['unit_cost']) ?></td>
              <td style="font-weight: 600;"><?= format_currency($c['subtotal_cost']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if (!empty($bom['routing_instructions'])): ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">Routing & Shopfloor Instructions</h2>
  </div>
  <div class="card-body">
    <pre style="font-family: inherit; white-space: pre-wrap; font-size: 0.875rem; color: var(--text-main); line-height: 1.6;"><?= e($bom['routing_instructions']) ?></pre>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
