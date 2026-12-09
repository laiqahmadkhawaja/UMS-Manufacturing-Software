<?php
$page_title = 'Create Manufacturing Order';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('production', 'create');

$db = get_db_connection();
$company_id = current_company_id();
$default_bom_id = (int)($_GET['bom_id'] ?? 0);

// 1. Saved Active BOMs
$boms = $db->query("
    SELECT b.id, b.bom_number, b.bom_version, i.id as item_id, i.item_code, i.item_name, u.unit_symbol
    FROM boms b
    JOIN items i ON b.output_item_id = i.id
    JOIN units u ON b.output_unit_id = u.id
    WHERE b.company_id = {$company_id} AND b.status = 'active'
    ORDER BY b.id DESC
")->fetchAll();

// 2. Manufactured Products (Finished Goods / Semi-Finished)
$output_items = $db->query("
    SELECT id, item_code, item_name, base_unit_id 
    FROM items 
    WHERE company_id = {$company_id} AND item_type IN ('finished_good', 'semi_finished') AND status = 'active'
    ORDER BY item_code ASC
")->fetchAll();

// 3. Raw Materials & Consumables for components
$component_items = $db->query("
    SELECT id, item_code, item_name, base_unit_id, standard_cost 
    FROM items 
    WHERE company_id = {$company_id} AND item_type IN ('raw_material', 'consumable', 'packaging', 'semi_finished') AND status = 'active'
    ORDER BY item_code ASC
")->fetchAll();

// 4. Warehouses & Factories
$warehouses = $db->query("
    SELECT id, warehouse_name, warehouse_code 
    FROM warehouses 
    WHERE company_id = {$company_id} AND status = 'active'
    ORDER BY warehouse_name ASC
")->fetchAll();

$factories = $db->query("SELECT id, factory_name FROM factories WHERE company_id = {$company_id} AND status = 'active'")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $recipe_mode         = trim($_POST['recipe_mode'] ?? 'saved');
    $planned_qty         = (float)($_POST['planned_qty'] ?? 0);
    $target_warehouse_id = (int)($_POST['target_warehouse_id'] ?? 0);
    $factory_id          = !empty($_POST['factory_id']) ? (int)$_POST['factory_id'] : null;
    $planned_start_date  = trim($_POST['planned_start_date'] ?? date('Y-m-d'));
    $planned_end_date    = trim($_POST['planned_end_date'] ?? date('Y-m-d', strtotime('+7 days')));
    $priority            = trim($_POST['priority'] ?? 'medium');
    $notes               = trim($_POST['notes'] ?? '');

    if ($planned_qty <= 0) $errors[] = "Planned production quantity must be greater than zero.";
    if ($target_warehouse_id <= 0) $errors[] = "Please select target finished goods warehouse.";

    $bom_id = 0;
    $output_item_id = 0;
    $components_to_insert = [];
    $total_material_cost = 0.0;
    $save_recipe_master = !empty($_POST['save_recipe_master']);

    if ($recipe_mode === 'saved') {
        $bom_id = (int)($_POST['bom_id'] ?? 0);
        if ($bom_id <= 0) {
            $errors[] = "Please select an approved Bill of Materials.";
        }
    } else {
        // Custom on-the-fly formulation
        $output_item_id = (int)($_POST['output_item_id'] ?? 0);
        if ($output_item_id <= 0) {
            $errors[] = "Please select the manufactured product item.";
        }

        $comp_ids  = $_POST['comp_item_id'] ?? [];
        $comp_qtys = $_POST['comp_qty'] ?? [];
        $comp_wast = $_POST['comp_wastage'] ?? [];

        for ($i = 0; $i < count($comp_ids); $i++) {
            $cid = (int)$comp_ids[$i];
            $cqty = (float)($comp_qtys[$i] ?? 0);
            $cwast = (float)($comp_wast[$i] ?? 0);

            if ($cid > 0 && $cqty > 0) {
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
            $errors[] = "At least one raw material or component is required in the custom recipe.";
        }
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            if ($recipe_mode === 'saved') {
                // Fetch output item from BOM
                $bStmt = $db->prepare("SELECT output_item_id FROM boms WHERE id = ? AND company_id = ?");
                $bStmt->execute([$bom_id, $company_id]);
                $output_item_id = (int)$bStmt->fetchColumn();
                if ($output_item_id <= 0) {
                    throw new Exception("Selected Bill of Materials could not be found.");
                }
            } else {
                // Fetch output item base unit & code
                $uStmt = $db->prepare("SELECT base_unit_id, item_code FROM items WHERE id = ? AND company_id = ?");
                $uStmt->execute([$output_item_id, $company_id]);
                $outItem = $uStmt->fetch();
                if (!$outItem) {
                    throw new Exception("Selected output product could not be found.");
                }
                $out_unit_id = $outItem['base_unit_id'];

                if ($save_recipe_master) {
                    // User chose to save recipe permanently to product's master catalog
                    $base_code = 'BOM-' . strtoupper($outItem['item_code']) . '-V10';
                    $bom_number = $base_code;
                    $suffix = 2;
                    while (true) {
                        $chk = $db->prepare("SELECT id FROM boms WHERE company_id = ? AND bom_number = ?");
                        $chk->execute([$company_id, $bom_number]);
                        if (!$chk->fetch()) break;
                        $bom_number = $base_code . '-' . sprintf('%02d', $suffix);
                        $suffix++;
                    }
                    $bom_status = 'active';
                    $bom_notes = 'Saved to master product recipe catalog during MO scheduling';
                } else {
                    // User chose NOT to save recipe to master catalog (batch-specific only)
                    $bom_number = 'BOM-ADHOC-' . strtoupper($outItem['item_code']) . '-' . date('ymd-His');
                    $bom_status = 'archived'; // Won't show up in master reusable recipe dropdowns
                    $bom_notes = 'Batch-specific one-off formulation (not saved to master recipe catalog)';
                }

                $insBOM = $db->prepare("
                    INSERT INTO boms (
                        company_id, bom_number, output_item_id, output_qty, output_unit_id,
                        bom_version, routing_instructions, labour_cost_estimate, machine_cost_estimate,
                        overhead_cost_estimate, total_estimated_cost, status, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, '1.0', ?, 0, 0, 0, ?, ?, ?, NOW())
                ");
                $insBOM->execute([
                    $company_id, $bom_number, $output_item_id, $planned_qty, $out_unit_id,
                    $bom_notes, $total_material_cost, $bom_status, current_user_id()
                ]);
                $bom_id = $db->lastInsertId();

                $insComp = $db->prepare("
                    INSERT INTO bom_components (bom_id, component_item_id, quantity, unit_id, wastage_percent, unit_cost, subtotal_cost)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                foreach ($components_to_insert as $c) {
                    $insComp->execute([
                        $bom_id, $c['item_id'], $c['qty'], $c['unit_id'], $c['wastage'], $c['cost'], $c['subtotal']
                    ]);
                }
            }

            $order_number = generate_doc_number('manufacturing_order', $company_id);

            $insert = $db->prepare("
                INSERT INTO manufacturing_orders (
                    company_id, order_number, product_item_id, bom_id, factory_id,
                    target_warehouse_id, planned_qty, produced_qty, rejected_qty, scrap_qty,
                    planned_start_date, planned_end_date, priority, status, notes,
                    created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?, 'approved', ?, ?, NOW())
            ");
            $insert->execute([
                $company_id, $order_number, $output_item_id, $bom_id, $factory_id,
                $target_warehouse_id, $planned_qty, $planned_start_date, $planned_end_date,
                $priority, $notes, current_user_id()
            ]);
            $mo_id = $db->lastInsertId();

            $db->commit();

            $recipe_msg = ($recipe_mode === 'custom')
                ? ($save_recipe_master ? " Recipe successfully saved to product catalog ({$bom_number})." : " Batch formulation created (not saved to master catalog).")
                : "";

            log_audit('production', 'create', $mo_id, "Created Manufacturing Order {$order_number} for {$planned_qty} units.{$recipe_msg}");
            set_flash('success', "Manufacturing Order {$order_number} created and approved.{$recipe_msg}");
            redirect(APP_URL . "/modules/production/view.php?id=" . $mo_id);
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $errors[] = "Error creating MO: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Create Manufacturing Order</h1>
    <p class="page-subtitle">Schedule a production run using an approved recipe or custom formulation</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/production/index.php" class="btn btn-secondary">Back to Orders</a>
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

<form method="POST" action="<?= APP_URL ?>/modules/production/create.php">
  <?= csrf_field() ?>

  <!-- 1. Recipe Selection & Formulation Method -->
  <div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
      <h2 class="card-title">1. Recipe Formulation Method</h2>
    </div>
    <div class="card-body">
      <div style="display: flex; gap: 2rem; align-items: center; flex-wrap: wrap;">
        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600;">
          <input type="radio" name="recipe_mode" value="saved" <?= (($_POST['recipe_mode'] ?? 'saved') === 'saved') ? 'checked' : '' ?> onchange="toggleRecipeMode('saved')">
          <span>Use Pre-Saved Product Recipe (BOM)</span>
        </label>
        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600;">
          <input type="radio" name="recipe_mode" value="custom" <?= (($_POST['recipe_mode'] ?? '') === 'custom') ? 'checked' : '' ?> onchange="toggleRecipeMode('custom')">
          <span>Define Custom Ingredients on-the-fly (Ad-hoc / Batch Specific)</span>
        </label>
      </div>
    </div>
  </div>

  <!-- 2A. Pre-saved BOM selection -->
  <div id="saved_recipe_box" class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
      <h2 class="card-title">2. Select Approved Product Recipe</h2>
    </div>
    <div class="card-body">
      <div class="form-group">
        <label class="form-label" for="bom_id">Approved Bill of Materials (BOM) <span style="color:var(--danger)">*</span></label>
        <select id="bom_id" name="bom_id" class="form-select">
          <option value="">-- Choose BOM --</option>
          <?php foreach ($boms as $b): ?>
            <option value="<?= $b['id'] ?>" <?= (($default_bom_id === (int)$b['id']) || (($_POST['bom_id'] ?? '') == $b['id'])) ? 'selected' : '' ?>>
              <?= e($b['bom_number']) ?> (v<?= e($b['bom_version']) ?>) &bull; <?= e($b['item_code']) ?> - <?= e($b['item_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <!-- 2B. Custom On-The-Fly Formulation -->
  <div id="custom_recipe_box" class="card" style="margin-bottom: 1.5rem; display: none;">
    <div class="card-header">
      <h2 class="card-title">2. Custom Ingredient Formulation & Recipe Save Choice</h2>
    </div>
    <div class="card-body">
      <div class="form-group" style="max-width: 500px; margin-bottom: 1.25rem;">
        <label class="form-label" for="output_item_id">Manufactured Product <span style="color:var(--danger)">*</span></label>
        <select id="output_item_id" name="output_item_id" class="form-select">
          <option value="">-- Choose Product to Produce --</option>
          <?php foreach ($output_items as $oi): ?>
            <option value="<?= $oi['id'] ?>" <?= (($_POST['output_item_id'] ?? '') == $oi['id']) ? 'selected' : '' ?>>
              <?= e($oi['item_code']) ?> - <?= e($oi['item_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 0.75rem;">
        <label class="form-label" style="margin: 0;">Raw Material Components Required</label>
        <button type="button" class="btn btn-sm btn-secondary" onclick="addCustomMaterialRow()">+ Add Material Row</button>
      </div>

      <div class="table-responsive">
        <table class="table" id="customComponentsTable">
          <thead>
            <tr>
              <th style="width: 45%;">Raw Material SKU</th>
              <th style="width: 25%;">Required Quantity</th>
              <th style="width: 20%;">Wastage %</th>
              <th style="width: 10%;">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <select name="comp_item_id[]" class="form-select">
                  <option value="">-- Select Material --</option>
                  <?php foreach ($component_items as $ci): ?>
                    <option value="<?= $ci['id'] ?>"><?= e($ci['item_code']) ?> - <?= e($ci['item_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <input type="number" step="0.0001" min="0.0001" name="comp_qty[]" class="form-control" placeholder="Quantity">
              </td>
              <td>
                <input type="number" step="0.01" min="0" name="comp_wastage[]" class="form-control" value="0.00">
              </td>
              <td>
                <button type="button" class="btn btn-sm btn-danger" onclick="removeMaterialRow(this)">Remove</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- User Choice to Save Recipe or Not -->
      <div style="margin-top: 1.5rem; padding: 1.25rem; background: #f8fafc; border: 2px dashed #93c5fd; border-radius: 8px;">
        <label style="display: flex; align-items: flex-start; gap: 12px; cursor: pointer;">
          <input type="checkbox" name="save_recipe_master" value="1" id="save_recipe_master" <?= !empty($_POST['save_recipe_master']) ? 'checked' : '' ?> style="margin-top: 4px; transform: scale(1.25);">
          <div>
            <span style="font-weight: 700; font-size: 0.95rem; color: #1e293b;">
              💾 Save this formulation as a standard recipe for future production runs?
            </span>
            <p style="font-size: 0.82rem; color: #64748b; margin-top: 4px; line-height: 1.4;">
              &bull; <strong>Checked:</strong> The system saves this recipe permanently in the master BOM catalog for this product, allowing it to be reused for future batches.<br>
              &bull; <strong>Unchecked:</strong> The recipe is applied exclusively to this manufacturing order batch and will <em>not</em> be saved to the product's master recipe catalog.
            </p>
          </div>
        </label>
      </div>
    </div>
  </div>

  <!-- 3. Production Batch Scheduling & Target Facility -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">3. Production Scheduling & Target Warehouse</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="planned_qty">Planned Production Quantity <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.0001" min="0.0001" id="planned_qty" name="planned_qty" class="form-control" placeholder="e.g. 50" required value="<?= e($_POST['planned_qty'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="target_warehouse_id">Target Finished Goods Warehouse <span style="color:var(--danger)">*</span></label>
          <select id="target_warehouse_id" name="target_warehouse_id" class="form-select" required>
            <option value="">-- Select FG Warehouse --</option>
            <?php foreach ($warehouses as $wh): ?>
              <option value="<?= $wh['id'] ?>" <?= (($_POST['target_warehouse_id'] ?? '') == $wh['id']) ? 'selected' : '' ?>>
                <?= e($wh['warehouse_name']) ?> (<?= e($wh['warehouse_code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="planned_start_date">Scheduled Start Date</label>
          <input type="date" id="planned_start_date" name="planned_start_date" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="planned_end_date">Scheduled Completion Date</label>
          <input type="date" id="planned_end_date" name="planned_end_date" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="priority">Priority</label>
          <select id="priority" name="priority" class="form-select">
            <option value="low">Low</option>
            <option value="medium" selected>Medium</option>
            <option value="high">High</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="notes">Production Notes / Work Order Instructions</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Priority customer order or stock replenishment batch..."><?= e($_POST['notes'] ?? '') ?></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Create & Approve Order</button>
        <a href="<?= APP_URL ?>/modules/production/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </div>
  </div>
</form>

<script>
function toggleRecipeMode(mode) {
  const savedBox = document.getElementById('saved_recipe_box');
  const customBox = document.getElementById('custom_recipe_box');
  const bomSelect = document.getElementById('bom_id');
  const outputSelect = document.getElementById('output_item_id');

  if (mode === 'saved') {
    savedBox.style.display = 'block';
    customBox.style.display = 'none';
    bomSelect.required = true;
    outputSelect.required = false;
  } else {
    savedBox.style.display = 'none';
    customBox.style.display = 'block';
    bomSelect.required = false;
    outputSelect.required = true;
  }
}

function addCustomMaterialRow() {
  const tbody = document.getElementById('customComponentsTable').querySelector('tbody');
  const firstRow = tbody.querySelector('tr');
  const newRow = firstRow.cloneNode(true);
  newRow.querySelectorAll('input').forEach(i => i.value = i.name.includes('wastage') ? '0.00' : '');
  newRow.querySelectorAll('select').forEach(s => s.selectedIndex = 0);
  tbody.appendChild(newRow);
}

function removeMaterialRow(btn) {
  const tbody = document.getElementById('customComponentsTable').querySelector('tbody');
  if (tbody.querySelectorAll('tr').length > 1) {
    btn.closest('tr').remove();
  } else {
    alert('At least one component row must remain.');
  }
}

document.addEventListener('DOMContentLoaded', function() {
  const isCustom = document.querySelector('input[name="recipe_mode"][value="custom"]:checked');
  toggleRecipeMode(isCustom ? 'custom' : 'saved');
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
