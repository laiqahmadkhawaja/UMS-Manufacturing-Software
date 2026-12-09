<?php
$page_title = 'Edit Expense Voucher';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('expenses', 'edit');

$db = get_db_connection();
$company_id = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM expenses WHERE id = ? AND company_id = ?");
$stmt->execute([$id, $company_id]);
$expense = $stmt->fetch();

if (!$expense) {
    set_flash('error', "Expense record not found.");
    redirect(APP_URL . "/modules/expenses/index.php");
}

$standard_categories = [
    'Factory Electricity & Power',
    'Plant Maintenance & Repairs',
    'Fuel, Gas & Generator Diesel',
    'Packaging & Shipping Logistics',
    'Direct Factory Labour & Wages',
    'Salaries & Staff Wages',
    'Office Rent & Utilities',
    'Office Stationery & Supplies',
    'Staff Tea & Welfare Refreshments',
    'Vehicle Fuel & Transport',
    'Sales Commission & Marketing',
    'Bank Charges & Government Taxes',
    'Miscellaneous General Expenses'
];

$dbCats = $db->query("
    SELECT category_name FROM expense_categories WHERE company_id = {$company_id}
    UNION
    SELECT DISTINCT category FROM expenses WHERE company_id = {$company_id} AND category IS NOT NULL AND category != ''
")->fetchAll(PDO::FETCH_COLUMN);

$all_categories = array_values(array_unique(array_merge($standard_categories, $dbCats)));
sort($all_categories);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $expense_date   = trim($_POST['expense_date'] ?? $expense['expense_date']);
    $category_select= trim($_POST['category_select'] ?? '');
    $category_custom= trim($_POST['category_custom'] ?? '');
    $category       = !empty($category_custom) ? $category_custom : $category_select;
    $amount         = (float)($_POST['amount'] ?? 0);
    $payment_method = trim($_POST['payment_method'] ?? 'cash');
    $payee          = trim($_POST['payee'] ?? '');
    $reference_no   = trim($_POST['reference_no'] ?? '');
    $description    = trim($_POST['description'] ?? '');

    if (empty($category)) $errors[] = "Please select or specify an expense category.";
    if ($amount <= 0) $errors[] = "Expense amount must be greater than zero.";

    if (empty($errors)) {
        try {
            $upd = $db->prepare("
                UPDATE expenses
                SET expense_date = ?, category = ?, amount = ?, payment_method = ?,
                    payee = ?, reference_no = ?, description = ?, updated_at = NOW()
                WHERE id = ? AND company_id = ?
            ");
            $upd->execute([
                $expense_date, $category, $amount, $payment_method,
                $payee, $reference_no, $description, $id, $company_id
            ]);

            log_audit('expenses', 'edit', $id, "Updated expense {$expense['expense_number']}: Rs {$amount} for {$category}");
            set_flash('success', "Expense voucher updated successfully.");
            redirect(APP_URL . "/modules/expenses/index.php");
        } catch (Exception $e) {
            $errors[] = "Error updating expense: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
$is_custom_cat = !in_array($expense['category'], $standard_categories);
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Edit Expense: <?= e($expense['expense_number']) ?></h1>
    <p class="page-subtitle">Modify payment voucher details and particulars</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/expenses/index.php" class="btn btn-secondary">Back to Expenses</a>
  </div>
</div>

<?php if (!empty($expense['reference_no']) && strpos($expense['reference_no'], 'PAY-') === 0): ?>
  <div class="alert alert-info">
    ℹ️ This voucher was generated from Payroll disbursement <strong><a href="<?= APP_URL ?>/modules/payroll/view.php?payroll_num=<?= urlencode($expense['reference_no']) ?>" style="text-decoration:underline;"><?= e($expense['reference_no']) ?></a></strong>. The disbursed amount is synced with the finalized payroll ledger.
  </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul>
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="POST" action="<?= APP_URL ?>/modules/expenses/edit.php?id=<?= $id ?>">
  <?= csrf_field() ?>

  <div class="card" style="max-width: 850px;">
    <div class="card-header">
      <h2 class="card-title">Expense Payment Details</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="expense_date">Expense Date <span style="color:var(--danger)">*</span></label>
          <input type="date" id="expense_date" name="expense_date" class="form-control" value="<?= e($expense['expense_date']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="amount">Disbursed Amount (PKR) <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="form-control" value="<?= e($expense['amount']) ?>" required>
        </div>
      </div>

      <!-- Inline Expandable Quick Add Expense Category Section -->
      <div id="quickAddExpenseCategory" class="card quick-master-panel" style="display:none; margin-bottom:1.25rem; border:1px solid #3b82f6; background:rgba(59,130,246,0.03); box-shadow:0 4px 12px rgba(59,130,246,0.1);">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; padding:0.6rem 1rem; border-bottom:1px solid rgba(59,130,246,0.15);">
          <h4 style="margin:0; font-size:0.95rem; color:#1d4ed8; font-weight:600;">➕ Quick Add Expense Category</h4>
          <button type="button" class="btn btn-sm btn-secondary" onclick="toggleQuickExpenseCategory(false)">✕ Close</button>
        </div>
        <div class="card-body" style="padding:1rem;">
          <div class="form-group" style="margin:0;">
            <label class="form-label">Category / Expense Type Name <span style="color:var(--danger)">*</span></label>
            <div style="display:flex; gap:0.5rem; margin-top:0.35rem;">
              <input type="text" data-name="category_name" id="new_exp_cat_name" class="form-control" placeholder="e.g. Machine Lubricants, Diesel for Generator..." data-required="true" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_expense_category', this.closest('.quick-master-panel'), 'category_select', 'quickAddExpenseCategory');}">
              <button type="button" class="btn btn-primary" style="white-space:nowrap;" onclick="submitQuickMaster('add_expense_category', this.closest('.quick-master-panel'), 'category_select', 'quickAddExpenseCategory')">Save & Select</button>
              <button type="button" class="btn btn-secondary" onclick="toggleQuickExpenseCategory(false)">Cancel</button>
            </div>
          </div>
        </div>
      </div>

      <div class="form-row form-row-2">
        <div class="form-group">
          <div class="field-label-row">
            <label class="form-label" for="category_select">Expense Category <span style="color:var(--danger)">*</span></label>
            <button type="button" class="btn btn-xs btn-secondary" onclick="toggleQuickExpenseCategory(true)">➕ Add Category</button>
          </div>
          <select id="category_select" name="category_select" class="form-select" onchange="checkCustomCat(this.value)">
            <option value="">-- Choose Category --</option>
            <?php foreach ($all_categories as $sc): ?>
              <option value="<?= e($sc) ?>" <?= ($expense['category'] === $sc) ? 'selected' : '' ?>><?= e($sc) ?></option>
            <?php endforeach; ?>
            <option value="__custom__" <?= $is_custom_cat ? 'selected' : '' ?>>+ Custom / Other Category</option>
          </select>
        </div>

        <div class="form-group" id="custom_cat_box" style="<?= $is_custom_cat ? '' : 'display:none;' ?>">
          <label class="form-label" for="category_custom">Custom Category Name</label>
          <input type="text" id="category_custom" name="category_custom" class="form-control" value="<?= $is_custom_cat ? e($expense['category']) : '' ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="payment_method">Payment Mode</label>
          <select id="payment_method" name="payment_method" class="form-select">
            <option value="cash" <?= ($expense['payment_method'] === 'cash') ? 'selected' : '' ?>>Cash (Petty Cash)</option>
            <option value="bank_transfer" <?= ($expense['payment_method'] === 'bank_transfer') ? 'selected' : '' ?>>Bank Transfer (IBFT/Wire)</option>
            <option value="cheque" <?= ($expense['payment_method'] === 'cheque') ? 'selected' : '' ?>>Cheque</option>
            <option value="online" <?= ($expense['payment_method'] === 'online') ? 'selected' : '' ?>>Online Payment Portal</option>
            <option value="other" <?= ($expense['payment_method'] === 'other') ? 'selected' : '' ?>>Other</option>
          </select>
        </div>
      </div>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="payee">Payee / Recipient / Vendor</label>
          <input type="text" id="payee" name="payee" class="form-control" value="<?= e($expense['payee']) ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="reference_no">Bill / Receipt / Reference #</label>
          <input type="text" id="reference_no" name="reference_no" class="form-control" value="<?= e($expense['reference_no']) ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="description">Purpose / Description / Notes</label>
        <textarea id="description" name="description" class="form-control" rows="2"><?= e($expense['description']) ?></textarea>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Update Expense Voucher</button>
        <a href="<?= APP_URL ?>/modules/expenses/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </div>
  </div>
</form>

<script>
function checkCustomCat(val) {
  const box = document.getElementById('custom_cat_box');
  if (val === '__custom__') {
    box.style.display = 'block';
    document.getElementById('category_custom').focus();
  } else {
    box.style.display = 'none';
  }
}

function toggleQuickExpenseCategory(show) {
  const el = document.getElementById('quickAddExpenseCategory');
  if (!el) return;
  if (show === undefined) show = (el.style.display === 'none');
  el.style.display = show ? 'block' : 'none';
  if (show) {
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    setTimeout(() => {
      const inp = document.getElementById('new_exp_cat_name');
      if (inp) inp.focus();
    }, 100);
  }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
