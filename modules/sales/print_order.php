<?php
/**
 * Printable Sales Order / Commercial Contract
 * Standalone clean print view opened in new page
 */
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('sales', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$order_id = (int)($_GET['id'] ?? 0);

if ($order_id <= 0) {
    die("Invalid Sales Order reference.");
}

// Fetch sales order
$soStmt = $db->prepare("
    SELECT so.*, p.party_name, p.party_code, p.contact_person, p.phone, p.email, p.billing_address, p.shipping_address, p.tax_number,
           u.full_name as created_by_name
    FROM sales_orders so
    JOIN parties p ON so.customer_id = p.id
    LEFT JOIN users u ON so.created_by = u.id
    WHERE so.id = ? AND so.company_id = ?
");
$soStmt->execute([$order_id, $company_id]);
$order = $soStmt->fetch();
if (!$order) {
    die("Sales order not found.");
}

// Fetch items
$itemsStmt = $db->prepare("
    SELECT soi.*, i.item_code, i.item_name, u.unit_symbol
    FROM sales_order_items soi
    JOIN items i ON soi.item_id = i.id
    LEFT JOIN units u ON i.base_unit_id = u.id
    WHERE soi.sales_order_id = ?
    ORDER BY soi.id ASC
");
$itemsStmt->execute([$order_id]);
$items = $itemsStmt->fetchAll();

// Company
$compStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$compStmt->execute([$company_id]);
$company = $compStmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Sales Order - <?= e($order['so_number']) ?></title>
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
    .doc-type { font-size: 20px; font-weight: 700; color: #0284c7; text-align: right; text-transform: uppercase; }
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

    .totals-area {
      display: flex;
      justify-content: space-between;
      gap: 30px;
      margin-top: 20px;
    }
    .notes-box {
      flex: 1;
      padding: 14px;
      background: #f8fafc;
      border-radius: 6px;
      border: 1px solid #e2e8f0;
      font-size: 12px;
      color: #475569;
      line-height: 1.5;
    }
    .totals-box {
      width: 320px;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      background: #f8fafc;
      padding: 14px;
    }
    .totals-row {
      display: flex;
      justify-content: space-between;
      padding: 6px 0;
      font-size: 13px;
      color: #334155;
    }
    .totals-row.grand {
      border-top: 2px solid #0f172a;
      margin-top: 6px;
      padding-top: 8px;
      font-size: 16px;
      font-weight: 800;
      color: #0f172a;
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
      .table th { background: #f1f5f9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>

<div class="no-print-toolbar">
  <div>
    <strong>Printing Sales Order: <?= e($order['so_number']) ?></strong>
  </div>
  <div style="display:flex; gap:10px;">
    <button onclick="window.print()" class="btn btn-primary">🖨️ Print Document</button>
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
          Phone: <?= e($company['phone'] ?: 'N/A') ?> | Email: <?= e($company['email'] ?: 'support@ums.local') ?><br>
          Tax / NTN #: <?= e($company['tax_number'] ?: 'N/A') ?>
        </div>
      </td>
      <td style="vertical-align: top; text-align: right;">
        <div class="doc-type">SALES ORDER</div>
        <div class="doc-date">
          <strong>Order #:</strong> <?= e($order['so_number']) ?><br>
          <strong>Order Date:</strong> <?= format_date($order['order_date']) ?><br>
          <strong>Delivery Due:</strong> <?= format_date($order['delivery_date']) ?><br>
          <strong>Status:</strong> <span style="text-transform: uppercase; font-weight: 700; color: #0284c7;"><?= e($order['status']) ?></span>
        </div>
      </td>
    </tr>
  </table>

  <div class="info-grid">
    <div class="info-box">
      <h3>Customer / Bill To</h3>
      <div class="party-name"><?= e($order['party_name']) ?></div>
      <p>
        <strong>Customer Code:</strong> <?= e($order['party_code']) ?><br>
        <strong>Contact Person:</strong> <?= e($order['contact_person'] ?: 'N/A') ?><br>
        <strong>Phone:</strong> <?= e($order['phone'] ?: 'N/A') ?> | <strong>Email:</strong> <?= e($order['email'] ?: 'N/A') ?><br>
        <strong>NTN / Tax ID:</strong> <?= e($order['tax_number'] ?: 'N/A') ?>
      </p>
    </div>
    <div class="info-box">
      <h3>Shipping & Delivery Destination</h3>
      <p>
        <strong>Delivery Address:</strong><br>
        <?= nl2br(e($order['shipping_address'] ?: ($order['billing_address'] ?: 'Factory Pickup / Default Commercial Address'))) ?><br><br>
        <strong>Sales Representative:</strong> <?= e($order['created_by_name'] ?: 'Direct Factory Sales') ?>
      </p>
    </div>
  </div>

  <table class="table">
    <thead>
      <tr>
        <th style="width: 5%;">#</th>
        <th style="width: 20%;">Item Code</th>
        <th style="width: 35%;">Product Description</th>
        <th style="width: 12%; text-align: right;">Quantity</th>
        <th style="width: 13%; text-align: right;">Unit Price</th>
        <th style="width: 15%; text-align: right;">Total Amount</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($items)): ?>
        <tr><td colspan="6" class="text-center" style="padding: 20px;">No items attached to order.</td></tr>
      <?php else: ?>
        <?php foreach ($items as $idx => $it): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td><strong><?= e($it['item_code']) ?></strong></td>
            <td><?= e($it['item_name']) ?></td>
            <td class="text-right"><?= format_qty($it['ordered_qty']) ?> <?= e($it['unit_symbol']) ?></td>
            <td class="text-right"><?= format_currency($it['unit_price']) ?></td>
            <td class="text-right" style="font-weight: 700;"><?= format_currency($it['total_price']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="totals-area">
    <div class="notes-box">
      <strong>Special Instructions & Terms:</strong><br>
      <?= nl2br(e($order['notes'] ?: 'Standard manufacturing commercial sales terms apply. Goods once sold are covered under factory quality warranty.')) ?>
    </div>
    <div class="totals-box">
      <div class="totals-row">
        <span>Subtotal</span>
        <span><?= format_currency($order['subtotal']) ?></span>
      </div>
      <?php if ((float)$order['tax_amount'] > 0): ?>
      <div class="totals-row">
        <span>Sales Tax</span>
        <span><?= format_currency($order['tax_amount']) ?></span>
      </div>
      <?php endif; ?>
      <?php if ((float)$order['discount_amount'] > 0): ?>
      <div class="totals-row">
        <span>Discount</span>
        <span>-<?= format_currency($order['discount_amount']) ?></span>
      </div>
      <?php endif; ?>
      <div class="totals-row grand">
        <span>Grand Total</span>
        <span><?= format_currency($order['grand_total']) ?></span>
      </div>
    </div>
  </div>

  <div class="signatures">
    <div class="sig-line">Sales Officer</div>
    <div class="sig-line">Factory Dispatch Incharge</div>
    <div class="sig-line">Customer Acceptance & Stamp</div>
  </div>
</div>

</body>
</html>
