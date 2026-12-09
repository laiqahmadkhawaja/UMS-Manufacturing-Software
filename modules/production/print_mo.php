<?php
/**
 * Printable Manufacturing Order / Factory Job Traveler
 * Standalone clean print view opened in new page
 */
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('production', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$mo_id = (int)($_GET['id'] ?? 0);

if ($mo_id <= 0) {
    die("Invalid Manufacturing Order reference.");
}

// Fetch MO
$stmt = $db->prepare("
    SELECT mo.*, i.item_code, i.item_name, u.unit_symbol, b.bom_number, b.bom_version, b.output_qty as bom_base_qty,
           w.warehouse_name as target_wh_name, w.warehouse_code as target_wh_code,
           f.factory_name,
           usr.full_name as created_by_name
    FROM manufacturing_orders mo
    JOIN items i ON mo.product_item_id = i.id
    JOIN units u ON i.base_unit_id = u.id
    JOIN boms b ON mo.bom_id = b.id
    JOIN warehouses w ON mo.target_warehouse_id = w.id
    LEFT JOIN factories f ON mo.factory_id = f.id
    LEFT JOIN users usr ON mo.created_by = usr.id
    WHERE mo.id = ? AND mo.company_id = ?
");
$stmt->execute([$mo_id, $company_id]);
$mo = $stmt->fetch();

if (!$mo) {
    die("Manufacturing order not found.");
}

// Fetch BOM components for Recipe Traveler
$compStmt = $db->prepare("
    SELECT bc.*, i.item_code, i.item_name, u.unit_symbol
    FROM bom_components bc
    JOIN items i ON bc.component_item_id = i.id
    JOIN units u ON bc.unit_id = u.id
    WHERE bc.bom_id = ?
    ORDER BY bc.id ASC
");
$compStmt->execute([$mo['bom_id']]);
$bom_components = $compStmt->fetchAll();

// Scale multiplier relative to BOM output qty
$ratio = ((float)$mo['bom_base_qty'] > 0) ? ((float)$mo['planned_qty'] / (float)$mo['bom_base_qty']) : 1.0;

// Company
$compStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$compStmt->execute([$company_id]);
$company = $compStmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Job Traveler - <?= e($mo['order_number']) ?></title>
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
    .doc-type { font-size: 20px; font-weight: 700; color: #d97706; text-align: right; text-transform: uppercase; }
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
    .kpi-item .lbl { font-size: 10px; text-transform: uppercase; color: #64748b; font-weight: 600; margin-bottom: 4px; }
    .kpi-item .val { font-size: 16px; font-weight: 700; color: #0f172a; }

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
    <strong>Printing Factory Traveler: <?= e($mo['order_number']) ?></strong>
  </div>
  <div style="display:flex; gap:10px;">
    <button onclick="window.print()" class="btn btn-primary">🖨️ Print Traveler</button>
    <button onclick="window.close()" class="btn btn-secondary">Close Window</button>
  </div>
</div>

<div class="sheet">
  <table class="header-table">
    <tr>
      <td style="vertical-align: top;">
        <div class="company-title"><?= e($company['company_name'] ?? APP_NAME) ?></div>
        <div class="company-sub">
          <?= e($mo['factory_name'] ?: 'Main Manufacturing Unit') ?> &bull; <?= e($company['address'] ?: 'Factory Road') ?><br>
          Target Warehouse: <strong><?= e($mo['target_wh_name']) ?></strong> (<code><?= e($mo['target_wh_code']) ?></code>)
        </div>
      </td>
      <td style="vertical-align: top; text-align: right;">
        <div class="doc-type">MANUFACTURING JOB TRAVELER</div>
        <div class="doc-date">
          <strong>Order #:</strong> <?= e($mo['order_number']) ?><br>
          <strong>Priority:</strong> <span style="text-transform: uppercase; font-weight: 700; color: #d97706;"><?= e($mo['priority']) ?></span><br>
          <strong>Status:</strong> <span style="text-transform: uppercase; font-weight: 700;"><?= e($mo['status']) ?></span>
        </div>
      </td>
    </tr>
  </table>

  <div class="info-grid">
    <div class="info-box">
      <h3>Manufactured Product</h3>
      <div class="party-name"><?= e($mo['item_code']) ?></div>
      <p>
        <strong>Product Name:</strong> <?= e($mo['item_name']) ?><br>
        <strong>BOM Recipe:</strong> <?= e($mo['bom_number']) ?> (v<?= e($mo['bom_version']) ?>)<br>
        <strong>Production Planner:</strong> <?= e($mo['created_by_name'] ?: 'Planning Office') ?>
      </p>
    </div>
    <div class="info-box">
      <h3>Batch Schedule & Progress</h3>
      <p>
        <strong>Planned Start Date:</strong> <?= format_date($mo['planned_start_date']) ?><br>
        <strong>Planned Completion:</strong> <?= format_date($mo['planned_end_date']) ?><br>
        <strong>Actual Output:</strong> <?= format_qty($mo['produced_qty']) ?> / <?= format_qty($mo['planned_qty']) ?> <?= e($mo['unit_symbol']) ?><br>
        <strong>Defect / Scrap:</strong> <?= format_qty($mo['rejected_qty'] + $mo['scrap_qty']) ?> units
      </p>
    </div>
  </div>

  <div class="kpi-row">
    <div class="kpi-item">
      <div class="lbl">Planned Output</div>
      <div class="val"><?= format_qty($mo['planned_qty']) ?> <?= e($mo['unit_symbol']) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Completed Good</div>
      <div class="val" style="color:#059669;"><?= format_qty($mo['produced_qty']) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">Remaining to Produce</div>
      <div class="val" style="color:#2563eb;"><?= format_qty(max(0, $mo['planned_qty'] - $mo['produced_qty'])) ?></div>
    </div>
    <div class="kpi-item">
      <div class="lbl">BOM Batch Multiplier</div>
      <div class="val"><?= round($ratio, 2) ?>x</div>
    </div>
  </div>

  <h3 style="margin-bottom: 10px; font-size: 13px; text-transform: uppercase; color: #475569; letter-spacing: 0.04em;">
    Required Raw Materials (Bill of Materials Recipe)
  </h3>
  <table class="table">
    <thead>
      <tr>
        <th style="width: 5%; text-align: center;">Pick</th>
        <th style="width: 20%;">Material SKU</th>
        <th style="width: 35%;">Component Name</th>
        <th style="width: 15%; text-align: right;">Batch Req Qty</th>
        <th style="width: 10%; text-align: right;">Wastage %</th>
        <th style="width: 15%;">Issuer Sign / Lot #</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($bom_components)): ?>
        <tr><td colspan="6" class="text-center" style="padding: 20px;">No components configured in linked BOM.</td></tr>
      <?php else: ?>
        <?php foreach ($bom_components as $c): 
          $req_qty = $c['quantity'] * $ratio;
        ?>
          <tr>
            <td class="text-center" style="font-size: 14px;">&#9634;</td>
            <td><strong><?= e($c['item_code']) ?></strong></td>
            <td><?= e($c['item_name']) ?></td>
            <td class="text-right" style="font-weight: 700;">
              <?= format_qty($req_qty) ?> <?= e($c['unit_symbol']) ?>
            </td>
            <td class="text-right"><?= (float)$c['wastage_percent'] ?>%</td>
            <td style="border-bottom: 1px dotted #94a3b8;">&nbsp;</td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if (!empty($mo['notes'])): ?>
    <div style="margin-bottom: 25px; padding: 12px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; font-size: 12px; color: #92400e;">
      <strong>Production Notes:</strong> <?= nl2br(e($mo['notes'])) ?>
    </div>
  <?php endif; ?>

  <div class="signatures">
    <div class="sig-line">Materials Dispenser (Stores)</div>
    <div class="sig-line">Shift Floor Supervisor</div>
    <div class="sig-line">Quality Control (QC) Sign-off</div>
  </div>
</div>

</body>
</html>
