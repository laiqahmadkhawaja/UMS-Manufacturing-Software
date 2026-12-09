<?php
$page_title = 'Register New Counterparty';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('parties', 'create');

$db = get_db_connection();
$company_id = current_company_id();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $party_type         = trim($_POST['party_type'] ?? 'supplier');
    $party_code         = strtoupper(trim($_POST['party_code'] ?? ''));
    $party_name         = trim($_POST['party_name'] ?? '');
    $contact_person     = trim($_POST['contact_person'] ?? '');
    $phone              = trim($_POST['phone'] ?? '');
    $whatsapp           = trim($_POST['whatsapp'] ?? '');
    $email              = trim($_POST['email'] ?? '');
    $tax_number         = trim($_POST['tax_number'] ?? '');
    $billing_address    = trim($_POST['billing_address'] ?? '');
    $shipping_address   = trim($_POST['shipping_address'] ?? '');
    $credit_limit       = (float)($_POST['credit_limit'] ?? 0);
    $credit_period_days = (int)($_POST['credit_period_days'] ?? 0);
    $opening_balance    = (float)($_POST['opening_balance'] ?? 0);
    $balance_type       = trim($_POST['balance_type'] ?? 'debit'); // debit or credit
    $status             = trim($_POST['status'] ?? 'active');

    if ($balance_type === 'credit') {
        $opening_balance = -abs($opening_balance);
    } else {
        $opening_balance = abs($opening_balance);
    }

    if (empty($party_name)) $errors[] = "Party / Company Name is required.";
    
    // Auto-generate party code if left blank
    if (empty($party_code)) {
        $prefix = ($party_type === 'supplier') ? 'SUP-' : (($party_type === 'customer') ? 'CUST-' : 'PRT-');
        $seqStmt = $db->prepare("SELECT COUNT(*) + 1 FROM parties WHERE company_id = ? AND party_type = ?");
        $seqStmt->execute([$company_id, $party_type]);
        $seq = (int)$seqStmt->fetchColumn();
        $party_code = $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
    }

    // Check unique code
    if (empty($errors)) {
        $chk = $db->prepare("SELECT id FROM parties WHERE company_id = ? AND party_code = ?");
        $chk->execute([$company_id, $party_code]);
        if ($chk->fetch()) {
            $errors[] = "Party Code '{$party_code}' is already registered.";
        }
    }

    if (empty($errors)) {
        $ins = $db->prepare("
            INSERT INTO parties (
                company_id, party_code, party_name, party_type, contact_person,
                phone, whatsapp, email, tax_number, billing_address, shipping_address,
                credit_limit, credit_period_days, opening_balance, current_balance,
                status, created_at
            ) VALUES (
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, NOW()
            )
        ");
        $ins->execute([
            $company_id, $party_code, $party_name, $party_type, $contact_person,
            $phone, $whatsapp, $email, $tax_number, $billing_address, $shipping_address,
            $credit_limit, $credit_period_days, $opening_balance, $opening_balance,
            $status
        ]);
        $party_id = $db->lastInsertId();

        log_audit('parties', 'create', $party_id, "Registered new {$party_type} {$party_name} ({$party_code})");
        set_flash('success', "Counterparty '{$party_name}' registered successfully.");
        redirect(APP_URL . "/modules/parties/index.php");
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Register New Supplier / Customer</h1>
    <p class="page-subtitle">Add a commercial entity, vendor, customer or manufacturing subcontractor</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/parties/index.php" class="btn btn-secondary">
      <span>⬅ Back to Directory</span>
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

<div class="card" style="max-width: 960px;">
  <div class="card-body">
    <form method="POST" action="<?= APP_URL ?>/modules/parties/create.php">
      <?= csrf_field() ?>

      <!-- Counterparty Classification -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin-bottom: 1rem; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        1. Entity Identity & Classification
      </h3>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="party_type">Party Type <span style="color:var(--danger)">*</span></label>
          <select id="party_type" name="party_type" class="form-select" required>
            <option value="supplier" <?= (($_POST['party_type'] ?? '') === 'supplier') ? 'selected' : '' ?>>Supplier / Vendor</option>
            <option value="customer" <?= (($_POST['party_type'] ?? '') === 'customer') ? 'selected' : '' ?>>Customer / Client</option>
            <option value="both" <?= (($_POST['party_type'] ?? '') === 'both') ? 'selected' : '' ?>>Both (Supplier & Customer)</option>
            <option value="subcontractor" <?= (($_POST['party_type'] ?? '') === 'subcontractor') ? 'selected' : '' ?>>Subcontractor Facility</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="party_code">Party Code (Leave empty to auto-generate)</label>
          <input type="text" id="party_code" name="party_code" class="form-control" placeholder="e.g. SUP-001 or CUST-104" value="<?= e($_POST['party_code'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="status">Operational Status</label>
          <select id="status" name="status" class="form-select">
            <option value="active" selected>Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
      </div>

      <div class="form-row form-row-2" style="margin-top: 1rem;">
        <div class="form-group">
          <label class="form-label" for="party_name">Trade / Legal Entity Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="party_name" name="party_name" class="form-control" placeholder="e.g. Al-Madina Steel Mills Pvt Ltd" value="<?= e($_POST['party_name'] ?? '') ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="tax_number">Tax / NTN / STRN / VAT Registration</label>
          <input type="text" id="tax_number" name="tax_number" class="form-control" placeholder="e.g. NTN 1234567-8" value="<?= e($_POST['tax_number'] ?? '') ?>">
        </div>
      </div>

      <!-- Contact Details -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin: 1.75rem 0 1rem 0; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        2. Contact Information
      </h3>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="contact_person">Key Contact Person</label>
          <input type="text" id="contact_person" name="contact_person" class="form-control" placeholder="e.g. Muhammad Aslam" value="<?= e($_POST['contact_person'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="phone">Phone / Mobile</label>
          <input type="text" id="phone" name="phone" class="form-control" placeholder="e.g. +92 300 1234567" value="<?= e($_POST['phone'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="whatsapp">WhatsApp Number</label>
          <input type="text" id="whatsapp" name="whatsapp" class="form-control" placeholder="e.g. +92 300 1234567" value="<?= e($_POST['whatsapp'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group" style="margin-top: 1rem;">
        <label class="form-label" for="email">Official Billing Email</label>
        <input type="email" id="email" name="email" class="form-control" placeholder="e.g. accounts@supplier.com" value="<?= e($_POST['email'] ?? '') ?>">
      </div>

      <!-- Addresses -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin: 1.75rem 0 1rem 0; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        3. Addresses & Logistics
      </h3>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="billing_address">Billing Address</label>
          <textarea id="billing_address" name="billing_address" class="form-control" rows="2" placeholder="Corporate office / invoice address..."><?= e($_POST['billing_address'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label class="form-label" for="shipping_address">Delivery / Factory Dispatch Address</label>
          <textarea id="shipping_address" name="shipping_address" class="form-control" rows="2" placeholder="Warehouse / delivery site address..."><?= e($_POST['shipping_address'] ?? '') ?></textarea>
        </div>
      </div>

      <!-- Commercial & Financial Settings -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin: 1.75rem 0 1rem 0; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        4. Credit Limits & Opening Financial Balance
      </h3>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="credit_limit">Credit Limit (Rs)</label>
          <input type="number" step="0.01" min="0" id="credit_limit" name="credit_limit" class="form-control" placeholder="0.00" value="<?= e($_POST['credit_limit'] ?? '0.00') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="credit_period_days">Credit Period (Days)</label>
          <input type="number" min="0" id="credit_period_days" name="credit_period_days" class="form-control" placeholder="0" value="<?= e($_POST['credit_period_days'] ?? '0') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="opening_balance">Opening Balance</label>
          <div style="display: flex; gap: 0.5rem;">
            <input type="number" step="0.01" min="0" id="opening_balance" name="opening_balance" class="form-control" placeholder="0.00" value="<?= e($_POST['opening_balance'] ?? '0.00') ?>">
            <select name="balance_type" class="form-select" style="max-width: 110px;">
              <option value="debit" <?= (($_POST['balance_type'] ?? '') === 'debit') ? 'selected' : '' ?>>Debit (Dr)</option>
              <option value="credit" <?= (($_POST['balance_type'] ?? '') === 'credit') ? 'selected' : '' ?>>Credit (Cr)</option>
            </select>
          </div>
          <small style="color:var(--text-muted); font-size:0.75rem;">Dr = Customer owes us. Cr = We owe supplier.</small>
        </div>
      </div>

      <div style="margin-top: 2rem; display: flex; gap: 0.75rem; justify-content: flex-end;">
        <a href="<?= APP_URL ?>/modules/parties/index.php" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary" style="padding: 0.6rem 2rem;">Save Counterparty</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
