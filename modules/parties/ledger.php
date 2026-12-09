<?php
$page_title = 'Counterparty Statement of Account';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('parties', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$party_id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM parties WHERE id = ? AND company_id = ?");
$stmt->execute([$party_id, $company_id]);
$party = $stmt->fetch();

if (!$party) {
    set_flash('error', "Party not found.");
    redirect(APP_URL . "/modules/parties/index.php");
}

$from_date = trim($_GET['from_date'] ?? date('Y-01-01'));
$to_date   = trim($_GET['to_date'] ?? date('Y-m-d'));

// 1. Gather all transactions related to this party
// Purchases (Bills / Payables to Supplier)
$poStmt = $db->prepare("
    SELECT 
        po_date as txn_date,
        'Purchase Order' as txn_type,
        po_number as doc_number,
        CONCAT('PO for procurement - Status: ', UPPER(status)) as description,
        0.00 as debit,
        grand_total as credit
    FROM purchase_orders
    WHERE company_id = ? AND supplier_id = ?
");
$poStmt->execute([$company_id, $party_id]);
$purchases = $poStmt->fetchAll();

// Sales (Receivables from Customer)
$soStmt = $db->prepare("
    SELECT 
        order_date as txn_date,
        'Sales Order' as txn_type,
        so_number as doc_number,
        CONCAT('Sales Order fulfillment - Status: ', UPPER(status)) as description,
        grand_total as debit,
        0.00 as credit
    FROM sales_orders
    WHERE company_id = ? AND customer_id = ?
");
$soStmt->execute([$company_id, $party_id]);
$sales = $soStmt->fetchAll();

// Sales Invoices
$invStmt = $db->prepare("
    SELECT 
        invoice_date as txn_date,
        'Sales Invoice' as txn_type,
        invoice_number as doc_number,
        CONCAT('Commercial Invoice - Status: ', UPPER(status)) as description,
        grand_total as debit,
        0.00 as credit
    FROM sales_invoices
    WHERE company_id = ? AND customer_id = ?
");
$invStmt->execute([$company_id, $party_id]);
$invoices = $invStmt->fetchAll();

// Payments to Supplier (Debits in Party Ledger - reducing payable)
$pmtStmt = $db->prepare("
    SELECT 
        payment_date as txn_date,
        'Supplier Payment' as txn_type,
        voucher_no as doc_number,
        CONCAT('Payment via ', UPPER(REPLACE(payment_method, '_', ' ')), 
               IF(reference_no IS NOT NULL AND reference_no != '', CONCAT(' (Ref: ', reference_no, ')'), ''),
               IF(bank_name IS NOT NULL AND bank_name != '', CONCAT(' [', bank_name, ']'), ''),
               IF(notes IS NOT NULL AND notes != '', CONCAT(' - ', notes), '')) as description,
        amount as debit,
        0.00 as credit
    FROM payments
    WHERE company_id = ? AND party_id = ? AND payment_type = 'payment'
");
$pmtStmt->execute([$company_id, $party_id]);
$payments = $pmtStmt->fetchAll();

// Receipts from Customer (Credits in Party Ledger - reducing receivable)
$recStmt = $db->prepare("
    SELECT 
        payment_date as txn_date,
        'Customer Receipt' as txn_type,
        voucher_no as doc_number,
        CONCAT('Receipt via ', UPPER(REPLACE(payment_method, '_', ' ')), 
               IF(reference_no IS NOT NULL AND reference_no != '', CONCAT(' (Ref: ', reference_no, ')'), ''),
               IF(bank_name IS NOT NULL AND bank_name != '', CONCAT(' [', bank_name, ']'), ''),
               IF(notes IS NOT NULL AND notes != '', CONCAT(' - ', notes), '')) as description,
        0.00 as debit,
        amount as credit
    FROM payments
    WHERE company_id = ? AND party_id = ? AND payment_type = 'receipt'
");
$recStmt->execute([$company_id, $party_id]);
$receipts = $recStmt->fetchAll();

// Combine and sort chronologically
$all_txns = array_merge($purchases, $sales, $invoices, $payments, $receipts);
usort($all_txns, function($a, $b) {
    return strtotime($a['txn_date']) <=> strtotime($b['txn_date']);
});

// Calculate Opening Balance prior to $from_date
$opening_balance = (float)$party['opening_balance'];
$filtered_txns = [];
$total_debit = 0.0;
$total_credit = 0.0;

foreach ($all_txns as $t) {
    $t_date = substr($t['txn_date'], 0, 10);
    $dr = (float)$t['debit'];
    $cr = (float)$t['credit'];

    if ($t_date < $from_date) {
        $opening_balance += ($dr - $cr);
    } elseif ($t_date <= $to_date) {
        $total_debit += $dr;
        $total_credit += $cr;
        $filtered_txns[] = $t;
    }
}

// Running balance calculation
$running = $opening_balance;
foreach ($filtered_txns as &$t) {
    $running += ((float)$t['debit'] - (float)$t['credit']);
    $t['running_balance'] = $running;
}
unset($t);

$closing_balance = $running;

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Statement of Account: <?= e($party['party_name']) ?></h1>
    <p class="page-subtitle">
      Code: <code><?= e($party['party_code']) ?></code> &bull; 
      Type: <strong><?= ucfirst(e($party['party_type'])) ?></strong> &bull; 
      Phone: <?= e($party['phone'] ?: 'N/A') ?>
    </p>
  </div>
  <div class="page-actions">
    <?php if (in_array($party['party_type'], ['supplier', 'both'])): ?>
      <a href="<?= APP_URL ?>/modules/payments/create.php?type=payment&party_id=<?= $party['id'] ?>" class="btn btn-primary">
        <span>💳 Pay Supplier</span>
      </a>
    <?php endif; ?>
    <?php if (in_array($party['party_type'], ['customer', 'both'])): ?>
      <a href="<?= APP_URL ?>/modules/payments/create.php?type=receipt&party_id=<?= $party['id'] ?>" class="btn btn-success">
        <span>💵 Receive Payment</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/parties/print_statement.php?id=<?= $party['id'] ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>" target="_blank" class="btn btn-secondary">
      <span>🖨️ Print Statement</span>
    </a>
    <?php if (has_permission('parties', 'edit')): ?>
      <a href="<?= APP_URL ?>/modules/parties/edit.php?id=<?= $party['id'] ?>" class="btn btn-secondary">
        <span>✏️ Edit Profile</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/parties/index.php" class="btn btn-secondary">
      <span>⬅ Back to Directory</span>
    </a>
  </div>
</div>

<!-- Date Filter Form -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body">
    <form method="GET" action="<?= APP_URL ?>/modules/parties/ledger.php" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
      <input type="hidden" name="id" value="<?= $party['id'] ?>">

      <div>
        <label class="form-label" style="font-size:0.8rem; margin-bottom:0.25rem;">From Date</label>
        <input type="date" name="from_date" value="<?= e($from_date) ?>" class="form-control">
      </div>

      <div>
        <label class="form-label" style="font-size:0.8rem; margin-bottom:0.25rem;">To Date</label>
        <input type="date" name="to_date" value="<?= e($to_date) ?>" class="form-control">
      </div>

      <button type="submit" class="btn btn-primary" style="height: 38px;">Generate Statement</button>
    </form>
  </div>
</div>

<!-- Summary KPIs -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-title">Opening Balance (as of <?= format_date($from_date) ?>)</div>
    <div class="kpi-value"><?= format_currency(abs($opening_balance)) ?></div>
    <div class="kpi-subtext"><?= ($opening_balance >= 0) ? 'Debit (Receivable)' : 'Credit (Payable)' ?></div>
  </div>

  <div class="kpi-card info">
    <div class="kpi-title">Period Debits (Sales / Charges)</div>
    <div class="kpi-value"><?= format_currency($total_debit) ?></div>
    <div class="kpi-subtext">Total debited to account</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-title">Period Credits (Purchases / Receipts)</div>
    <div class="kpi-value"><?= format_currency($total_credit) ?></div>
    <div class="kpi-subtext">Total credited to account</div>
  </div>

  <div class="kpi-card <?= ($closing_balance > 0) ? 'danger' : 'success' ?>">
    <div class="kpi-title">Closing Balance (as of <?= format_date($to_date) ?>)</div>
    <div class="kpi-value"><?= format_currency(abs($closing_balance)) ?></div>
    <div class="kpi-subtext">
      <strong><?= ($closing_balance >= 0) ? 'Debit (Net Receivable)' : 'Credit (Net Payable)' ?></strong>
    </div>
  </div>
</div>

<!-- Transaction Ledger Table -->
<div class="card">
  <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
    <h2 class="card-title">Chronological Statement of Transactions</h2>
    <span class="badge badge-info"><?= count($filtered_txns) ?> Records</span>
  </div>
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Type</th>
            <th>Document #</th>
            <th>Description & Reference</th>
            <th style="text-align: right;">Debit (Dr)</th>
            <th style="text-align: right;">Credit (Cr)</th>
            <th style="text-align: right;">Running Balance</th>
          </tr>
        </thead>
        <tbody>
          <!-- Initial Row: Opening Balance -->
          <tr style="background: #f8fafc; font-weight: 600;">
            <td><?= format_date($from_date) ?></td>
            <td colspan="3"><em>Opening Balance B/F</em></td>
            <td style="text-align: right;"><?= ($opening_balance > 0) ? format_currency($opening_balance) : '-' ?></td>
            <td style="text-align: right;"><?= ($opening_balance < 0) ? format_currency(abs($opening_balance)) : '-' ?></td>
            <td style="text-align: right; font-weight: 700;">
              <?= format_currency(abs($opening_balance)) ?> <?= ($opening_balance >= 0) ? 'Dr' : 'Cr' ?>
            </td>
          </tr>

          <?php if (empty($filtered_txns)): ?>
            <tr>
              <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                No commercial transactions recorded within this date range.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($filtered_txns as $t): ?>
              <tr>
                <td><?= format_date($t['txn_date']) ?></td>
                <td>
                  <span class="badge <?= ($t['debit'] > 0) ? 'badge-primary' : 'badge-warning' ?>">
                    <?= e($t['txn_type']) ?>
                  </span>
                </td>
                <td><strong><?= e($t['doc_number']) ?></strong></td>
                <td><?= e($t['description']) ?></td>
                <td style="text-align: right; font-weight: 600; color: <?= ($t['debit'] > 0) ? 'var(--text-main)' : 'var(--text-muted)' ?>;">
                  <?= ($t['debit'] > 0) ? format_currency($t['debit']) : '-' ?>
                </td>
                <td style="text-align: right; font-weight: 600; color: <?= ($t['credit'] > 0) ? 'var(--text-main)' : 'var(--text-muted)' ?>;">
                  <?= ($t['credit'] > 0) ? format_currency($t['credit']) : '-' ?>
                </td>
                <td style="text-align: right; font-weight: 700; color: <?= ($t['running_balance'] >= 0) ? 'var(--danger)' : 'var(--success)' ?>;">
                  <?= format_currency(abs($t['running_balance'])) ?> <?= ($t['running_balance'] >= 0) ? 'Dr' : 'Cr' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
        <tfoot>
          <tr style="background: #f1f5f9; font-weight: 700;">
            <td colspan="4" style="text-align: right;">Total Movement & Final Net Balance:</td>
            <td style="text-align: right;"><?= format_currency($total_debit) ?></td>
            <td style="text-align: right;"><?= format_currency($total_credit) ?></td>
            <td style="text-align: right; color: <?= ($closing_balance >= 0) ? 'var(--danger)' : 'var(--success)' ?>;">
              <?= format_currency(abs($closing_balance)) ?> <?= ($closing_balance >= 0) ? 'Dr' : 'Cr' ?>
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
