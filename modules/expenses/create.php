<?php
$page_title = 'Record Operational Expense';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('expenses', 'create');

$db = get_db_connection();
$company_id = current_company_id();

// Fetch GL accounts for optional ledger posting
$expense_accounts = $db->query("
    SELECT id, account_code, account_name 
    FROM accounts 
    WHERE company_id = {$company_id} AND account_type = 'expense' AND status = 'active'
    ORDER BY account_code ASC
")->fetchAll();

$payment_accounts = $db->query("
    SELECT id, account_code, account_name, current_balance 
    FROM accounts 
    WHERE company_id = {$company_id} AND account_type = 'asset' AND account_code IN ('1010', '1020') AND status = 'active'
    ORDER BY account_code ASC
")->fetchAll();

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

// Ensure expense_categories table exists
$db->exec("
    CREATE TABLE IF NOT EXISTS expense_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        company_id INT NOT NULL,
        category_name VARCHAR(150) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_comp_exp_cat (company_id, category_name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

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

    $expense_date   = trim($_POST['expense_date'] ?? date('Y-m-d'));
    $category_select= trim($_POST['category_select'] ?? '');
    $category_custom= trim($_POST['category_custom'] ?? '');
    $category       = !empty($category_custom) ? $category_custom : $category_select;
    $amount         = (float)($_POST['amount'] ?? 0);
    $payment_method = trim($_POST['payment_method'] ?? 'cash');
    $payee          = trim($_POST['payee'] ?? '');
    $reference_no   = trim($_POST['reference_no'] ?? '');
    $description    = trim($_POST['description'] ?? '');
    
    $post_to_gl     = !empty($_POST['post_to_gl']);
    $exp_acc_id     = (int)($_POST['expense_account_id'] ?? 0);
    $pay_acc_id     = (int)($_POST['payment_account_id'] ?? 0);

    if (empty($category)) $errors[] = "Please select or specify an expense category.";
    if ($amount <= 0) $errors[] = "Expense amount must be greater than zero.";
    if ($post_to_gl) {
        if ($exp_acc_id <= 0) $errors[] = "Please select a debit expense account for general ledger posting.";
        if ($pay_acc_id <= 0) $errors[] = "Please select a credit payment account (Cash/Bank) for general ledger posting.";
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $expense_number = generate_doc_number('expense', $company_id);

            $ins = $db->prepare("
                INSERT INTO expenses (
                    company_id, expense_number, expense_date, category, expense_account_id,
                    payment_account_id, amount, payment_method, payee, reference_no,
                    description, status, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?, NOW())
            ");
            $ins->execute([
                $company_id, $expense_number, $expense_date, $category,
                ($exp_acc_id > 0 ? $exp_acc_id : null),
                ($pay_acc_id > 0 ? $pay_acc_id : null),
                $amount, $payment_method, $payee, $reference_no,
                $description, current_user_id()
            ]);
            $expense_id = $db->lastInsertId();

            // Post to double-entry general ledger if requested
            if ($post_to_gl && $exp_acc_id > 0 && $pay_acc_id > 0) {
                post_journal_entry([
                    'company_id'       => $company_id,
                    'entry_date'       => $expense_date,
                    'reference_type'   => 'Expense',
                    'reference_id'     => $expense_id,
                    'reference_number' => $expense_number,
                    'narration'        => "Expense: {$category} - {$payee} (" . ($description ?: 'Disbursement') . ")",
                    'lines'            => [
                        [
                            'account_id' => $exp_acc_id,
                            'debit'      => $amount,
                            'credit'     => 0.00,
                            'narration'  => "Expense: {$category} ({$expense_number})"
                        ],
                        [
                            'account_id' => $pay_acc_id,
                            'debit'      => 0.00,
                            'credit'     => $amount,
                            'narration'  => "Paid via {$payment_method} to {$payee}"
                        ]
                    ]
                ]);
            }

            $db->commit();
            log_audit('expenses', 'create', $expense_id, "Recorded expense {$expense_number} of Rs {$amount} for {$category}");
            set_flash('success', "Expense voucher {$expense_number} recorded successfully.");
            redirect(APP_URL . "/modules/expenses/index.php");
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $errors[] = "Error recording expense: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Record Factory / Operational Expense</h1>
    <p class="page-subtitle">Disburse cash, bank transfer, or supplier petty expense vouchers</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/expenses/index.php" class="btn btn-secondary">Back to Expenses</a>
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

<form method="POST" action="<?= APP_URL ?>/modules/expenses/create.php">
  <?= csrf_field() ?>

  <div class="card" style="max-width: 850px;">
    <div class="card-header">
      <h2 class="card-title">Expense Payment Details</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="expense_date">Expense Date <span style="color:var(--danger)">*</span></label>
          <input type="date" id="expense_date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="amount">Disbursed Amount (PKR) <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="form-control" placeholder="e.g. 15000.00" value="<?= e($_POST['amount'] ?? '') ?>" required>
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
              <option value="<?= e($sc) ?>" <?= (($_POST['category_select'] ?? '') === $sc) ? 'selected' : '' ?>><?= e($sc) ?></option>
            <?php endforeach; ?>
            <option value="__custom__" <?= (($_POST['category_select'] ?? '') === '__custom__') ? 'selected' : '' ?>>+ Custom / Other Category</option>
          </select>
        </div>

        <div class="form-group" id="custom_cat_box" style="<?= (($_POST['category_select'] ?? '') === '__custom__') ? '' : 'display:none;' ?>">
          <label class="form-label" for="category_custom">Custom Category Name</label>
          <input type="text" id="category_custom" name="category_custom" class="form-control" placeholder="Specify new category..." value="<?= e($_POST['category_custom'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="payment_method">Payment Mode</label>
          <select id="payment_method" name="payment_method" class="form-select">
            <option value="cash" <?= (($_POST['payment_method'] ?? 'cash') === 'cash') ? 'selected' : '' ?>>Cash (Petty Cash)</option>
            <option value="bank_transfer" <?= (($_POST['payment_method'] ?? '') === 'bank_transfer') ? 'selected' : '' ?>>Bank Transfer (IBFT/Wire)</option>
            <option value="cheque" <?= (($_POST['payment_method'] ?? '') === 'cheque') ? 'selected' : '' ?>>Cheque</option>
            <option value="online" <?= (($_POST['payment_method'] ?? '') === 'online') ? 'selected' : '' ?>>Online Payment Portal</option>
            <option value="other" <?= (($_POST['payment_method'] ?? '') === 'other') ? 'selected' : '' ?>>Other</option>
          </select>
        </div>
      </div>

      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="payee">Payee / Recipient / Vendor</label>
          <input type="text" id="payee" name="payee" class="form-control" placeholder="e.g. Utility Company, Hardware Store, Contractor" value="<?= e($_POST['payee'] ?? '') ?>">
        </div>

        <div class="form-group">
          <label class="form-label" for="reference_no">Bill / Receipt / Reference #</label>
          <input type="text" id="reference_no" name="reference_no" class="form-control" placeholder="e.g. INV-9872 or Slip #401" value="<?= e($_POST['reference_no'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="description">Purpose / Description / Notes</label>
        <textarea id="description" name="description" class="form-control" rows="2" placeholder="Provide details regarding the expense disbursement..."><?= e($_POST['description'] ?? '') ?></textarea>
      </div>

      <!-- Optional General Ledger Double-Entry Posting -->
      <div style="margin-top: 1.5rem; padding: 1.25rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 700; color: #1e293b;">
          <input type="checkbox" name="post_to_gl" id="post_to_gl" value="1" <?= !empty($_POST['post_to_gl']) ? 'checked' : '' ?> onchange="document.getElementById('gl_accounts_row').style.display = this.checked ? 'flex' : 'none';">
          <span>Automatically Post Double-Entry Voucher to General Ledger (GL)?</span>
        </label>
        <p style="font-size: 0.8rem; color: #64748b; margin: 4px 0 10px 24px;">
          Debit the relevant expense account and credit the source cash/bank asset account in financial statements.
        </p>

        <div id="gl_accounts_row" class="form-row form-row-2" style="<?= !empty($_POST['post_to_gl']) ? 'display:flex;' : 'display:none;' ?> margin-top: 10px;">
          <div class="form-group">
            <label class="form-label" for="expense_account_id">Debit Expense Account</label>
            <select id="expense_account_id" name="expense_account_id" class="form-select">
              <option value="">-- Choose Expense Account --</option>
              <?php foreach ($expense_accounts as $ea): ?>
                <option value="<?= $ea['id'] ?>" <?= (($_POST['expense_account_id'] ?? '') == $ea['id']) ? 'selected' : '' ?>>
                  <?= e($ea['account_code']) ?> &bull; <?= e($ea['account_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="payment_account_id">Credit Payment Source (Cash / Bank)</label>
            <select id="payment_account_id" name="payment_account_id" class="form-select">
              <option value="">-- Choose Asset Account --</option>
              <?php foreach ($payment_accounts as $pa): ?>
                <option value="<?= $pa['id'] ?>" <?= (($_POST['payment_account_id'] ?? '') == $pa['id']) ? 'selected' : '' ?>>
                  <?= e($pa['account_code']) ?> &bull; <?= e($pa['account_name']) ?> (Bal: <?= format_currency($pa['current_balance']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <div style="margin-top: 1.5rem; display: flex; gap: 0.75rem;">
        <button type="submit" class="btn btn-primary">Save Expense Voucher</button>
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
