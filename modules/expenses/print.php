<?php
/**
 * Printable Expense Payment Voucher
 * Standalone clean print view opened in new page
 */
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('expenses', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) die("Invalid expense reference.");

$stmt = $db->prepare("
    SELECT e.*, usr.full_name as created_by_name 
    FROM expenses e
    LEFT JOIN users usr ON e.created_by = usr.id
    WHERE e.id = ? AND e.company_id = ?
");
$stmt->execute([$id, $company_id]);
$expense = $stmt->fetch();
if (!$expense) die("Expense voucher not found.");

$compStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$compStmt->execute([$company_id]);
$company = $compStmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Payment Voucher - <?= e($expense['expense_number']) ?></title>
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
      max-width: 800px;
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
    .btn-secondary { background: #e2e8f0; color: #334155; }

    .sheet {
      max-width: 800px;
      margin: 0 auto;
      background: #ffffff;
      padding: 40px;
      border-radius: 8px;
      box-shadow: 0 4px 6px -1px rgba(0,0,0,0.07);
    }

    .header-table { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 18px; margin-bottom: 20px; }
    .company-title { font-size: 22px; font-weight: 800; color: #0f172a; text-transform: uppercase; }
    .company-sub { font-size: 12px; color: #64748b; margin-top: 4px; line-height: 1.4; }
    .doc-type { font-size: 18px; font-weight: 700; color: #dc2626; text-align: right; text-transform: uppercase; }
    .doc-date { font-size: 12px; color: #64748b; text-align: right; margin-top: 4px; }

    .voucher-box {
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      margin-bottom: 25px;
      overflow: hidden;
    }
    .voucher-row {
      display: flex;
      border-bottom: 1px solid #e2e8f0;
    }
    .voucher-row:last-child { border-bottom: none; }
    .v-label {
      width: 180px;
      background: #f8fafc;
      padding: 10px 14px;
      font-weight: 700;
      font-size: 12px;
      color: #475569;
      text-transform: uppercase;
      border-right: 1px solid #e2e8f0;
    }
    .v-val {
      flex: 1;
      padding: 10px 14px;
      font-size: 13px;
      color: #0f172a;
    }
    .amount-highlight {
      font-size: 20px;
      font-weight: 800;
      color: #dc2626;
    }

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
    }
  </style>
</head>
<body>

<div class="no-print-toolbar">
  <div>
    <strong>Printing Expense Payment Voucher: <?= e($expense['expense_number']) ?></strong>
  </div>
  <div style="display:flex; gap:10px;">
    <button onclick="window.print()" class="btn btn-primary">🖨️ Print Voucher</button>
    <button onclick="window.close()" class="btn btn-secondary">Close Window</button>
  </div>
</div>

<div class="sheet">
  <table class="header-table">
    <tr>
      <td style="vertical-align: top;">
        <div class="company-title"><?= e($company['company_name'] ?? APP_NAME) ?></div>
        <div class="company-sub">
          <?= e($company['address'] ?: 'Factory Road, Industrial Area') ?><br>
          Phone: <?= e($company['phone'] ?: 'N/A') ?> | Tax / NTN: <?= e($company['tax_number'] ?: 'N/A') ?>
        </div>
      </td>
      <td style="vertical-align: top; text-align: right;">
        <div class="doc-type">PAYMENT VOUCHER</div>
        <div class="doc-date">
          <strong>Voucher #:</strong> <?= e($expense['expense_number']) ?><br>
          <strong>Date:</strong> <?= format_date($expense['expense_date']) ?><br>
          <strong>Status:</strong> <span style="text-transform: uppercase; font-weight: 700; color: #059669;"><?= e($expense['status']) ?></span>
        </div>
      </td>
    </tr>
  </table>

  <div class="voucher-box">
    <div class="voucher-row">
      <div class="v-label">Expense Category</div>
      <div class="v-val"><strong><?= e($expense['category']) ?></strong></div>
    </div>
    <div class="voucher-row">
      <div class="v-label">Paid To (Payee)</div>
      <div class="v-val"><strong><?= e($expense['payee'] ?: 'General / Cash Expense') ?></strong></div>
    </div>
    <div class="voucher-row">
      <div class="v-label">Disbursed Amount</div>
      <div class="v-val"><span class="amount-highlight"><?= format_currency($expense['amount']) ?></span></div>
    </div>
    <div class="voucher-row">
      <div class="v-label">Payment Mode</div>
      <div class="v-val" style="text-transform: capitalize;"><?= str_replace('_', ' ', e($expense['payment_method'])) ?></div>
    </div>
    <div class="voucher-row">
      <div class="v-label">Bill / Receipt Ref</div>
      <div class="v-val"><?= e($expense['reference_no'] ?: 'N/A') ?></div>
    </div>
    <div class="voucher-row">
      <div class="v-label">Particulars / Memo</div>
      <div class="v-val"><?= nl2br(e($expense['description'] ?: 'Official business/factory disbursement.')) ?></div>
    </div>
    <div class="voucher-row">
      <div class="v-label">Disbursed By</div>
      <div class="v-val"><?= e($expense['created_by_name'] ?: 'Accounts Department') ?></div>
    </div>
  </div>

  <div class="signatures">
    <div class="sig-line">Prepared By (Cashier)</div>
    <div class="sig-line">Verified & Approved (Manager)</div>
    <div class="sig-line">Receiver's Signature / Stamp</div>
  </div>
</div>

</body>
</html>
