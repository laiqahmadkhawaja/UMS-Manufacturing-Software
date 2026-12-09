<?php
$page_title = 'Edit Counterparty';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('parties', 'edit');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM parties WHERE id = ? AND company_id = ?");
$stmt->execute([$id, $company_id]);
$party = $stmt->fetch();

if (!$party) {
    set_flash('error', "Party record not found.");
    redirect(APP_URL . "/modules/parties/index.php");
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $party_type         = trim($_POST['party_type'] ?? $party['party_type']);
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
    $status             = trim($_POST['status'] ?? 'active');

    if (empty($party_name)) $errors[] = "Party / Company Name is required.";
    if (empty($party_code)) $errors[] = "Party Code is required.";

    // Check unique code excluding current ID
    if (empty($errors)) {
        $chk = $db->prepare("SELECT id FROM parties WHERE company_id = ? AND party_code = ? AND id != ?");
        $chk->execute([$company_id, $party_code, $id]);
        if ($chk->fetch()) {
            $errors[] = "Party Code '{$party_code}' is already assigned to another party.";
        }
    }

    if (empty($errors)) {
        $upd = $db->prepare("
            UPDATE parties
            SET party_code = ?, party_name = ?, party_type = ?, contact_person = ?,
                phone = ?, whatsapp = ?, email = ?, tax_number = ?,
                billing_address = ?, shipping_address = ?,
                credit_limit = ?, credit_period_days = ?, status = ?, updated_at = NOW()
            WHERE id = ? AND company_id = ?
        ");
        $upd->execute([
            $party_code, $party_name, $party_type, $contact_person,
            $phone, $whatsapp, $email, $tax_number,
            $billing_address, $shipping_address,
            $credit_limit, $credit_period_days, $status,
            $id, $company_id
        ]);

        log_audit('parties', 'edit', $id, "Updated details for {$party_name} ({$party_code})");
        set_flash('success', "Counterparty '{$party_name}' updated successfully.");
        redirect(APP_URL . "/modules/parties/index.php");
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Edit: <?= e($party['party_name']) ?></h1>
    <p class="page-subtitle">Party Code: <?= e($party['party_code']) ?> &bull; Type: <?= ucfirst(e($party['party_type'])) ?></p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/parties/ledger.php?id=<?= $party['id'] ?>" class="btn btn-info">
      <span>📑 View Statement of Account (Ledger)</span>
    </a>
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
    <form method="POST" action="<?= APP_URL ?>/modules/parties/edit.php?id=<?= $party['id'] ?>">
      <?= csrf_field() ?>

      <!-- Counterparty Classification -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin-bottom: 1rem; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        1. Entity Identity & Classification
      </h3>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="party_type">Party Type <span style="color:var(--danger)">*</span></label>
          <select id="party_type" name="party_type" class="form-select" required>
            <option value="supplier" <?= ($party['party_type'] === 'supplier') ? 'selected' : '' ?>>Supplier / Vendor</option>
            <option value="customer" <?= ($party['party_type'] === 'customer') ? 'selected' : '' ?>>Customer / Client</option>
            <option value="both" <?= ($party['party_type'] === 'both') ? 'selected' : '' ?>>Both (Supplier & Customer)</option>
            <option value="subcontractor" <?= ($party['party_type'] === 'subcontractor') ? 'selected' : '' ?>>Subcontractor Facility</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label" for="party_code">Party Code <span style="color:var(--danger)">*</span></label>
          <input type="text" id="party_code" name="party_code" class="form-control" value="<?= e($party['party_code']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="status">Operational Status</label>
          <select id="status" name="status" class="form-select">
            <option value="active" <?= ($party['status'] === 'active') ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= ($party['status'] === 'inactive') ? 'selected' : '' ?>>Inactive</option>
          </select>
        </div>
      </div>

      <div class="form-row form-row-2" style="margin-top: 1rem;">
        <div class="form-group">
          <label class="form-label" for="party_name">Trade / Legal Entity Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="party_name" name="party_name" class="form-control" value="<?= e($party['party_name']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="tax_number">Tax / NTN / STRN / VAT Registration</label>
          <input type="text" id="tax_number" name="tax_number" class="form-control" value="<?= e($party['tax_number']) ?>">
        </div>
      </div>

      <!-- Contact Details -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin: 1.75rem 0 1rem 0; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        2. Contact Information
      </h3>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="contact_person">Key Contact Person</label>
          <input type="text" id="contact_person" name="contact_person" class="form-control" value="<?= e($party['contact_person']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="phone">Phone / Mobile</label>
          <input type="text" id="phone" name="phone" class="form-control" value="<?= e($party['phone']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="whatsapp">WhatsApp Number</label>
          <input type="text" id="whatsapp" name="whatsapp" class="form-control" value="<?= e($party['whatsapp']) ?>">
        </div>
      </div>

      <div class="form-group" style="margin-top: 1rem;">
        <label class="form-label" for="email">Official Billing Email</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= e($party['email']) ?>">
      </div>

      <!-- Addresses -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin: 1.75rem 0 1rem 0; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        3. Addresses & Logistics
      </h3>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="billing_address">Billing Address</label>
          <textarea id="billing_address" name="billing_address" class="form-control" rows="2"><?= e($party['billing_address']) ?></textarea>
        </div>

        <div class="form-group">
          <label class="form-label" for="shipping_address">Delivery / Factory Dispatch Address</label>
          <textarea id="shipping_address" name="shipping_address" class="form-control" rows="2"><?= e($party['shipping_address']) ?></textarea>
        </div>
      </div>

      <!-- Commercial & Financial Settings -->
      <h3 style="font-size: 1.05rem; font-weight: 700; margin: 1.75rem 0 1rem 0; color: var(--text-main); border-bottom: 1px solid var(--border-color); padding-bottom: 0.5rem;">
        4. Credit Limits & Financial Balances
      </h3>

      <div class="form-row form-row-3">
        <div class="form-group">
          <label class="form-label" for="credit_limit">Credit Limit (Rs)</label>
          <input type="number" step="0.01" min="0" id="credit_limit" name="credit_limit" class="form-control" value="<?= e($party['credit_limit']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="credit_period_days">Credit Period (Days)</label>
          <input type="number" min="0" id="credit_period_days" name="credit_period_days" class="form-control" value="<?= (int)$party['credit_period_days'] ?>">
        </div>

        <div class="form-group">
          <label class="form-label">Current Balance (Calculated)</label>
          <input type="text" class="form-control" disabled value="<?= format_currency(abs($party['current_balance'])) ?> (<?= ($party['current_balance'] >= 0) ? 'Debit / Receivables' : 'Credit / Payables' ?>)" style="background:#f1f5f9; font-weight:700;">
        </div>
      </div>

      <div style="margin-top: 2rem; display: flex; gap: 0.75rem; justify-content: flex-end;">
        <a href="<?= APP_URL ?>/modules/parties/index.php" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary" style="padding: 0.6rem 2rem;">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
