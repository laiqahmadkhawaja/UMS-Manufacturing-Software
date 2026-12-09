<?php
$page_title = 'Bill of Materials (BOM)';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('bom', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$stmt = $db->prepare("
    SELECT b.*, i.item_code, i.item_name, u.unit_symbol,
           (SELECT COUNT(*) FROM bom_components WHERE bom_id = b.id) as component_count
    FROM boms b
    JOIN items i ON b.output_item_id = i.id
    JOIN units u ON b.output_unit_id = u.id
    WHERE b.company_id = ?
    ORDER BY b.id DESC
");
$stmt->execute([$company_id]);
$boms = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Bill of Materials (BOM) Management</h1>
    <p class="page-subtitle">Manufacturing recipes defining component requirements, wastage tolerances, and estimated costs</p>
  </div>
  <?php if (has_permission('bom', 'create')): ?>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/bom/create.php" class="btn btn-primary">
      <span>➕ Create New BOM</span>
    </a>
  </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>BOM Number</th>
            <th>Output Product</th>
            <th>Output Qty</th>
            <th>Version</th>
            <th>Components</th>
            <th>Estimated Unit Cost</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($boms)): ?>
            <tr>
              <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No Bill of Materials configured yet.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($boms as $b): ?>
              <tr>
                <td>
                  <strong><a href="<?= APP_URL ?>/modules/bom/view.php?id=<?= $b['id'] ?>"><?= e($b['bom_number']) ?></a></strong>
                </td>
                <td>
                  <strong><?= e($b['item_code']) ?></strong>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($b['item_name']) ?></div>
                </td>
                <td><?= format_qty($b['output_qty']) ?> <?= e($b['unit_symbol']) ?></td>
                <td><span class="badge badge-secondary">v<?= e($b['bom_version']) ?></span></td>
                <td><span class="badge badge-info"><?= $b['component_count'] ?> items</span></td>
                <td style="font-weight: 700; color: var(--text-main);">
                  <?= format_currency($b['total_estimated_cost']) ?>
                </td>
                <td>
                  <span class="badge badge-success"><?= strtoupper(e($b['status'])) ?></span>
                </td>
                <td>
                  <div style="display: flex; gap: 0.35rem;">
                    <a href="<?= APP_URL ?>/modules/bom/view.php?id=<?= $b['id'] ?>" class="btn btn-sm btn-secondary">View</a>
                    <?php if (has_permission('bom', 'edit')): ?>
                      <a href="<?= APP_URL ?>/modules/bom/edit.php?id=<?= $b['id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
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
