<?php
$page_title = 'Record Payment / Receipt Voucher';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/numbering.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!has_permission('payments', 'create') && !has_permission('parties', 'create') && !has_permission('accounts', 'post')) {
    require_permission('payments', 'create');
}

$db = get_db_connection();
$company_id = current_company_id();

$type_param  = trim($_GET['type'] ?? 'payment');
if (!in_array($type_param, ['payment', 'receipt'])) {
    $type_param = 'payment';
}
$party_param = (int)($_GET['party_id'] ?? 0);
$ref_param   = trim($_GET['ref'] ?? '');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $payment_type   = trim($_POST['payment_type'] ?? 'payment');
    $party_id       = (int)($_POST['party_id'] ?? 0);
    $payment_date   = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $amount         = (float)($_POST['amount'] ?? 0);
    $payment_method = trim($_POST['payment_method'] ?? 'bank_transfer');
    $reference_no   = trim($_POST['reference_no'] ?? '');
    $bank_name      = trim($_POST['bank_name'] ?? '');
    $notes          = trim($_POST['notes'] ?? '');

    if (!in_array($payment_type, ['payment', 'receipt'])) {
        $errors[] = "Invalid voucher type selected.";
    }

    if ($party_id <= 0) {
        $errors[] = "Please select a counterparty (Supplier or Customer).";
    } else {
        $chkParty = $db->prepare("SELECT id, party_name, party_code, party_type FROM parties WHERE id = ? AND company_id = ?");
        $chkParty->execute([$party_id, $company_id]);
        $targetParty = $chkParty->fetch();
        if (!$targetParty) {
            $errors[] = "The selected counterparty does not exist in this company.";
        }
    }

    if ($amount <= 0) {
        $errors[] = "Payment amount must be greater than zero.";
    }

    if (empty($payment_date)) {
        $errors[] = "Payment date is required.";
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $doc_type = ($payment_type === 'payment') ? 'payment_voucher' : 'receipt_voucher';
            $voucher_no = generate_doc_number($doc_type, $company_id);

            $ins = $db->prepare("
                INSERT INTO payments (
                    company_id, voucher_no, payment_type, party_id, payment_date,
                    amount, payment_method, reference_no, bank_name, notes,
                    created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $ins->execute([
                $company_id, $voucher_no, $payment_type, $party_id, $payment_date,
                $amount, $payment_method, $reference_no ?: null, $bank_name ?: null, $notes ?: null,
                current_user_id()
            ]);
            $payment_id = $db->lastInsertId();

            // Synchronize counterparty running balance in real-time
            sync_party_balance($party_id, $company_id);

            $db->commit();

            $logAction = ($payment_type === 'payment') ? 'pay_supplier' : 'receive_customer';
            $typeName  = ($payment_type === 'payment') ? 'Supplier Payment' : 'Customer Receipt';
            log_audit('payments', $logAction, $payment_id, "Recorded {$typeName} {$voucher_no} of {$amount} for {$targetParty['party_name']}");

            set_flash('success', "{$typeName} voucher <strong>{$voucher_no}</strong> recorded successfully.");
            
            // If caller came from party ledger, return to ledger or payments list
            if (!empty($_POST['return_to_ledger'])) {
                redirect(APP_URL . "/modules/parties/ledger.php?id=" . $party_id);
            } else {
                redirect(APP_URL . "/modules/payments/index.php");
            }
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error recording transaction: " . $e->getMessage();
        }
    }
}

// Fetch all counterparties
$parties = $db->query("
    SELECT id, party_code, party_name, party_type, current_balance, credit_limit 
    FROM parties 
    WHERE company_id = {$company_id} AND status = 'active' 
    ORDER BY party_name ASC
")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">
      <?= ($type_param === 'payment') ? '💳 Pay Supplier (Payment Out)' : '💵 Receive from Customer (Payment In)' ?>
    </h1>
    <p class="page-subtitle">Record cash or bank transactions and update counterparty account statements</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/payments/index.php" class="btn btn-secondary">
      <span>⬅ Back to Vouchers</span>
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

<div class="card" style="max-width: 860px; margin: 0 auto 2rem;">
  <div class="card-body">
    <form method="POST" action="<?= APP_URL ?>/modules/payments/create.php?type=<?= e($type_param) ?>">
      <?= csrf_field() ?>
      <?php if (!empty($_GET['return_to_ledger'])): ?>
        <input type="hidden" name="return_to_ledger" value="1">
      <?php endif; ?>

      <!-- Voucher Type Selection -->
      <div class="form-group" style="margin-bottom: 1.5rem; background: #f8fafc; padding: 1rem; border-radius: 8px; border: 1px solid var(--border-color);">
        <label class="form-label" style="font-weight: 700; margin-bottom: 0.5rem;">Transaction Nature <span style="color:var(--danger)">*</span></label>
        <div style="display: flex; gap: 1.5rem;">
          <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: 600;">
            <input type="radio" name="payment_type" value="payment" <?= ($type_param === 'payment') ? 'checked' : '' ?> onchange="onTypeChange(this.value)">
            <span>💳 Payment to Supplier (Cash Outflow)</span>
          </label>
          <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: 600;">
            <input type="radio" name="payment_type" value="receipt" <?= ($type_param === 'receipt') ? 'checked' : '' ?> onchange="onTypeChange(this.value)">
            <span>💵 Collection from Customer (Cash Inflow)</span>
          </label>
        </div>
      </div>

      <div class="form-row form-row-2">
        <!-- Counterparty Dropdown -->
        <div class="form-group">
          <label class="form-label" for="party_id">Counterparty <span style="color:var(--danger)">*</span></label>
          <select id="party_id" name="party_id" class="form-select" required onchange="updatePartyInfo()">
            <option value="">-- Choose Supplier / Customer --</option>
            <?php foreach ($parties as $p): ?>
              <option value="<?= $p['id'] ?>" 
                      data-type="<?= e($p['party_type']) ?>" 
                      data-balance="<?= (float)$p['current_balance'] ?>"
                      data-limit="<?= (float)$p['credit_limit'] ?>"
                      <?= ($party_param == $p['id']) ? 'selected' : '' ?>>
                <?= e($p['party_name']) ?> (<?= e($p['party_code']) ?>) &bull; <?= ucfirst(e($p['party_type'])) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div id="partyBalanceBox" style="margin-top: 0.5rem; font-size: 0.85rem; display: none;"></div>
        </div>

        <!-- Payment Date -->
        <div class="form-group">
          <label class="form-label" for="payment_date">Transaction Date <span style="color:var(--danger)">*</span></label>
          <input type="date" id="payment_date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
      </div>

      <div class="form-row form-row-2">
        <!-- Amount -->
        <div class="form-group">
          <label class="form-label" for="amount">Amount Paid / Received (PKR) <span style="color:var(--danger)">*</span></label>
          <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="form-control" placeholder="0.00" required oninput="calculateImpact()" style="font-size: 1.15rem; font-weight: 700;">
          <div id="projectedBalanceBox" style="margin-top: 0.4rem; font-size: 0.82rem; color: var(--text-muted);"></div>
        </div>

        <!-- Payment Method -->
        <div class="form-group">
          <label class="form-label" for="payment_method">Payment Mode <span style="color:var(--danger)">*</span></label>
          <select id="payment_method" name="payment_method" class="form-select" required onchange="onMethodChange(this.value)">
            <option value="bank_transfer" selected>Bank Transfer (IBFT / RTGS)</option>
            <option value="cash">Cash in Hand</option>
            <option value="cheque">Bank Cheque / Draft</option>
            <option value="online">Online / Digital Gateway</option>
            <option value="other">Other / Pay Order</option>
          </select>
        </div>
      </div>

      <div class="form-row form-row-2" id="bankInfoRow">
        <!-- Reference # -->
        <div class="form-group">
          <label class="form-label" for="reference_no" id="refLabel">Transaction / Cheque #</label>
          <input type="text" id="reference_no" name="reference_no" class="form-control" placeholder="e.g. CHQ-482910 or TXN-99482" value="<?= e($ref_param) ?>">
        </div>

        <!-- Bank Name -->
        <div class="form-group">
          <label class="form-label" for="bank_name">Bank / Branch Name</label>
          <input type="text" id="bank_name" name="bank_name" class="form-control" placeholder="e.g. HBL Main Branch, Meezan Bank...">
        </div>
      </div>

      <!-- Notes / Memo -->
      <div class="form-group">
        <label class="form-label" for="notes">Narration / Payment Purpose</label>
        <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. Full settlement against Invoice #INV-1002, or partial advance against PO-1005..."></textarea>
      </div>

      <div style="margin-top: 1.75rem; display: flex; gap: 0.75rem; align-items: center;">
        <button type="submit" id="submitBtn" class="btn btn-primary" style="padding: 0.65rem 1.5rem; font-size: 0.95rem;">
          <?= ($type_param === 'payment') ? '💾 Confirm & Record Payment' : '💾 Confirm & Record Receipt' ?>
        </button>
        <a href="<?= APP_URL ?>/modules/payments/index.php" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</div>

<script>
let currentSelectedBalance = 0;

function onTypeChange(type) {
  const btn = document.getElementById('submitBtn');
  if (type === 'payment') {
    btn.className = 'btn btn-primary';
    btn.innerHTML = '💾 Confirm & Record Payment';
  } else {
    btn.className = 'btn btn-success';
    btn.innerHTML = '💾 Confirm & Record Receipt';
  }
  calculateImpact();
}

function onMethodChange(method) {
  const refLabel = document.getElementById('refLabel');
  if (method === 'cash') {
    refLabel.innerText = 'Voucher Slip # (Optional)';
  } else if (method === 'cheque') {
    refLabel.innerText = 'Cheque Number *';
  } else {
    refLabel.innerText = 'Transaction Reference / UTR #';
  }
}

function updatePartyInfo() {
  const select = document.getElementById('party_id');
  const opt = select.options[select.selectedIndex];
  const box = document.getElementById('partyBalanceBox');

  if (!opt || !opt.value) {
    box.style.display = 'none';
    currentSelectedBalance = 0;
    calculateImpact();
    return;
  }

  const balance = parseFloat(opt.getAttribute('data-balance') || '0');
  currentSelectedBalance = balance;

  const isDr = balance >= 0;
  const balanceText = 'Rs ' + Math.abs(balance).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const statusLabel = isDr ? 'Dr (Net Receivable)' : 'Cr (Net Payable)';
  const color = isDr ? 'var(--danger)' : 'var(--success)';

  box.style.display = 'block';
  box.innerHTML = `<strong>Current Statement Balance:</strong> <span style="font-weight:700; color:${color};">${balanceText} ${statusLabel}</span>`;
  
  calculateImpact();
}

function calculateImpact() {
  const amountVal = parseFloat(document.getElementById('amount').value || '0');
  const impactBox = document.getElementById('projectedBalanceBox');
  const type = document.querySelector('input[name="payment_type"]:checked').value;

  if (amountVal <= 0 || !document.getElementById('party_id').value) {
    impactBox.innerHTML = '';
    return;
  }

  // If paying supplier: party ledger gets debited (+amount to running balance)
  // If receiving from customer: party ledger gets credited (-amount from running balance)
  let projected = currentSelectedBalance;
  if (type === 'payment') {
    projected = currentSelectedBalance + amountVal;
  } else {
    projected = currentSelectedBalance - amountVal;
  }

  const isDr = projected >= 0;
  const projText = 'Rs ' + Math.abs(projected).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const statusLabel = isDr ? 'Dr (Net Receivable)' : 'Cr (Net Payable)';

  impactBox.innerHTML = `Predicted balance after this transaction: <strong>${projText} ${statusLabel}</strong>`;
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', () => {
  updatePartyInfo();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
