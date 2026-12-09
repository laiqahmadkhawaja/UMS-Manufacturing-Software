<?php
$page_title = 'Create Bill of Materials';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('bom', 'create');

$db = get_db_connection();
$company_id = current_company_id();

// Fetch finished and semi-finished items
$output_items = $db->query("
    SELECT id, item_code, item_name, base_unit_id 
    FROM items 
    WHERE company_id = {$company_id} AND item_type IN ('finished_good', 'semi_finished') AND status = 'active'
    ORDER BY item_code ASC
")->fetchAll();

// Fetch raw materials and consumables for components
$component_items = $db->query("
    SELECT id, item_code, item_name, base_unit_id, standard_cost 
    FROM items 
    WHERE company_id = {$company_id} AND item_type IN ('raw_material', 'consumable', 'packaging', 'semi_finished') AND status = 'active'
    ORDER BY item_code ASC
")->fetchAll();

$units = $db->query("SELECT id, unit_name, unit_symbol FROM units WHERE company_id = {$company_id}")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $custom_bom_num = trim($_POST['bom_number'] ?? '');
    $output_item_id = (int)($_POST['output_item_id'] ?? 0);
    $output_qty     = (float)($_POST['output_qty'] ?? 1);
    $bom_version    = trim($_POST['bom_version'] ?? '1.0');
    $status         = in_array($_POST['status'] ?? 'active', ['active', 'draft']) ? $_POST['status'] : 'active';
    $routing        = trim($_POST['routing_instructions'] ?? '');
    $labour_est     = (float)($_POST['labour_cost_estimate'] ?? 0);
    $machine_est    = (float)($_POST['machine_cost_estimate'] ?? 0);
    $overhead_est   = (float)($_POST['overhead_cost_estimate'] ?? 0);

    $comp_ids  = $_POST['comp_item_id'] ?? [];
    $comp_qtys = $_POST['comp_qty'] ?? [];
    $comp_wast = $_POST['comp_wastage'] ?? [];

    if ($output_item_id <= 0) $errors[] = "Please select an output product.";
    if ($output_qty <= 0) $errors[] = "Output quantity must be greater than zero.";
    if (empty($comp_ids)) $errors[] = "At least one component material is required in BOM.";

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            // Find base unit of output item
            $uStmt = $db->prepare("SELECT base_unit_id, item_code FROM items WHERE id = ?");
            $uStmt->execute([$output_item_id]);
            $outItem = $uStmt->fetch();
            if (!$outItem) {
                throw new Exception("Selected output product could not be found.");
            }
            $out_unit_id = $outItem['base_unit_id'];

            if (!empty($custom_bom_num)) {
                $chkStmt = $db->prepare("SELECT id FROM boms WHERE company_id = ? AND bom_number = ?");
                $chkStmt->execute([$company_id, $custom_bom_num]);
                if ($chkStmt->fetch()) {
                    throw new Exception("BOM Number '{$custom_bom_num}' already exists. Please choose a different number.");
                }
                $bom_number = $custom_bom_num;
            } else {
                $base_code = 'BOM-' . strtoupper($outItem['item_code']) . '-V' . str_replace('.', '', $bom_version);
                $bom_number = $base_code;
                $suffix = 2;
                while (true) {
                    $chkStmt = $db->prepare("SELECT id FROM boms WHERE company_id = ? AND bom_number = ?");
                    $chkStmt->execute([$company_id, $bom_number]);
                    if (!$chkStmt->fetch()) {
                        break;
                    }
                    $bom_number = $base_code . '-' . sprintf('%02d', $suffix);
                    $suffix++;
                }
            }

            // Calculate component total
            $total_material_cost = 0.0;
            $components_to_insert = [];

            for ($i = 0; $i < count($comp_ids); $i++) {
                $cid = (int)$comp_ids[$i];
                $cqty = (float)($comp_qtys[$i] ?? 0);
                $cwast = (float)($comp_wast[$i] ?? 0);

                if ($cid > 0 && $cqty > 0) {
                    // Fetch component unit cost & unit id
                    $cStmt = $db->prepare("SELECT base_unit_id, standard_cost FROM items WHERE id = ?");
                    $cStmt->execute([$cid]);
                    $cData = $cStmt->fetch();

                    $effective_qty = $cqty * (1 + ($cwast / 100));
                    $subtotal = $effective_qty * (float)$cData['standard_cost'];
                    $total_material_cost += $subtotal;

                    $components_to_insert[] = [
                        'item_id'  => $cid,
                        'qty'      => $cqty,
                        'unit_id'  => $cData['base_unit_id'],
                        'wastage'  => $cwast,
                        'cost'     => (float)$cData['standard_cost'],
                        'subtotal' => $subtotal
                    ];
                }
            }

            if (empty($components_to_insert)) {
                throw new Exception("Please specify valid component items and quantities.");
            }

            $grand_est_cost = $total_material_cost + $labour_est + $machine_est + $overhead_est;

            $insertBOM = $db->prepare("
                INSERT INTO boms (
                    company_id, bom_number, output_item_id, output_qty, output_unit_id,
                    bom_version, routing_instructions, labour_cost_estimate, machine_cost_estimate,
                    overhead_cost_estimate, total_estimated_cost, status, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $insertBOM->execute([
                $company_id, $bom_number, $output_item_id, $output_qty, $out_unit_id,
                $bom_version, $routing, $labour_est, $machine_est,
                $overhead_est, $grand_est_cost, $status, current_user()['id']
            ]);
            $bom_id = $db->lastInsertId();

            $insertComp = $db->prepare("
                INSERT INTO bom_components (bom_id, component_item_id, quantity, unit_id, wastage_percent, unit_cost, subtotal_cost)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($components_to_insert as $c) {
                $insertComp->execute([
                    $bom_id, $c['item_id'], $c['qty'], $c['unit_id'], $c['wastage'], $c['cost'], $c['subtotal']
                ]);
            }

            $db->commit();
            log_audit('bom', 'create', $bom_id, "Created BOM {$bom_number} with " . count($components_to_insert) . " components");
            set_flash('success', "BOM {$bom_number} created successfully.");
            redirect(APP_URL . "/modules/bom/view.php?id=" . $bom_id);
        } catch (PDOException $e) {
            $db->rollBack();
            if ($e->getCode() == 23000 || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                $errors[] = "A Bill of Materials with number '{$bom_number}' already exists. Please choose a different BOM number or version.";
            } else {
                $errors[] = "Database error: " . $e->getMessage();
            }
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error saving BOM: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Create Bill of Materials (BOM)</h1>
    <p class="page-subtitle">Configure manufacturing recipe, component requirements and overhead cost estimations</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/bom/index.php" class="btn btn-secondary">Back to BOMs</a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul>
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="POST" action="<?= APP_URL ?>/modules/bom/create.php">
  <?= csrf_field() ?>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">1. Header & Output Product</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="output_item_id">Manufactured Product <span style="color:var(--danger)">*</span></label>
          <select id="output_item_id" name="output_item_id" class="form-select" required>
            <option value="">-- Choose Product --</option>
            <?php foreach ($output_items as $oi): ?>
              <option value="<?= $oi['id'] ?>" <?= (($_POST['output_item_id'] ?? '') == $oi['id']) ? 'selected' : '' ?>>
                <?= e($oi['item_code']) ?> - <?= e($oi['item_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="bom_number">BOM Reference # <small style="color:var(--text-muted)">(Optional - auto-generated if blank)</small></label>
          <input type="text" id="bom_number" name="bom_number" class="form-control" value="<?= e($_POST['bom_number'] ?? '') ?>" placeholder="e.g. BOM-PROD-V1">
        </div>
      </div>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="output_qty">Batch Output Quantity <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.0001" min="0.0001" id="output_qty" name="output_qty" class="form-control" value="<?= e($_POST['output_qty'] ?? '1') ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="bom_version">BOM Version</label>
          <input type="text" id="bom_version" name="bom_version" class="form-control" value="<?= e($_POST['bom_version'] ?? '1.0') ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="status">Recipe Status / Save Choice</label>
          <select id="status" name="status" class="form-select">
            <option value="active" <?= (($_POST['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active (Save as Approved Production Recipe)</option>
            <option value="draft" <?= (($_POST['status'] ?? '') === 'draft') ? 'selected' : '' ?>>Draft / Trial (Do Not Save to Active Production Catalog)</option>
          </select>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">2. Raw Material & Consumable Components</h2>
      <button type="button" class="btn btn-sm btn-secondary" onclick="addComponentRow()">+ Add Material Row</button>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table" id="componentsTable">
          <thead>
            <tr>
              <th style="width: 45%;">Component Item SKU</th>
              <th style="width: 25%;">Required Quantity</th>
              <th style="width: 20%;">Expected Wastage %</th>
              <th style="width: 10%;">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <select name="comp_item_id[]" class="form-select" required>
                  <option value="">-- Select Component --</option>
                  <?php foreach ($component_items as $ci): ?>
                    <option value="<?= $ci['id'] ?>"><?= e($ci['item_code']) ?> - <?= e($ci['item_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <input type="number" step="0.0001" min="0.0001" name="comp_qty[]" class="form-control" placeholder="1.0" required>
              </td>
              <td>
                <input type="number" step="0.01" min="0" name="comp_wastage[]" class="form-control" placeholder="0.0" value="0.00">
              </td>
              <td>
                <button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove()">Remove</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">3. Production Routing & Cost Overheads</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="labour_cost_estimate">Estimated Direct Labour Cost</label>
          <input type="number" step="0.01" min="0" id="labour_cost_estimate" name="labour_cost_estimate" class="form-control" value="0.00">
        </div>

        <div class="form-group">
          <label class="form-label" for="machine_cost_estimate">Estimated Machine / Power Cost</label>
          <input type="number" step="0.01" min="0" id="machine_cost_estimate" name="machine_cost_estimate" class="form-control" value="0.00">
        </div>

        <div class="form-group">
          <label class="form-label" for="overhead_cost_estimate">Allocated Overheads</label>
          <input type="number" step="0.01" min="0" id="overhead_cost_estimate" name="overhead_cost_estimate" class="form-control" value="0.00">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="routing_instructions">Routing Instructions & Sequence Steps</label>
        <textarea id="routing_instructions" name="routing_instructions" class="form-control" rows="3" placeholder="1. Cutting&#10;2. Welding / Joinery&#10;3. Finishing / Painting&#10;4. Final Assembly & QC"></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Save & Activate BOM</button>
        <a href="<?= APP_URL ?>/modules/bom/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </div>
  </div>
</form>

<script>
function addComponentRow() {
  const table = document.getElementById('componentsTable').querySelector('tbody');
  const firstRow = table.querySelector('tr');
  const newRow = firstRow.cloneNode(true);
  newRow.querySelectorAll('input').forEach(input => input.value = input.name.includes('wastage') ? '0.00' : '');
  table.appendChild(newRow);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
