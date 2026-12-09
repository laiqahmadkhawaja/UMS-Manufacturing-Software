<?php
$page_title = 'Edit Bill of Materials';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('bom', 'edit');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("
    SELECT b.*, i.item_code, i.item_name 
    FROM boms b
    JOIN items i ON b.output_item_id = i.id
    WHERE b.id = ? AND b.company_id = ?
");
$stmt->execute([$id, $company_id]);
$bom = $stmt->fetch();

if (!$bom) {
    set_flash('error', "BOM record not found.");
    redirect(APP_URL . "/modules/bom/index.php");
}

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

// Fetch current BOM components
$compStmt = $db->prepare("
    SELECT bc.*, i.item_code, i.item_name, u.unit_symbol 
    FROM bom_components bc
    JOIN items i ON bc.component_item_id = i.id
    JOIN units u ON bc.unit_id = u.id
    WHERE bc.bom_id = ?
");
$compStmt->execute([$id]);
$current_components = $compStmt->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $bom_number     = trim($_POST['bom_number'] ?? $bom['bom_number']);
    $output_item_id = (int)($_POST['output_item_id'] ?? $bom['output_item_id']);
    $output_qty     = (float)($_POST['output_qty'] ?? 1);
    $bom_version    = trim($_POST['bom_version'] ?? '1.0');
    $status         = trim($_POST['status'] ?? 'active');
    $routing        = trim($_POST['routing_instructions'] ?? '');
    $labour_est     = (float)($_POST['labour_cost_estimate'] ?? 0);
    $machine_est    = (float)($_POST['machine_cost_estimate'] ?? 0);
    $overhead_est   = (float)($_POST['overhead_cost_estimate'] ?? 0);

    $comp_ids  = $_POST['comp_item_id'] ?? [];
    $comp_qtys = $_POST['comp_qty'] ?? [];
    $comp_wast = $_POST['comp_wastage'] ?? [];

    if (empty($bom_number)) {
        $errors[] = "BOM reference number cannot be empty.";
    } else {
        $chkStmt = $db->prepare("SELECT id FROM boms WHERE company_id = ? AND bom_number = ? AND id != ?");
        $chkStmt->execute([$company_id, $bom_number, $id]);
        if ($chkStmt->fetch()) {
            $errors[] = "BOM Number '{$bom_number}' is already assigned to another Bill of Materials.";
        }
    }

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
            $out_unit_id = $outItem['base_unit_id'];

            // Calculate component total
            $total_material_cost = 0.0;
            $components_to_insert = [];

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
                throw new Exception("Please specify valid component items and quantities.");
            }

            $grand_est_cost = $total_material_cost + $labour_est + $machine_est + $overhead_est;

            // Update BOM header
            $updBOM = $db->prepare("
                UPDATE boms
                SET bom_number = ?, output_item_id = ?, output_qty = ?, output_unit_id = ?,
                    bom_version = ?, routing_instructions = ?, labour_cost_estimate = ?,
                    machine_cost_estimate = ?, overhead_cost_estimate = ?,
                    total_estimated_cost = ?, status = ?, updated_at = NOW()
                WHERE id = ? AND company_id = ?
            ");
            $updBOM->execute([
                $bom_number, $output_item_id, $output_qty, $out_unit_id,
                $bom_version, $routing, $labour_est,
                $machine_est, $overhead_est,
                $grand_est_cost, $status,
                $id, $company_id
            ]);

            // Re-sync components
            $db->prepare("DELETE FROM bom_components WHERE bom_id = ?")->execute([$id]);

            $insertComp = $db->prepare("
                INSERT INTO bom_components (bom_id, component_item_id, quantity, unit_id, wastage_percent, unit_cost, subtotal_cost)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($components_to_insert as $c) {
                $insertComp->execute([
                    $id, $c['item_id'], $c['qty'], $c['unit_id'], $c['wastage'], $c['cost'], $c['subtotal']
                ]);
            }

            $db->commit();
            log_audit('bom', 'edit', $id, "Updated BOM {$bom_number} (Version {$bom_version})");
            set_flash('success', "BOM {$bom_number} updated successfully.");
            redirect(APP_URL . "/modules/bom/view.php?id=" . $id);
        } catch (PDOException $e) {
            $db->rollBack();
            if ($e->getCode() == 23000 || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                $errors[] = "A Bill of Materials with number '{$bom_number}' already exists. Please choose a different number.";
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
    <h1 class="page-title">Edit BOM: <?= e($bom['bom_number']) ?></h1>
    <p class="page-subtitle">Product: <?= e($bom['item_code']) ?> - <?= e($bom['item_name']) ?></p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/bom/view.php?id=<?= $bom['id'] ?>" class="btn btn-secondary">
      <span>⬅ Back to Details</span>
    </a>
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

<form method="POST" action="<?= APP_URL ?>/modules/bom/edit.php?id=<?= $bom['id'] ?>">
  <?= csrf_field() ?>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">1. Header & Output Product</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="bom_number">BOM Reference # <span style="color:var(--danger)">*</span></label>
          <input type="text" id="bom_number" name="bom_number" class="form-control" value="<?= e($_POST['bom_number'] ?? $bom['bom_number']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="output_item_id">Manufactured Product <span style="color:var(--danger)">*</span></label>
          <select id="output_item_id" name="output_item_id" class="form-select" required>
            <?php foreach ($output_items as $oi): ?>
              <option value="<?= $oi['id'] ?>" <?= (($bom['output_item_id'] == $oi['id'])) ? 'selected' : '' ?>>
                <?= e($oi['item_code']) ?> - <?= e($oi['item_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="output_qty">Batch Output Quantity <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.0001" min="0.0001" id="output_qty" name="output_qty" class="form-control" value="<?= e($_POST['output_qty'] ?? $bom['output_qty']) ?>" required>
        </div>
      </div>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="bom_version">BOM Version</label>
          <input type="text" id="bom_version" name="bom_version" class="form-control" value="<?= e($_POST['bom_version'] ?? $bom['bom_version']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="status">Recipe Status</label>
          <select id="status" name="status" class="form-select">
            <option value="active" <?= (($_POST['status'] ?? $bom['status']) === 'active') ? 'selected' : '' ?>>Active</option>
            <option value="obsolete" <?= (($_POST['status'] ?? $bom['status']) === 'obsolete') ? 'selected' : '' ?>>Obsolete</option>
          </select>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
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
            <?php if (empty($current_components)): ?>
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
                  <button type="button" class="btn btn-sm btn-danger" onclick="removeRow(this)">Remove</button>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($current_components as $cc): ?>
                <tr>
                  <td>
                    <select name="comp_item_id[]" class="form-select" required>
                      <option value="">-- Select Component --</option>
                      <?php foreach ($component_items as $ci): ?>
                        <option value="<?= $ci['id'] ?>" <?= ($cc['component_item_id'] == $ci['id']) ? 'selected' : '' ?>>
                          <?= e($ci['item_code']) ?> - <?= e($ci['item_name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td>
                    <input type="number" step="0.0001" min="0.0001" name="comp_qty[]" class="form-control" value="<?= e($cc['quantity']) ?>" required>
                  </td>
                  <td>
                    <input type="number" step="0.01" min="0" name="comp_wastage[]" class="form-control" value="<?= e($cc['wastage_percent']) ?>">
                  </td>
                  <td>
                    <button type="button" class="btn btn-sm btn-danger" onclick="removeRow(this)">Remove</button>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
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
          <input type="number" step="0.01" min="0" id="labour_cost_estimate" name="labour_cost_estimate" class="form-control" value="<?= e($bom['labour_cost_estimate']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="machine_cost_estimate">Estimated Machine / Power Cost</label>
          <input type="number" step="0.01" min="0" id="machine_cost_estimate" name="machine_cost_estimate" class="form-control" value="<?= e($bom['machine_cost_estimate']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="overhead_cost_estimate">Allocated Overheads</label>
          <input type="number" step="0.01" min="0" id="overhead_cost_estimate" name="overhead_cost_estimate" class="form-control" value="<?= e($bom['overhead_cost_estimate']) ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="routing_instructions">Routing Instructions & Sequence Steps</label>
        <textarea id="routing_instructions" name="routing_instructions" class="form-control" rows="3"><?= e($bom['routing_instructions']) ?></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary" style="padding: 0.6rem 2rem;">Save BOM Changes</button>
        <a href="<?= APP_URL ?>/modules/bom/view.php?id=<?= $bom['id'] ?>" class="btn btn-secondary">Cancel</a>
      </div>
    </div>
  </div>
</form>

<template id="compRowTemplate">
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
      <button type="button" class="btn btn-sm btn-danger" onclick="removeRow(this)">Remove</button>
    </td>
  </tr>
</template>

<script>
function addComponentRow() {
  const table = document.getElementById('componentsTable').querySelector('tbody');
  const template = document.getElementById('compRowTemplate');
  const clone = template.content.cloneNode(true);
  table.appendChild(clone);
}

function removeRow(btn) {
  const tbody = btn.closest('tbody');
  if (tbody.querySelectorAll('tr').length > 1) {
    btn.closest('tr').remove();
  } else {
    alert('At least one component row must remain.');
  }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
