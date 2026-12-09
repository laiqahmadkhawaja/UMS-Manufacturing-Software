<?php
/**
 * Printable Statement of Account / Party Ledger
 * Standalone clean print view opened in new page
 */
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('parties', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$party_id = (int)($_GET['id'] ?? 0);

if ($party_id <= 0) {
    die("Invalid party reference.");
}

// Fetch party
$pStmt = $db->prepare("SELECT * FROM parties WHERE id = ? AND company_id = ?");
$pStmt->execute([$party_id, $company_id]);
$party = $pStmt->fetch();
if (!$party) {
    die("Party record not found.");
}

// Fetch company details
$compStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$compStmt->execute([$company_id]);
$company = $compStmt->fetch();

$from_date = trim($_GET['from_date'] ?? date('Y-01-01'));
$to_date   = trim($_GET['to_date'] ?? date('Y-m-d'));

// 1. Purchases (Credits to Supplier)
$poStmt = $db->prepare("
    SELECT 
        po_date as txn_date,
        'Purchase Order' as txn_type,
        po_number as doc_number,
        CONCAT('Procurement Purchase Order (', UPPER(status), ')') as description,
        0.00 as debit,
        grand_total as credit
    FROM purchase_orders
    WHERE company_id = ? AND supplier_id = ? AND status != 'cancelled'
");
$poStmt->execute([$company_id, $party_id]);
$purchases = $poStmt->fetchAll();

// 2. Sales Orders (Debits from Customer)
$soStmt = $db->prepare("
    SELECT 
        order_date as txn_date,
        'Sales Order' as txn_type,
        so_number as doc_number,
        CONCAT('Commercial Sales Contract (', UPPER(status), ')') as description,
        grand_total as debit,
        0.00 as credit
    FROM sales_orders
    WHERE company_id = ? AND customer_id = ? AND status != 'cancelled'
");
$soStmt->execute([$company_id, $party_id]);
$sales = $soStmt->fetchAll();

// 3. Sales Invoices
$invStmt = $db->prepare("
    SELECT 
        invoice_date as txn_date,
        'Sales Invoice' as txn_type,
        invoice_number as doc_number,
        CONCAT('Commercial Tax Invoice (', UPPER(status), ')') as description,
        grand_total as debit,
        0.00 as credit
    FROM sales_invoices
    WHERE company_id = ? AND customer_id = ? AND status != 'cancelled'
");
$invStmt->execute([$company_id, $party_id]);
$invoices = $invStmt->fetchAll();

// 4. Payments to Supplier (Debits in Party Ledger - reducing payable)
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

// 5. Receipts from Customer (Credits in Party Ledger - reducing receivable)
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

// Calculate Opening Balance prior to from_date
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Statement - <?= e($party['party_name']) ?> (<?= e($party['party_code']) ?>)</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
      font-size: 13px;
      color: #1e293b;
      background: #f1f5f9;
      padding: 20px;
    }
    .no-print-toolbar {
      max-width: 900px;
      margin: 0 auto 20px auto;
      background: #ffffff;
      padding: 12px 20px;
      border-radius: 8px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    }
    .btn {
      padding: 8px 16px;
      font-size: 13px;
      font-weight: 600;
      border-radius: 6px;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      border: 1px solid transparent;
    }
    .btn-primary { background: #2563eb; color: #fff; }
    .btn-primary:hover { background: #1d4ed8; }
    .btn-secondary { background: #e2e8f0; color: #334155; }
    .btn-secondary:hover { background: #cbd5e1; }

    .sheet {
      max-width: 900px;
      margin: 0 auto;
      background: #ffffff;
      padding: 40px;
      border-radius: 8px;
      box-shadow: 0 4px 6px -1px rgba(0,0,0,0.07);
    }

    .header-table { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 18px; margin-bottom: 20px; }
    .company-title { font-size: 24px; font-weight: 800; color: #0f172a; text-transform: uppercase; letter-spacing: 0.04em; }
    .company-sub { font-size: 12px; color: #64748b; margin-top: 4px; line-height: 1.4; }
    .doc-type { font-size: 20px; font-weight: 700; color: #2563eb; text-align: right; text-transform: uppercase; }
    .doc-date { font-size: 12px; color: #64748b; text-align: right; margin-top: 4px; }

    .info-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      margin-bottom: 25px;
      background: #f8fafc;
      padding: 16px;
      border-radius: 6px;
      border: 1px solid #e2e8f0;
    }
    .info-box h3 { font-size: 11px; text-transform: uppercase; color: #64748b; letter-spacing: 0.05em; margin-bottom: 6px; }
    .info-box .party-name { font-size: 16px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
    .info-box p { font-size: 12px; color: #334155; line-height: 1.5; }

    .kpi-row {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 12px;
      margin-bottom: 25px;
    }
    .kpi-item {
      padding: 12px;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      background: #ffffff;
      text-align: center;
    }
    .kpi-item.highlight { background: #eff6ff; border-color: #bfdbfe; }
    .kpi-item .lbl { font-size: 10px; text-transform: uppercase; color: #64748b; font-weight: 600; margin-bottom: 4px; }
    .kpi-item .val { font-size: 16px; font-weight: 700; color: #0f172a; }
    .kpi-item.highlight .val { color: #1d4ed8; font-size: 18px; }

    .table { width: 100%; border-collapse: collapse; margin-bottom: 25px; }
    .table th {
      background: #f1f5f9;
      color: #334155;
      font-size: 11px;
      text-transform: uppercase;
      font-weight: 700;
      letter-spacing: 0.04em;
      padding: 10px 12px;
      border: 1px solid #e2e8f0;
      text-align: left;
    }
    .table td {
      padding: 9px 12px;
      border: 1px solid #e2e8f0;
      font-size: 12px;
      color: #1e293b;
    }
    .table tbody tr:nth-child(even) { background: #f8fafc; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }

    .signatures {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 30px;
      margin-top: 50px;
      padding-top: 20px;
    }
    .sig-line {
      border-top: 1px dashed #94a3b8;
      text-align: center;
      padding-top: 8px;
      font-size: 11px;
      color: #64748b;
      font-weight: 600;
      text-transform: uppercase;
    }

    @media print {
      body { background: #fff; padding: 0; }
      .no-print-toolbar { display: none !important; }
      .sheet { box-shadow: none; padding: 0; max-width: 100%; margin: 0; }
      .table th { background: #f1f5f9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .kpi-item.highlight { background: #eff6ff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>

<div class="no-print-toolbar">
  <div>
    <strong>Printing Statement: <?= e($party['party_name']) ?> (<?= e($party['party_code']) ?>)</strong>
  </div>
  <div style="display:flex; gap:10px;">
    <button onclick="window.print()" class="btn btn-primary">🖨️ Print Document</button>
    <button onclick="window.close()" class="btn btn-secondary">Close Window</button>
  </div>
</div>

<div class="sheet">
  <!-- Company Letterhead -->
  <table class="header-table">
    <tr>
      <td style="vertical-align: top;">
        <div class="company-title"><?= e($company['company_name'] ?? APP_NAME) ?></div>
        <div class="company-sub">
          <?= e($company['address'] ?: 'Factory Road, Industrial Area') ?><br>
          Phone: <?= e($company['phone'] ?: 'N/A') ?> | Email: <?= e($company['email'] ?: 'support@ums.local') ?><br>
          Tax / NTN #: <?= e($company['tax_number'] ?: 'N/A') ?>
        </div>
      </td>
      <td style="vertical-align: top; text-align: right;">
        <div class="doc-type"><?= strtoupper(e($party['party_type'])) ?> STATEMENT</div>
        <div class="doc-date">
          <strong>Statement Period:</strong> <?= format_date($from_date) ?> &mdash; <?= format_date($to_date) ?><br>
          <strong>Print Date:</strong> <?= date('d M Y, h:i A') ?>
        </div>
      </td>
    </tr>
  </table>

  <!-- Party Details -->
  <div class="info-grid">
    <div class="info-box">
      <h3>Account Information</h3>
      <div class="party-name"><?= e($party['party_name']) ?></div>
      <p>
        <strong>Account Code:</strong> <?= e($party['party_code']) ?><br>
        <strong>Account Type:</strong> <?= ucfirst(e($party['party_type'])) ?><br>
        <strong>NTN / Tax ID:</strong> <?= e($party['tax_number'] ?: 'N/A') ?>
      </p>
    </div>
    <div class="info-box">
      <h3>Contact & Billing Address</h3>
      <p>
        <strong>Contact Person:</strong> <?= e($party['contact_person'] ?: 'N/A') ?><br>
        <strong>Phone / WhatsApp:</strong> <?= e($party['phone'] ?: 'N/A') ?><br>
        <strong>Email:</strong> <?= e($party['email'] ?: 'N/A') ?><br>
        <strong>Billing Address:</strong> <?= e($party['billing_address'] ?: 'N/A') ?>
      </p>
    </div>
  </div>

  <!-- KPI Summaries -->
  <div class="kpi-row">
    <div class="kpi-item">
      <div class="lbl">Opening Balance</div>
      <div class="val"><?= format_currency($opening_balance) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Total Invoiced / Debits</div>
      <div class="val" style="color:#2563eb;">+<?= format_currency($total_debit) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Total Payments / Credits</div>
      <div class="val" style="color:#059669;">-<?= format_currency($total_credit) ?></div>
    </div>
    <div class="kpi-item highlight">
      <div class="lbl">Net Outstanding Balance</div>
      <div class="val"><?= format_currency($closing_balance) ?></div>
    </div>
  </div>

  <!-- Transaction Ledger Table -->
  <table class="table">
    <thead>
      <tr>
        <th style="width: 12%;">Date</th>
        <th style="width: 18%;">Document Type</th>
        <th style="width: 16%;">Reference #</th>
        <th style="width: 24%;">Description / Particulars</th>
        <th style="width: 10%; text-align: right;">Debit (Dr)</th>
        <th style="width: 10%; text-align: right;">Credit (Cr)</th>
        <th style="width: 10%; text-align: right;">Balance</th>
      </tr>
    </thead>
    <tbody>
      <tr style="background: #f8fafc; font-weight: 600;">
        <td><?= format_date($from_date) ?></td>
        <td>Opening</td>
        <td>&mdash;</td>
        <td>Opening Balance forward</td>
        <td class="text-right">&mdash;</td>
        <td class="text-right">&mdash;</td>
        <td class="text-right"><?= format_currency($opening_balance) ?></td>
      </tr>
      <?php if (empty($filtered_txns)): ?>
        <tr>
          <td colspan="7" class="text-center" style="padding: 20px; color: #64748b;">
            No transactions recorded during this statement period.
          </td>
        </tr>
      <?php else: ?>
        <?php foreach ($filtered_txns as $t): ?>
          <tr>
            <td><?= format_date($t['txn_date']) ?></td>
            <td><?= e($t['txn_type']) ?></td>
            <td><strong><?= e($t['doc_number']) ?></strong></td>
            <td><?= e($t['description']) ?></td>
            <td class="text-right" style="color: <?= ((float)$t['debit'] > 0) ? '#2563eb' : 'inherit' ?>;">
              <?= ((float)$t['debit'] > 0) ? format_currency($t['debit']) : '&mdash;' ?>
            </td>
            <td class="text-right" style="color: <?= ((float)$t['credit'] > 0) ? '#059669' : 'inherit' ?>;">
              <?= ((float)$t['credit'] > 0) ? format_currency($t['credit']) : '&mdash;' ?>
            </td>
            <td class="text-right" style="font-weight: 700;">
              <?= format_currency($t['running_balance']) ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <tfoot>
      <tr style="font-weight: 700; background: #f1f5f9;">
        <td colspan="4" class="text-right">PERIOD TOTALS / NET BALANCE</td>
        <td class="text-right" style="color:#2563eb;"><?= format_currency($total_debit) ?></td>
        <td class="text-right" style="color:#059669;"><?= format_currency($total_credit) ?></td>
        <td class="text-right" style="color:#0f172a; font-size:14px;"><?= format_currency($closing_balance) ?></td>
      </tr>
    </tfoot>
  </table>

  <!-- Signatures -->
  <div class="signatures">
    <div class="sig-line">Prepared By (Accounts Dept)</div>
    <div class="sig-line">Audited & Verified By</div>
    <div class="sig-line">Customer / Supplier Sign & Stamp</div>
  </div>
</div>

</body>
</html>
