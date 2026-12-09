<?php
/**
 * Printable Executive Report & Factory Analytics
 * Standalone clean print view opened in new page
 */
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('reports', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// 1. Company
$compStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$compStmt->execute([$company_id]);
$company = $compStmt->fetch();

// 2. Financial KPIs
$partyArStmt = $db->prepare("
    SELECT COALESCE(SUM(current_balance), 0) as total_ar, COUNT(*) as cust_count
    FROM parties 
    WHERE company_id = ? AND party_type IN ('customer', 'both') AND current_balance > 0
");
$partyArStmt->execute([$company_id]);
$arParty = $partyArStmt->fetch();
$ar_balance = (float)$arParty['total_ar'];

$partyApStmt = $db->prepare("
    SELECT COALESCE(SUM(ABS(current_balance)), 0) as total_ap, COUNT(*) as supp_count
    FROM parties 
    WHERE company_id = ? AND party_type IN ('supplier', 'both') AND current_balance < 0
");
$partyApStmt->execute([$company_id]);
$apParty = $partyApStmt->fetch();
$ap_balance = (float)$apParty['total_ap'];

$salesStmt = $db->prepare("
    SELECT COALESCE(SUM(grand_total), 0) as total_sales, COUNT(*) as sales_count
    FROM sales_orders 
    WHERE company_id = ? AND status != 'cancelled'
");
$salesStmt->execute([$company_id]);
$salesData = $salesStmt->fetch();

$poStmt = $db->prepare("
    SELECT COALESCE(SUM(grand_total), 0) as total_purchases, COUNT(*) as po_count
    FROM purchase_orders 
    WHERE company_id = ? AND status != 'cancelled'
");
$poStmt->execute([$company_id]);
$poData = $poStmt->fetch();

// Stock Valuation by Category
$catValStmt = $db->prepare("
    SELECT c.category_name, COUNT(DISTINCT i.id) as item_count,
           COALESCE(SUM(sb.physical_qty), 0) as total_qty,
           COALESCE(SUM(sb.total_value), 0) as total_value
    FROM item_categories c
    JOIN items i ON c.id = i.category_id AND i.company_id = c.company_id
    LEFT JOIN stock_balances sb ON i.id = sb.item_id AND sb.company_id = i.company_id
    WHERE c.company_id = ?
    GROUP BY c.id
    ORDER BY total_value DESC
");
$catValStmt->execute([$company_id]);
$categories = $catValStmt->fetchAll();
$total_inventory_val = array_sum(array_column($categories, 'total_value'));

// Production Performance Summary
$moPerfStmt = $db->prepare("
    SELECT mo.status, COUNT(*) as count,
           SUM(mo.planned_qty) as total_planned,
           SUM(mo.produced_qty) as total_produced,
           SUM(mo.rejected_qty) as total_rejected,
           SUM(mo.scrap_qty) as total_scrap
    FROM manufacturing_orders mo
    WHERE mo.company_id = ?
    GROUP BY mo.status
");
$moPerfStmt->execute([$company_id]);
$moStats = $moPerfStmt->fetchAll();

// Trial Balance Summary
$tbStmt = $db->prepare("
    SELECT account_type, COUNT(*) as acc_count, SUM(current_balance) as net_balance
    FROM accounts
    WHERE company_id = ?
    GROUP BY account_type
");
$tbStmt->execute([$company_id]);
$tbStats = $tbStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Executive Operations & Financial Report</title>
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
      max-width: 950px;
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
      max-width: 950px;
      margin: 0 auto;
      background: #ffffff;
      padding: 40px;
      border-radius: 8px;
      box-shadow: 0 4px 6px -1px rgba(0,0,0,0.07);
    }

    .header-table { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 18px; margin-bottom: 25px; }
    .company-title { font-size: 24px; font-weight: 800; color: #0f172a; text-transform: uppercase; letter-spacing: 0.04em; }
    .company-sub { font-size: 12px; color: #64748b; margin-top: 4px; line-height: 1.4; }
    .doc-type { font-size: 20px; font-weight: 700; color: #0f172a; text-align: right; text-transform: uppercase; }
    .doc-date { font-size: 12px; color: #64748b; text-align: right; margin-top: 4px; }

    .kpi-row {
      display: grid;
      grid-template-columns: repeat(5, 1fr);
      gap: 12px;
      margin-bottom: 25px;
    }
    .kpi-item {
      padding: 12px;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      background: #f8fafc;
      text-align: center;
    }
    .kpi-item .lbl { font-size: 10px; text-transform: uppercase; color: #64748b; font-weight: 700; margin-bottom: 4px; }
    .kpi-item .val { font-size: 15px; font-weight: 800; color: #0f172a; }

    .section-title {
      font-size: 14px;
      font-weight: 700;
      color: #0f172a;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      margin: 20px 0 10px 0;
      padding-bottom: 4px;
      border-bottom: 1px solid #e2e8f0;
    }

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
    }
  </style>
</head>
<body>

<div class="no-print-toolbar">
  <div>
    <strong>Printing Executive Performance & Operational Analytics</strong>
  </div>
  <div style="display:flex; gap:10px;">
    <button onclick="window.print()" class="btn btn-primary">🖨️ Print Report</button>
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
          Phone: <?= e($company['phone'] ?: 'N/A') ?> | Email: <?= e($company['email'] ?: 'support@ums.local') ?>
        </div>
      </td>
      <td style="vertical-align: top; text-align: right;">
        <div class="doc-type">EXECUTIVE INTELLIGENCE REPORT</div>
        <div class="doc-date">
          <strong>Generated:</strong> <?= date('d M Y, h:i A') ?><br>
          <strong>Fiscal Period:</strong> <?= date('Y') ?> Active Fiscal Year
        </div>
      </td>
    </tr>
  </table>

  <!-- Major KPIs Summary Row -->
  <div class="kpi-row">
    <div class="kpi-item">
      <div class="lbl">Accounts Receivable</div>
      <div class="val" style="color:#2563eb;"><?= format_currency($ar_balance) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Accounts Payable</div>
      <div class="val" style="color:#d97706;"><?= format_currency($ap_balance) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Total Inventory Val</div>
      <div class="val" style="color:#059669;"><?= format_currency($total_inventory_val) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Total Sales Booked</div>
      <div class="val"><?= format_currency($salesData['total_sales']) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Procurement Booked</div>
      <div class="val"><?= format_currency($poData['total_purchases']) ?></div>
    </div>
  </div>

  <div class="section-title">1. Warehouse Inventory Valuation by Category</div>
  <table class="table">
    <thead>
      <tr>
        <th>Category Name</th>
        <th class="text-center">Active SKUs</th>
        <th class="text-right">Total Physical Qty</th>
        <th class="text-right">Total Stock Valuation</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($categories)): ?>
        <tr><td colspan="4" class="text-center" style="padding: 15px;">No inventory valuation records found.</td></tr>
      <?php else: ?>
        <?php foreach ($categories as $cat): ?>
          <tr>
            <td><strong><?= e($cat['category_name']) ?></strong></td>
            <td class="text-center"><?= $cat['item_count'] ?></td>
            <td class="text-right"><?= format_qty($cat['total_qty']) ?></td>
            <td class="text-right" style="font-weight: 700;"><?= format_currency($cat['total_value']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <tfoot>
      <tr style="font-weight: 700; background: #f1f5f9;">
        <td colspan="3">CONSOLIDATED INVENTORY VALUATION</td>
        <td class="text-right" style="font-size: 14px; color: #059669;"><?= format_currency($total_inventory_val) ?></td>
      </tr>
    </tfoot>
  </table>

  <div class="section-title">2. Manufacturing Order Execution & Scrap Analysis</div>
  <table class="table">
    <thead>
      <tr>
        <th>Order Status</th>
        <th class="text-center">Count</th>
        <th class="text-right">Planned Units</th>
        <th class="text-right">Good Produced</th>
        <th class="text-right">Defects / Rework</th>
        <th class="text-right">Scrap Discard</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($moStats)): ?>
        <tr><td colspan="6" class="text-center" style="padding: 15px;">No production records found.</td></tr>
      <?php else: ?>
        <?php foreach ($moStats as $mo): ?>
          <tr>
            <td><strong><?= strtoupper(str_replace('_', ' ', e($mo['status']))) ?></strong></td>
            <td class="text-center"><?= $mo['count'] ?></td>
            <td class="text-right"><?= format_qty($mo['total_planned']) ?></td>
            <td class="text-right" style="color: #059669; font-weight: 700;"><?= format_qty($mo['total_produced']) ?></td>
            <td class="text-right" style="color: #d97706;"><?= format_qty($mo['total_rejected']) ?></td>
            <td class="text-right" style="color: #dc2626;"><?= format_qty($mo['total_scrap']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="section-title">3. General Ledger Balance by Account Classification</div>
  <table class="table">
    <thead>
      <tr>
        <th>Account Classification</th>
        <th class="text-center">Total Accounts</th>
        <th class="text-right">Current Ledger Balance</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($tbStats)): ?>
        <tr><td colspan="3" class="text-center" style="padding: 15px;">No account balances recorded yet.</td></tr>
      <?php else: ?>
        <?php foreach ($tbStats as $tb): ?>
          <tr>
            <td><strong><?= ucfirst(e($tb['account_type'])) ?></strong></td>
            <td class="text-center"><?= $tb['acc_count'] ?></td>
            <td class="text-right" style="font-weight: 700;"><?= format_currency($tb['net_balance']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="signatures">
    <div class="sig-line">Prepared By (Cost Accountant)</div>
    <div class="sig-line">Plant Operations Manager</div>
    <div class="sig-line">Chief Financial Officer (CFO)</div>
  </div>
</div>

</body>
</html>
