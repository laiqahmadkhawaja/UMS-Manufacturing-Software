<?php
$page_title = 'Suppliers & Customers';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('parties', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// Handle Delete
if (isset($_REQUEST['delete_id'])) {
    validate_csrf_request();
    require_permission('parties', 'delete');

    $del_id = (int)$_REQUEST['delete_id'];

    // Check usage in purchase_orders, sales_orders, sales_invoices, goods_receipts
    $chkPO = $db->prepare("SELECT COUNT(*) FROM purchase_orders WHERE supplier_id = ? AND company_id = ?");
    $chkPO->execute([$del_id, $company_id]);
    $po_count = (int)$chkPO->fetchColumn();

    $chkSO = $db->prepare("SELECT COUNT(*) FROM sales_orders WHERE customer_id = ? AND company_id = ?");
    $chkSO->execute([$del_id, $company_id]);
    $so_count = (int)$chkSO->fetchColumn();

    if ($po_count > 0 || $so_count > 0) {
        set_flash('error', "Cannot delete party: Associated with {$po_count} purchase order(s) and {$so_count} sales order(s). Consider deactivating instead.");
    } else {
        $del = $db->prepare("DELETE FROM parties WHERE id = ? AND company_id = ?");
        $del->execute([$del_id, $company_id]);
        log_audit('parties', 'delete', $del_id, "Deleted party ID {$del_id}");
        set_flash('success', "Party deleted successfully.");
    }
    redirect(APP_URL . "/modules/parties/index.php");
}

// Handle Status Toggle
if (isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    validate_csrf_request();
    require_permission('parties', 'edit');

    $party_id = (int)($_POST['party_id'] ?? 0);
    $stmt = $db->prepare("SELECT status FROM parties WHERE id = ? AND company_id = ?");
    $stmt->execute([$party_id, $company_id]);
    $curr = $stmt->fetch();

    if ($curr) {
        $new_status = ($curr['status'] === 'active') ? 'inactive' : 'active';
        $upd = $db->prepare("UPDATE parties SET status = ?, updated_at = NOW() WHERE id = ? AND company_id = ?");
        $upd->execute([$new_status, $party_id, $company_id]);
        set_flash('success', "Party status updated to " . ucfirst($new_status));
    }
    redirect(APP_URL . "/modules/parties/index.php");
}

// Filters
$type_filter = trim($_GET['type'] ?? '');
$search      = trim($_GET['q'] ?? '');
$status_filter = trim($_GET['status'] ?? '');

$query = "SELECT * FROM parties WHERE company_id = ?";
$params = [$company_id];

if (!empty($type_filter)) {
    if ($type_filter === 'supplier') {
        $query .= " AND party_type IN ('supplier', 'both')";
    } elseif ($type_filter === 'customer') {
        $query .= " AND party_type IN ('customer', 'both')";
    } else {
        $query .= " AND party_type = ?";
        $params[] = $type_filter;
    }
}

if (!empty($status_filter)) {
    $query .= " AND status = ?";
    $params[] = $status_filter;
}

if (!empty($search)) {
    $query .= " AND (party_code LIKE ? OR party_name LIKE ? OR phone LIKE ? OR tax_number LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query .= " ORDER BY party_name ASC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$parties = $stmt->fetchAll();

// KPI counts
$countsStmt = $db->prepare("
    SELECT 
        COUNT(*) as total_parties,
        SUM(CASE WHEN party_type IN ('supplier', 'both') THEN 1 ELSE 0 END) as supplier_count,
        SUM(CASE WHEN party_type IN ('customer', 'both') THEN 1 ELSE 0 END) as customer_count,
        SUM(current_balance) as net_balance
    FROM parties WHERE company_id = ? AND status = 'active'
");
$countsStmt->execute([$company_id]);
$kpis = $countsStmt->fetch();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Suppliers & Customers Directory</h1>
    <p class="page-subtitle">Commercial counterparties, contact profiles, credit limits, and running account balances</p>
  </div>
  <?php if (has_permission('parties', 'create')): ?>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/parties/create.php" class="btn btn-primary">
      <span>➕ Register New Party</span>
    </a>
  </div>
  <?php endif; ?>
</div>

<!-- KPI Cards -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-title">Total Active Counterparties</div>
    <div class="kpi-value"><?= (int)($kpis['total_parties'] ?? 0) ?></div>
    <div class="kpi-subtext">Registered Legal Entities</div>
  </div>
  <div class="kpi-card info">
    <div class="kpi-title">Suppliers / Vendors</div>
    <div class="kpi-value"><?= (int)($kpis['supplier_count'] ?? 0) ?></div>
    <div class="kpi-subtext"><a href="<?= APP_URL ?>/modules/parties/index.php?type=supplier" style="color:var(--info);">View All Suppliers &rarr;</a></div>
  </div>
  <div class="kpi-card success">
    <div class="kpi-title">Customers / Clients</div>
    <div class="kpi-value"><?= (int)($kpis['customer_count'] ?? 0) ?></div>
    <div class="kpi-subtext"><a href="<?= APP_URL ?>/modules/parties/index.php?type=customer" style="color:var(--success);">View All Customers &rarr;</a></div>
  </div>
</div>

<!-- Filter & Search Toolbar -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/modules/parties/index.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center;">
      <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Search Code, Name, Phone, NTN..." style="max-width: 280px;">
      
      <select name="type" class="form-select" style="max-width: 180px;">
        <option value="">-- All Types --</option>
        <option value="supplier" <?= ($type_filter === 'supplier') ? 'selected' : '' ?>>Suppliers Only</option>
        <option value="customer" <?= ($type_filter === 'customer') ? 'selected' : '' ?>>Customers Only</option>
        <option value="both" <?= ($type_filter === 'both') ? 'selected' : '' ?>>Both (Vendor & Client)</option>
        <option value="subcontractor" <?= ($type_filter === 'subcontractor') ? 'selected' : '' ?>>Subcontractors</option>
      </select>

      <select name="status" class="form-select" style="max-width: 150px;">
        <option value="">-- All Statuses --</option>
        <option value="active" <?= ($status_filter === 'active') ? 'selected' : '' ?>>Active Only</option>
        <option value="inactive" <?= ($status_filter === 'inactive') ? 'selected' : '' ?>>Inactive</option>
      </select>

      <button type="submit" class="btn btn-secondary">Filter</button>
      <?php if (!empty($search) || !empty($type_filter) || !empty($status_filter)): ?>
        <a href="<?= APP_URL ?>/modules/parties/index.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Parties Table -->
<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Party Code</th>
            <th>Name & Type</th>
            <th>Contact Person</th>
            <th>Phone / WhatsApp</th>
            <th>Tax / NTN</th>
            <th>Credit Limit</th>
            <th>Current Balance</th>
            <th>Status</th>
            <th style="text-align: right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($parties)): ?>
            <tr>
              <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No parties found matching the filter criteria.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($parties as $p): ?>
              <tr>
                <td><strong><?= e($p['party_code']) ?></strong></td>
                <td>
                  <strong><?= e($p['party_name']) ?></strong>
                  <div>
                    <?php if ($p['party_type'] === 'supplier'): ?>
                      <span class="badge badge-info">Supplier</span>
                    <?php elseif ($p['party_type'] === 'customer'): ?>
                      <span class="badge badge-success">Customer</span>
                    <?php elseif ($p['party_type'] === 'both'): ?>
                      <span class="badge badge-warning">Supplier & Customer</span>
                    <?php else: ?>
                      <span class="badge badge-secondary"><?= ucfirst(e($p['party_type'])) ?></span>
                    <?php endif; ?>
                  </div>
                </td>
                <td><?= e($p['contact_person'] ?: '-') ?></td>
                <td>
                  <div><?= e($p['phone'] ?: '-') ?></div>
                  <?php if ($p['whatsapp']): ?>
                    <div style="font-size:0.75rem; color:var(--text-muted);">WA: <?= e($p['whatsapp']) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= e($p['tax_number'] ?: '-') ?></td>
                <td>
                  <?= ($p['credit_limit'] > 0) ? format_currency($p['credit_limit']) : '<span style="color:var(--text-muted);">None</span>' ?>
                  <?php if ($p['credit_period_days'] > 0): ?>
                    <div style="font-size:0.75rem; color:var(--text-muted);"><?= (int)$p['credit_period_days'] ?> Days</div>
                  <?php endif; ?>
                </td>
                <td style="font-weight: 700; color: <?= ($p['current_balance'] > 0) ? 'var(--danger)' : (($p['current_balance'] < 0) ? 'var(--success)' : 'inherit') ?>;">
                  <?= format_currency(abs($p['current_balance'])) ?>
                  <span style="font-size:0.75rem; font-weight:normal;"><?= ($p['current_balance'] >= 0) ? 'Dr' : 'Cr' ?></span>
                </td>
                <td>
                  <span class="badge badge-<?= ($p['status'] === 'active') ? 'success' : 'secondary' ?>">
                    <?= ucfirst(e($p['status'])) ?>
                  </span>
                </td>
                <td style="text-align: right;">
                  <div style="display: inline-flex; gap: 0.35rem; justify-content: flex-end;">
                    <?php if (in_array($p['party_type'], ['supplier', 'both'])): ?>
                      <a href="<?= APP_URL ?>/modules/payments/create.php?type=payment&party_id=<?= $p['id'] ?>" class="btn btn-sm btn-primary" title="Record Payment to Supplier">
                        💳 Pay
                      </a>
                    <?php endif; ?>
                    <?php if (in_array($p['party_type'], ['customer', 'both'])): ?>
                      <a href="<?= APP_URL ?>/modules/payments/create.php?type=receipt&party_id=<?= $p['id'] ?>" class="btn btn-sm btn-success" title="Record Receipt from Customer">
                        💵 Receive
                      </a>
                    <?php endif; ?>
                    <a href="<?= APP_URL ?>/modules/parties/ledger.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-info" title="View Statement of Account / Ledger">
                      Ledger
                    </a>
                    <a href="<?= APP_URL ?>/modules/parties/print_statement.php?id=<?= $p['id'] ?>" target="_blank" class="btn btn-sm btn-secondary" title="Print Statement on New Page">
                      🖨️ Print
                    </a>
                    <?php if (has_permission('parties', 'edit')): ?>
                      <a href="<?= APP_URL ?>/modules/parties/edit.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-secondary" title="Edit Counterparty Details">
                        Edit
                      </a>
                    <?php endif; ?>
                    <?php if (has_permission('parties', 'delete')): ?>
                      <a href="<?= APP_URL ?>/modules/parties/index.php?delete_id=<?= $p['id'] ?>&csrf_token=<?= e(csrf_token()) ?>" 
                         class="btn btn-sm btn-danger" 
                         onclick="return confirm('Are you sure you want to delete party <?= e(addslashes($p['party_name'])) ?>?');"
                         title="Delete Party">
                        Delete
                      </a>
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
