<?php
$page_title = 'System & Company Settings';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('settings', 'manage');

$db = get_db_connection();
$company_id = current_company_id();

$stmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
$stmt->execute([$company_id]);
$company = $stmt->fetch();

$roles = $db->query("SELECT id, role_name, role_slug, is_system FROM roles WHERE company_id = {$company_id} OR is_system = 1 ORDER BY id ASC")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $company_name    = trim($_POST['company_name'] ?? '');
    $address         = trim($_POST['address'] ?? '');
    $phone           = trim($_POST['phone'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $tax_number      = trim($_POST['tax_number'] ?? '');
    $currency_code   = trim($_POST['currency_code'] ?? 'PKR');
    $currency_symbol = trim($_POST['currency_symbol'] ?? 'Rs');
    $costing_method  = trim($_POST['costing_method'] ?? 'FIFO');
    $allow_neg_stock = isset($_POST['allow_negative_stock']) ? 1 : 0;

    if (empty($company_name)) $errors[] = "Company Name is required.";

    if (empty($errors)) {
        $update = $db->prepare("
            UPDATE companies
            SET company_name = ?, address = ?, phone = ?, email = ?, tax_number = ?,
                currency_code = ?, currency_symbol = ?, costing_method = ?,
                allow_negative_stock = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $update->execute([
            $company_name, $address, $phone, $email, $tax_number,
            $currency_code, $currency_symbol, $costing_method,
            $allow_neg_stock, $company_id
        ]);

        $_SESSION['user']['company_name'] = $company_name;
        $_SESSION['user']['currency_symbol'] = $currency_symbol;
        $_SESSION['user']['currency_code'] = $currency_code;

        log_audit('settings', 'update_company', $company_id, "Updated company profile parameters");
        set_flash('success', "Company settings updated successfully.");
        redirect(APP_URL . "/modules/settings/index.php");
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Company & System Configuration</h1>
    <p class="page-subtitle">Configure legal entity parameters, costing policies, tax identity, and security roles</p>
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

<div class="form-row form-row-2">
  <!-- Company Profile Form -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">🏢 Enterprise Company Profile</h2>
    </div>
    <div class="card-body">
      <form method="POST" action="<?= APP_URL ?>/modules/settings/index.php">
        <?= csrf_field() ?>

        <div class="form-group">
          <label class="form-label">Company Code (Locked)</label>
          <input type="text" class="form-control" value="<?= e($company['company_code']) ?>" disabled style="background-color:#f1f5f9;">
        </div>

        <div class="form-group">
          <label class="form-label" for="company_name">Company Trade Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="company_name" name="company_name" class="form-control" value="<?= e($company['company_name']) ?>" required>
        </div>

        <div class="form-row form-row-2">
          <div class="form-group">
            <label class="form-label" for="phone">Phone Number</label>
            <input type="text" id="phone" name="phone" class="form-control" value="<?= e($company['phone']) ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="email">Official Email</label>
            <input type="email" id="email" name="email" class="form-control" value="<?= e($company['email']) ?>">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="tax_number">Tax / NTN / VAT Registration</label>
          <input type="text" id="tax_number" name="tax_number" class="form-control" value="<?= e($company['tax_number']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="address">Factory & Corporate Address</label>
          <textarea id="address" name="address" class="form-control" rows="2"><?= e($company['address']) ?></textarea>
        </div>

        <div class="form-row form-row-3">
          <div class="form-group">
            <label class="form-label" for="currency_code">Currency Code</label>
            <input type="text" id="currency_code" name="currency_code" class="form-control" value="<?= e($company['currency_code']) ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="currency_symbol">Currency Symbol</label>
            <input type="text" id="currency_symbol" name="currency_symbol" class="form-control" value="<?= e($company['currency_symbol']) ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="costing_method">Inventory Valuation</label>
            <select id="costing_method" name="costing_method" class="form-select">
              <option value="FIFO" <?= ($company['costing_method'] === 'FIFO') ? 'selected' : '' ?>>FIFO (First-In, First-Out)</option>
              <option value="WAC" <?= ($company['costing_method'] === 'WAC') ? 'selected' : '' ?>>Weighted Average Cost (WAC)</option>
            </select>
          </div>
        </div>

        <div class="form-group" style="margin-top: 0.5rem;">
          <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem; cursor: pointer;">
            <input type="checkbox" name="allow_negative_stock" value="1" <?= ($company['allow_negative_stock']) ? 'checked' : '' ?>>
            <span>Allow Negative Stock Movements (Not recommended for live manufacturing)</span>
          </label>
        </div>

        <div style="margin-top: 1.5rem;">
          <button type="submit" class="btn btn-primary">Save Company Configuration</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Role Directory -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">🛡️ Registered System Roles (<?= count($roles) ?>)</h2>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive" style="max-height: 520px; overflow-y: auto;">
        <table class="table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Role Name</th>
              <th>Role Slug</th>
              <th>Type</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($roles as $r): ?>
              <tr>
                <td><?= $r['id'] ?></td>
                <td><strong><?= e($r['role_name']) ?></strong></td>
                <td><code><?= e($r['role_slug']) ?></code></td>
                <td>
                  <span class="badge <?= ($r['is_system']) ? 'badge-info' : 'badge-secondary' ?>">
                    <?= ($r['is_system']) ? 'System Role' : 'Custom' ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
