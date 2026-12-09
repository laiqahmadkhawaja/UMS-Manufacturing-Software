<?php
$page_title = 'Sales Management';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('sales', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$stmt = $db->prepare("
    SELECT so.*, p.party_name as customer_name, p.party_code as customer_code,
           usr.full_name as created_by_name
    FROM sales_orders so
    JOIN parties p ON so.customer_id = p.id
    LEFT JOIN users usr ON so.created_by = usr.id
    WHERE so.company_id = ?
    ORDER BY so.id DESC
");
$stmt->execute([$company_id]);
$orders = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Sales Orders & Commercial Fulfillment</h1>
    <p class="page-subtitle">Track customer orders, sales contracts, dispatch commitments, and billing</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/parties/index.php?type=customer" class="btn btn-secondary">
      <span>👥 Customer Directory</span>
    </a>
    <?php if (has_permission('sales', 'create')): ?>
    <a href="<?= APP_URL ?>/modules/sales/create.php" class="btn btn-primary">
      <span>➕ Create Sales Order</span>
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Order #</th>
            <th>Date</th>
            <th>Customer</th>
            <th>Grand Total</th>
            <th>Status</th>
            <th>Delivery Schedule</th>
            <th>Sales Representative</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($orders)): ?>
            <tr>
              <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No customer sales orders found.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($orders as $so): ?>
              <tr>
                <td><strong><?= e($so['so_number']) ?></strong></td>
                <td><?= format_date($so['order_date']) ?></td>
                <td>
                  <strong><a href="<?= APP_URL ?>/modules/parties/ledger.php?id=<?= $so['customer_id'] ?>"><?= e($so['customer_name']) ?></a></strong>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($so['customer_code']) ?></div>
                </td>
                <td style="font-weight: 700;"><?= format_currency($so['grand_total']) ?></td>
                <td>
                  <span class="badge badge-info"><?= strtoupper(str_replace('_', ' ', $so['status'])) ?></span>
                </td>
                <td><?= format_date($so['delivery_date']) ?></td>
                <td><?= e($so['created_by_name'] ?: 'System') ?></td>
                <td>
                  <div style="display: inline-flex; gap: 0.35rem;">
                    <a href="<?= APP_URL ?>/modules/sales/print_order.php?id=<?= $so['id'] ?>" target="_blank" class="btn btn-sm btn-primary" title="Print Sales Order on New Page">
                      🖨️ Print
                    </a>
                    <a href="<?= APP_URL ?>/modules/payments/create.php?type=receipt&party_id=<?= $so['customer_id'] ?>&ref=<?= urlencode($so['so_number']) ?>" class="btn btn-sm btn-success" title="Receive Customer Payment against this Order">
                      💵 Receive
                    </a>
                    <a href="<?= APP_URL ?>/modules/parties/ledger.php?id=<?= $so['customer_id'] ?>" class="btn btn-sm btn-secondary" title="View Customer Ledger">
                      Ledger
                    </a>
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
