<?php
$page_title = 'Payments & Receipts';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!has_permission('payments', 'view') && !has_permission('parties', 'view') && !has_permission('accounts', 'view')) {
    require_permission('payments', 'view');
}

$db = get_db_connection();
$company_id = current_company_id();

// Handle deletion of payment voucher
if (isset($_GET['delete_id'])) {
    if (!has_permission('payments', 'delete') && !has_permission('parties', 'delete') && !has_permission('accounts', 'post')) {
        set_flash('error', "Access denied. Missing permission to delete payments.");
        redirect(APP_URL . "/modules/payments/index.php");
    }

    validate_csrf_request();
    $del_id = (int)$_GET['delete_id'];

    $stmt = $db->prepare("SELECT * FROM payments WHERE id = ? AND company_id = ?");
    $stmt->execute([$del_id, $company_id]);
    $pmt = $stmt->fetch();

    if ($pmt) {
        $db->beginTransaction();
        try {
            $del = $db->prepare("DELETE FROM payments WHERE id = ? AND company_id = ?");
            $del->execute([$del_id, $company_id]);

            // Sync party balance automatically
            sync_party_balance($pmt['party_id'], $company_id);

            $db->commit();
            log_audit('payments', 'delete', $del_id, "Deleted {$pmt['payment_type']} voucher {$pmt['voucher_no']} for party #{$pmt['party_id']} amount {$pmt['amount']}");
            set_flash('success', "Transaction {$pmt['voucher_no']} was cancelled and deleted successfully.");
        } catch (Exception $e) {
            $db->rollBack();
            set_flash('error', "Failed to delete transaction: " . $e->getMessage());
        }
    }
    redirect(APP_URL . "/modules/payments/index.php");
}

// Filters
$type_filter   = trim($_GET['type'] ?? '');
$party_filter  = (int)($_GET['party_id'] ?? 0);
$method_filter = trim($_GET['method'] ?? '');
$from_date     = trim($_GET['from_date'] ?? date('Y-m-01'));
$to_date       = trim($_GET['to_date'] ?? date('Y-m-d'));
$search        = trim($_GET['q'] ?? '');

$query = "
    SELECT p.*, pt.party_name, pt.party_code, pt.party_type, u.full_name as user_name
    FROM payments p
    JOIN parties pt ON p.party_id = pt.id
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.company_id = ?
";
$params = [$company_id];

if (!empty($type_filter)) {
    $query .= " AND p.payment_type = ?";
    $params[] = $type_filter;
}

if ($party_filter > 0) {
    $query .= " AND p.party_id = ?";
    $params[] = $party_filter;
}

if (!empty($method_filter)) {
    $query .= " AND p.payment_method = ?";
    $params[] = $method_filter;
}

if (!empty($from_date)) {
    $query .= " AND p.payment_date >= ?";
    $params[] = $from_date;
}

if (!empty($to_date)) {
    $query .= " AND p.payment_date <= ?";
    $params[] = $to_date;
}

if (!empty($search)) {
    $query .= " AND (p.voucher_no LIKE ? OR p.reference_no LIKE ? OR p.bank_name LIKE ? OR pt.party_name LIKE ? OR pt.party_code LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query .= " ORDER BY p.payment_date DESC, p.id DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// KPI Calculations
$kpiStmt = $db->prepare("
    SELECT 
        COALESCE(SUM(CASE WHEN payment_type = 'payment' THEN amount ELSE 0 END), 0) as total_payments,
        COALESCE(SUM(CASE WHEN payment_type = 'receipt' THEN amount ELSE 0 END), 0) as total_receipts,
        COUNT(*) as total_count
    FROM payments 
    WHERE company_id = ?
      AND payment_date BETWEEN ? AND ?
");
$kpiStmt->execute([$company_id, $from_date ?: '2000-01-01', $to_date ?: '2099-12-31']);
$kpis = $kpiStmt->fetch();

$total_outflow = (float)($kpis['total_payments'] ?? 0);
$total_inflow  = (float)($kpis['total_receipts'] ?? 0);
$net_flow      = $total_inflow - $total_outflow;

// Fetch all parties for filter dropdown
$parties_list = $db->query("SELECT id, party_name, party_code, party_type FROM parties WHERE company_id = {$company_id} ORDER BY party_name ASC")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Payments & Receipts Vouchers</h1>
    <p class="page-subtitle">Disburse payments to suppliers, record customer collections, and manage counterparty balances</p>
  </div>
  <div class="page-actions" style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <a href="<?= APP_URL ?>/modules/payments/create.php?type=payment" class="btn btn-primary">
      <span>💳 Pay Supplier (Outflow)</span>
    </a>
    <a href="<?= APP_URL ?>/modules/payments/create.php?type=receipt" class="btn btn-success">
      <span>💵 Receive Payment (Inflow)</span>
    </a>
  </div>
</div>

<!-- KPI Cards -->
<div class="kpi-grid">
  <div class="kpi-card danger">
    <div class="kpi-title">Supplier Payments Outflow</div>
    <div class="kpi-value"><?= format_currency($total_outflow) ?></div>
    <div class="kpi-subtext">Total disbursed to vendors</div>
  </div>

  <div class="kpi-card success">
    <div class="kpi-title">Customer Receipts Inflow</div>
    <div class="kpi-value"><?= format_currency($total_inflow) ?></div>
    <div class="kpi-subtext">Total collected from clients</div>
  </div>

  <div class="kpi-card <?= ($net_flow >= 0) ? 'info' : 'warning' ?>">
    <div class="kpi-title">Net Commercial Cash Flow</div>
    <div class="kpi-value"><?= format_currency(abs($net_flow)) ?></div>
    <div class="kpi-subtext">
      <strong><?= ($net_flow >= 0) ? 'Net Inflow (+)' : 'Net Outflow (-)' ?></strong> (Selected Period)
    </div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Total Vouchers</div>
    <div class="kpi-value"><?= (int)($kpis['total_count'] ?? 0) ?></div>
    <div class="kpi-subtext">Recorded transactions</div>
  </div>
</div>

<!-- Filter Toolbar -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/modules/payments/index.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end;">
      
      <div>
        <label class="form-label" style="font-size:0.75rem; margin-bottom:0.25rem;">Search</label>
        <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Voucher #, Ref #, Bank..." style="min-width: 180px;">
      </div>

      <div>
        <label class="form-label" style="font-size:0.75rem; margin-bottom:0.25rem;">Voucher Type</label>
        <select name="type" class="form-select" style="min-width: 150px;">
          <option value="">-- All Types --</option>
          <option value="payment" <?= ($type_filter === 'payment') ? 'selected' : '' ?>>Payment to Supplier</option>
          <option value="receipt" <?= ($type_filter === 'receipt') ? 'selected' : '' ?>>Receipt from Customer</option>
        </select>
      </div>

      <div>
        <label class="form-label" style="font-size:0.75rem; margin-bottom:0.25rem;">Counterparty</label>
        <select name="party_id" class="form-select" style="min-width: 190px;">
          <option value="">-- All Parties --</option>
          <?php foreach ($parties_list as $p): ?>
            <option value="<?= $p['id'] ?>" <?= ($party_filter == $p['id']) ? 'selected' : '' ?>>
              <?= e($p['party_name']) ?> (<?= e($p['party_code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="form-label" style="font-size:0.75rem; margin-bottom:0.25rem;">Payment Method</label>
        <select name="method" class="form-select" style="min-width: 140px;">
          <option value="">-- All Methods --</option>
          <option value="cash" <?= ($method_filter === 'cash') ? 'selected' : '' ?>>Cash</option>
          <option value="bank_transfer" <?= ($method_filter === 'bank_transfer') ? 'selected' : '' ?>>Bank Transfer</option>
          <option value="cheque" <?= ($method_filter === 'cheque') ? 'selected' : '' ?>>Cheque</option>
          <option value="online" <?= ($method_filter === 'online') ? 'selected' : '' ?>>Online / Digital</option>
          <option value="other" <?= ($method_filter === 'other') ? 'selected' : '' ?>>Other</option>
        </select>
      </div>

      <div>
        <label class="form-label" style="font-size:0.75rem; margin-bottom:0.25rem;">From</label>
        <input type="date" name="from_date" value="<?= e($from_date) ?>" class="form-control">
      </div>

      <div>
        <label class="form-label" style="font-size:0.75rem; margin-bottom:0.25rem;">To</label>
        <input type="date" name="to_date" value="<?= e($to_date) ?>" class="form-control">
      </div>

      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-secondary">Filter</button>
        <?php if (!empty($search) || !empty($type_filter) || $party_filter > 0 || !empty($method_filter) || !empty($_GET['from_date'])): ?>
          <a href="<?= APP_URL ?>/modules/payments/index.php" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Transactions Table -->
<div class="card">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h2 class="card-title">Commercial Cash Movement Log</h2>
    <span class="badge badge-info"><?= count($transactions) ?> Vouchers</span>
  </div>
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Voucher #</th>
            <th>Date</th>
            <th>Transaction Type</th>
            <th>Counterparty</th>
            <th>Payment Method</th>
            <th>Reference / Notes</th>
            <th style="text-align: right;">Amount</th>
            <th>Recorded By</th>
            <th style="text-align: right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($transactions)): ?>
            <tr>
              <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No payment or receipt vouchers found matching your filter criteria.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($transactions as $t): ?>
              <tr>
                <td>
                  <a href="<?= APP_URL ?>/modules/payments/print_voucher.php?id=<?= $t['id'] ?>" target="_blank" style="font-weight: 700; color: var(--primary);">
                    <?= e($t['voucher_no']) ?>
                  </a>
                </td>
                <td><?= format_date($t['payment_date']) ?></td>
                <td>
                  <?php if ($t['payment_type'] === 'payment'): ?>
                    <span class="badge badge-primary">💳 Supplier Payment</span>
                  <?php else: ?>
                    <span class="badge badge-success">💵 Customer Receipt</span>
                  <?php endif; ?>
                </td>
                <td>
                  <a href="<?= APP_URL ?>/modules/parties/ledger.php?id=<?= $t['party_id'] ?>" style="font-weight:600;" title="View Party Ledger">
                    <?= e($t['party_name']) ?>
                  </a>
                  <div style="font-size:0.75rem; color:var(--text-muted);">
                    <?= e($t['party_code']) ?> &bull; <?= ucfirst(e($t['party_type'])) ?>
                  </div>
                </td>
                <td>
                  <span style="font-size: 0.85rem; font-weight: 600; text-transform: capitalize;">
                    <?= str_replace('_', ' ', e($t['payment_method'])) ?>
                  </span>
                  <?php if ($t['bank_name']): ?>
                    <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($t['bank_name']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($t['reference_no']): ?>
                    <span style="font-weight: 600;">Ref: <?= e($t['reference_no']) ?></span>
                  <?php endif; ?>
                  <?php if ($t['notes']): ?>
                    <div style="font-size: 0.75rem; color: var(--text-muted);"><?= e($t['notes']) ?></div>
                  <?php endif; ?>
                  <?php if (!$t['reference_no'] && !$t['notes']): ?>
                    <span style="color:var(--text-muted);">-</span>
                  <?php endif; ?>
                </td>
                <td style="text-align: right; font-weight: 700; font-size: 0.95rem; color: <?= ($t['payment_type'] === 'payment') ? 'var(--danger)' : 'var(--success)' ?>;">
                  <?= ($t['payment_type'] === 'payment') ? '- ' : '+ ' ?>
                  <?= format_currency($t['amount']) ?>
                </td>
                <td>
                  <span style="font-size:0.8rem; color:var(--text-muted);"><?= e($t['user_name'] ?: 'System') ?></span>
                </td>
                <td style="text-align: right;">
                  <div style="display: inline-flex; gap: 0.35rem; justify-content: flex-end;">
                    <a href="<?= APP_URL ?>/modules/payments/print_voucher.php?id=<?= $t['id'] ?>" target="_blank" class="btn btn-sm btn-secondary" title="Print Payment Voucher">
                      🖨️ Voucher
                    </a>
                    <a href="<?= APP_URL ?>/modules/parties/ledger.php?id=<?= $t['party_id'] ?>" class="btn btn-sm btn-info" title="View Statement of Account / Ledger">
                      Ledger
                    </a>
                    <?php if (has_permission('payments', 'delete') || has_permission('parties', 'delete') || has_permission('accounts', 'post')): ?>
                      <a href="<?= APP_URL ?>/modules/payments/index.php?delete_id=<?= $t['id'] ?>&csrf_token=<?= e(csrf_token()) ?>" 
                         class="btn btn-sm btn-danger" 
                         onclick="return confirm('Cancel and delete voucher <?= e(addslashes($t['voucher_no'])) ?> of <?= format_currency($t['amount']) ?>? The counterparty balance will be restored.');"
                         title="Cancel / Delete Voucher">
                        ✕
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
