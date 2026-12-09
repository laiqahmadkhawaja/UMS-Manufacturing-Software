<?php
$page_title = 'Post Journal Voucher';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/functions.php';

require_permission('accounts', 'post');

$db = get_db_connection();
$company_id = current_company_id();

$accounts = $db->query("
    SELECT id, account_code, account_name, account_type 
    FROM accounts 
    WHERE company_id = {$company_id} AND status = 'active'
    ORDER BY account_code ASC
")->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $entry_date = trim($_POST['entry_date'] ?? date('Y-m-d'));
    $narration  = trim($_POST['narration'] ?? '');

    $acc_ids = $_POST['account_id'] ?? [];
    $debits  = $_POST['debit'] ?? [];
    $credits = $_POST['credit'] ?? [];
    $memos   = $_POST['memo'] ?? [];

    $lines = [];
    $total_debit = 0.0;
    $total_credit = 0.0;

    for ($i = 0; $i < count($acc_ids); $i++) {
        $aid = (int)$acc_ids[$i];
        $deb = (float)($debits[$i] ?? 0);
        $crd = (float)($credits[$i] ?? 0);
        $mem = trim($memos[$i] ?? '');

        if ($aid > 0 && ($deb > 0 || $crd > 0)) {
            $total_debit += $deb;
            $total_credit += $crd;
            $lines[] = [
                'account_id' => $aid,
                'debit'      => $deb,
                'credit'     => $crd,
                'narration'  => $mem ?: $narration
            ];
        }
    }

    if (count($lines) < 2) {
        $errors[] = "A journal entry requires at least 2 distinct accounting lines.";
    }

    if (abs($total_debit - $total_credit) > 0.001) {
        $errors[] = "Unbalanced voucher! Total Debits (" . number_format($total_debit, 2) . ") must equal Total Credits (" . number_format($total_credit, 2) . ").";
    }

    if (empty($errors)) {
        try {
            $result = post_journal_entry([
                'company_id'       => $company_id,
                'entry_date'       => $entry_date,
                'reference_type'   => 'Manual JV',
                'narration'        => $narration,
                'lines'            => $lines
            ]);

            log_audit('accounts', 'post_jv', $result['entry_id'], "Posted JV {$result['entry_number']} for amount {$total_debit}");
            set_flash('success', "Journal Entry {$result['entry_number']} posted successfully.");
            redirect(APP_URL . "/modules/accounts/index.php");
        } catch (Exception $e) {
            $errors[] = "Posting failed: " . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Post Balanced Journal Voucher</h1>
    <p class="page-subtitle">Manual double-entry adjusting entries, asset transfers, or operational expense bookings</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/accounts/index.php" class="btn btn-secondary">Back to COA</a>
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

<form method="POST" action="<?= APP_URL ?>/modules/accounts/journal.php">
  <?= csrf_field() ?>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">1. Voucher Header</h2>
    </div>
    <div class="card-body">
      <div class="form-row form-row-2">
        <div class="form-group">
          <label class="form-label" for="entry_date">Posting Date <span style="color:var(--danger)">*</span></label>
          <input type="date" id="entry_date" name="entry_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="narration">Voucher Narration / Header Memo <span style="color:var(--danger)">*</span></label>
          <input type="text" id="narration" name="narration" class="form-control" placeholder="e.g. Month-end factory utility accrual adjustment" required>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">2. Double-Entry Accounting Lines</h2>
      <button type="button" class="btn btn-sm btn-secondary" onclick="addJvRow()">+ Add Line</button>
    </div>
    <div class="card-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table" id="jvTable">
          <thead>
            <tr>
              <th style="width: 35%;">GL Account</th>
              <th style="width: 25%;">Line Memo</th>
              <th style="width: 18%;">Debit (Rs)</th>
              <th style="width: 18%;">Credit (Rs)</th>
              <th style="width: 4%;"></th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <select name="account_id[]" class="form-select" required>
                  <option value="">-- Select GL Account --</option>
                  <?php foreach ($accounts as $a): ?>
                    <option value="<?= $a['id'] ?>">
                      <?= e($a['account_code']) ?> - <?= e($a['account_name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="text" name="memo[]" class="form-control" placeholder="Memo..."></td>
              <td><input type="number" step="0.01" min="0" name="debit[]" class="form-control jv-debit" value="0.00" oninput="calculateJvTotals()"></td>
              <td><input type="number" step="0.01" min="0" name="credit[]" class="form-control jv-credit" value="0.00" oninput="calculateJvTotals()"></td>
              <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove(); calculateJvTotals();">×</button></td>
            </tr>
            <tr>
              <td>
                <select name="account_id[]" class="form-select" required>
                  <option value="">-- Select GL Account --</option>
                  <?php foreach ($accounts as $a): ?>
                    <option value="<?= $a['id'] ?>">
                      <?= e($a['account_code']) ?> - <?= e($a['account_name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="text" name="memo[]" class="form-control" placeholder="Memo..."></td>
              <td><input type="number" step="0.01" min="0" name="debit[]" class="form-control jv-debit" value="0.00" oninput="calculateJvTotals()"></td>
              <td><input type="number" step="0.01" min="0" name="credit[]" class="form-control jv-credit" value="0.00" oninput="calculateJvTotals()"></td>
              <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove(); calculateJvTotals();">×</button></td>
            </tr>
          </tbody>
          <tfoot>
            <tr style="font-weight: 700; background-color: var(--bg-main);">
              <td colspan="2" style="text-align: right;">Total Balanced Amounts:</td>
              <td id="lblTotalDebit">Rs 0.00</td>
              <td id="lblTotalCredit">Rs 0.00</td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>

  <div style="margin-top: 1rem; display: flex; gap: 0.75rem;">
    <button type="submit" class="btn btn-primary" id="btnSubmitJv">Post Balanced Journal Entry</button>
    <a href="<?= APP_URL ?>/modules/accounts/index.php" class="btn btn-secondary">Cancel</a>
  </div>
</form>

<script>
function addJvRow() {
  const table = document.getElementById('jvTable').querySelector('tbody');
  const firstRow = table.querySelector('tr');
  const newRow = firstRow.cloneNode(true);
  newRow.querySelectorAll('input').forEach(i => i.value = i.name.includes('memo') ? '' : '0.00');
  table.appendChild(newRow);
}

function calculateJvTotals() {
  let deb = 0, crd = 0;
  document.querySelectorAll('.jv-debit').forEach(i => deb += parseFloat(i.value || 0));
  document.querySelectorAll('.jv-credit').forEach(i => crd += parseFloat(i.value || 0));
  document.getElementById('lblTotalDebit').innerText = 'Rs ' + deb.toFixed(2);
  document.getElementById('lblTotalCredit').innerText = 'Rs ' + crd.toFixed(2);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
