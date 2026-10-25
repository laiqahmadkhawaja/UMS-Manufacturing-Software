<?php
$page_title = 'Purchase Management';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('purchases', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$stmt = $db->prepare("
    SELECT po.*, p.party_name as supplier_name, p.party_code as supplier_code,
           w.warehouse_name, usr.full_name as created_by_name
    FROM purchase_orders po
    JOIN parties p ON po.supplier_id = p.id
    JOIN warehouses w ON po.warehouse_id = w.id
    LEFT JOIN users usr ON po.created_by = usr.id
    WHERE po.company_id = ?
    ORDER BY po.id DESC
");
$stmt->execute([$company_id]);
$orders = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Purchases & Goods Receipts</h1>
    <p class="page-subtitle">Manage raw material procurement, supplier orders, and GRN inventory receipts</p>
  </div>
  <?php if (has_permission('purchases', 'create')): ?>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/purchases/create.php" class="btn btn-primary">
      <span>➕ Create Purchase Order</span>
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
            <th>PO Number</th>
            <th>Date</th>
            <th>Supplier</th>
            <th>Warehouse</th>
            <th>Grand Total</th>
            <th>Status</th>
            <th>Delivery Due</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($orders)): ?>
            <tr>
              <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No purchase orders recorded yet.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($orders as $po): ?>
              <tr>
                <td><strong><?= e($po['po_number']) ?></strong></td>
                <td><?= format_date($po['po_date']) ?></td>
                <td>
                  <strong><?= e($po['supplier_name']) ?></strong>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($po['supplier_code']) ?></div>
                </td>
                <td><?= e($po['warehouse_name']) ?></td>
                <td style="font-weight: 700;"><?= format_currency($po['grand_total']) ?></td>
                <td>
                  <span class="badge badge-info"><?= strtoupper(str_replace('_', ' ', $po['status'])) ?></span>
                </td>
                <td><?= format_date($po['delivery_due_date']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
