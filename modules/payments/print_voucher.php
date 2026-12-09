<?php
/**
 * Printable Payment / Receipt Voucher
 */
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!has_permission('payments', 'view') && !has_permission('parties', 'view') && !has_permission('accounts', 'view')) {
    require_permission('payments', 'view');
}

$db = get_db_connection();
$company_id = current_company_id();
$voucher_id = (int)($_GET['id'] ?? 0);

if ($voucher_id <= 0) {
    die("Invalid voucher identifier.");
}

$stmt = $db->prepare("
    SELECT p.*, pt.party_name, pt.party_code, pt.party_type, pt.phone, pt.tax_number, pt.billing_address, pt.current_balance, u.full_name as creator_name
    FROM payments p
    JOIN parties pt ON p.party_id = pt.id
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.id = ? AND p.company_id = ?
");
$stmt->execute([$voucher_id, $company_id]);
$voucher = $stmt->fetch();

if (!$voucher) {
    die("Voucher not found.");
}

$compStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$compStmt->execute([$company_id]);
$company = $compStmt->fetch();

$is_payment = ($voucher['payment_type'] === 'payment');
$doc_title  = $is_payment ? 'OFFICIAL PAYMENT VOUCHER' : 'OFFICIAL RECEIPT VOUCHER';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title><?= e($voucher['voucher_no']) ?> - <?= e($doc_title) ?></title>
  <style>
    @page { size: A4; margin: 15mm; }
    body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      color: #1e293b;
      background: #ffffff;
      margin: 0;
      padding: 20px;
      font-size: 13px;
    }
    .voucher-wrapper {
      max-width: 800px;
      margin: 0 auto;
      border: 2px solid #0f172a;
      padding: 24px;
    }
    .header-row {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      border-bottom: 2px solid #0f172a;
      padding-bottom: 16px;
      margin-bottom: 20px;
    }
    .company-title {
      font-size: 22px;
      font-weight: 800;
      color: #0f172a;
      text-transform: uppercase;
      margin: 0 0 4px 0;
    }
    .voucher-banner {
      background: <?= $is_payment ? '#1e3a8a' : '#065f46' ?>;
      color: #ffffff;
      text-align: center;
      padding: 8px;
      font-size: 16px;
      font-weight: 700;
      letter-spacing: 1px;
      margin-bottom: 20px;
      border-radius: 4px;
    }
    .meta-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 16px;
      margin-bottom: 20px;
    }
    .info-box {
      background: #f8fafc;
      border: 1px solid #cbd5e1;
      border-radius: 4px;
      padding: 12px;
    }
    .info-box h4 {
      margin: 0 0 8px 0;
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #64748b;
      border-bottom: 1px solid #e2e8f0;
      padding-bottom: 4px;
    }
    .table-details {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 24px;
    }
    .table-details th, .table-details td {
      border: 1px solid #cbd5e1;
      padding: 10px 14px;
      text-align: left;
    }
    .table-details th {
      background: #f1f5f9;
      font-weight: 700;
      font-size: 12px;
    }
    .amount-box {
      background: #f8fafc;
      border: 2px solid <?= $is_payment ? '#1e3a8a' : '#065f46' ?>;
      border-radius: 6px;
      padding: 14px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 30px;
    }
    .amount-val {
      font-size: 22px;
      font-weight: 800;
      color: <?= $is_payment ? '#1e3a8a' : '#065f46' ?>;
    }
    .signatures-row {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 16px;
      margin-top: 50px;
      padding-top: 10px;
    }
    .sig-col {
      text-align: center;
      border-top: 1px solid #0f172a;
      padding-top: 8px;
      font-size: 11px;
      font-weight: 600;
    }
    .print-bar {
      max-width: 800px;
      margin: 0 auto 16px;
      display: flex;
      justify-content: flex-end;
      gap: 10px;
    }
    .btn {
      padding: 8px 16px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      border-radius: 4px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #334155;
    }
    .btn-primary {
      background: #2563eb;
      color: #ffffff;
      border-color: #1d4ed8;
    }
    @media print {
      .print-bar { display: none; }
      body { padding: 0; }
      .voucher-wrapper { border: none; padding: 0; }
    }
  </style>
</head>
<body>

<div class="print-bar">
  <button class="btn btn-primary" onclick="window.print()">🖨️ Print Voucher</button>
  <button class="btn" onclick="window.close()">✕ Close</button>
</div>

<div class="voucher-wrapper">
  <!-- Top Header -->
  <div class="header-row">
    <div>
      <h1 class="company-title"><?= e($company['company_name'] ?? 'Universal Manufacturing Solutions') ?></h1>
      <div style="color: #475569; font-size: 11px; line-height: 1.4;">
        <?= e($company['address'] ?? '') ?><br>
        Phone: <?= e($company['phone'] ?? 'N/A') ?> &bull; Email: <?= e($company['email'] ?? 'N/A') ?><br>
        NTN / Tax ID: <?= e($company['tax_number'] ?? 'N/A') ?>
      </div>
    </div>
    <div style="text-align: right;">
      <div style="font-size: 13px; font-weight: 700;">VOUCHER #: <code><?= e($voucher['voucher_no']) ?></code></div>
      <div style="font-size: 12px; color: #475569; margin-top: 4px;">DATE: <strong><?= format_date($voucher['payment_date']) ?></strong></div>
      <div style="font-size: 11px; color: #64748b; margin-top: 4px;">Generated: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>

  <div class="voucher-banner">
    <?= e($doc_title) ?>
  </div>

  <div class="meta-grid">
    <!-- Counterparty Info -->
    <div class="info-box">
      <h4><?= $is_payment ? 'Paid To (Supplier / Payee)' : 'Received From (Customer / Remitter)' ?></h4>
      <div style="font-size: 15px; font-weight: 700; color: #0f172a;"><?= e($voucher['party_name']) ?></div>
      <div style="font-size: 12px; color: #475569; margin-top: 3px;">Code: <strong><?= e($voucher['party_code']) ?></strong> &bull; Type: <?= ucfirst(e($voucher['party_type'])) ?></div>
      <?php if ($voucher['phone']): ?>
        <div style="font-size: 11px; color: #64748b;">Phone: <?= e($voucher['phone']) ?></div>
      <?php endif; ?>
      <?php if ($voucher['billing_address']): ?>
        <div style="font-size: 11px; color: #64748b; margin-top: 2px;"><?= nl2br(e($voucher['billing_address'])) ?></div>
      <?php endif; ?>
    </div>

    <!-- Payment Instrument Details -->
    <div class="info-box">
      <h4>Transaction Mode & Reference</h4>
      <div style="font-size: 13px;"><strong>Mode:</strong> <?= strtoupper(str_replace('_', ' ', e($voucher['payment_method']))) ?></div>
      <div style="font-size: 13px; margin-top: 4px;"><strong>Reference / Cheque #:</strong> <?= e($voucher['reference_no'] ?: 'N/A') ?></div>
      <div style="font-size: 13px; margin-top: 4px;"><strong>Bank Name:</strong> <?= e($voucher['bank_name'] ?: 'N/A') ?></div>
      <div style="font-size: 11px; color: #64748b; margin-top: 4px;">Prepared By: <?= e($voucher['creator_name'] ?: 'System Administrator') ?></div>
    </div>
  </div>

  <!-- Particulars Table -->
  <table class="table-details">
    <thead>
      <tr>
        <th style="width: 70%;">Particulars / Narration</th>
        <th style="width: 30%; text-align: right;">Amount (PKR)</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="height: 70px; vertical-align: top;">
          <strong><?= $is_payment ? 'Disbursement against commercial liabilities / purchases' : 'Collection against commercial receivables / sales' ?></strong>
          <?php if ($voucher['notes']): ?>
            <div style="margin-top: 6px; font-style: italic; color: #334155;"><?= nl2br(e($voucher['notes'])) ?></div>
          <?php endif; ?>
        </td>
        <td style="text-align: right; font-size: 15px; font-weight: 700; vertical-align: top;">
          <?= format_currency($voucher['amount']) ?>
        </td>
      </tr>
    </tbody>
  </table>

  <!-- Amount in Figures & Counterparty Statement Balance -->
  <div class="amount-box">
    <div>
      <div style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700;">Net Amount Confirmed</div>
      <div style="font-size: 12px; color: #334155; margin-top: 3px;">Official Legal Receipt Document</div>
    </div>
    <div class="amount-val">
      <?= format_currency($voucher['amount']) ?>
    </div>
  </div>

  <div style="font-size: 11px; color: #64748b; margin-bottom: 20px;">
    <strong>Counterparty Account Status:</strong> Current ledger balance stands at 
    <strong><?= format_currency(abs($voucher['current_balance'])) ?> (<?= ($voucher['current_balance'] >= 0) ? 'Dr / Receivable' : 'Cr / Payable' ?>)</strong>.
  </div>

  <!-- Signatures -->
  <div class="signatures-row">
    <div class="sig-col">Prepared By</div>
    <div class="sig-col">Checked By / Audit</div>
    <div class="sig-col">Finance Head</div>
    <div class="sig-col"><?= $is_payment ? "Payee's Signature" : "Customer / Remitter" ?></div>
  </div>
</div>

</body>
</html>
