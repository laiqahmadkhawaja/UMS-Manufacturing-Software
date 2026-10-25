<?php
$page_title = 'Account General Ledger';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('accounts', 'view');

$db = get_db_connection();
$company_id = current_company_id();
$account_id = (int)($_GET['account_id'] ?? 0);

$accounts = $db->query("SELECT id, account_code, account_name FROM accounts WHERE company_id = {$company_id} ORDER BY account_code ASC")->fetchAll();

$lines = [];
$account = null;
if ($account_id > 0) {
    $accStmt = $db->prepare("SELECT * FROM accounts WHERE id = ? AND company_id = ?");
    $accStmt->execute([$account_id, $company_id]);
    $account = $accStmt->fetch();

    $stmt = $db->prepare("
        SELECT jel.*, je.entry_number, je.entry_date, je.reference_type, je.reference_number, je.narration as header_narration
        FROM journal_entry_lines jel
        JOIN journal_entries je ON jel.journal_entry_id = je.id
        WHERE jel.account_id = ? AND je.company_id = ?
        ORDER BY je.entry_date ASC, je.id ASC
    ");
    $stmt->execute([$account_id, $company_id]);
    $lines = $stmt->fetchAll();
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Account General Ledger</h1>
    <p class="page-subtitle">Detailed debit/credit transaction entries and running balance reconciliation</p>
  </div>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/accounts/index.php" class="btn btn-secondary">Chart of Accounts</a>
  </div>
</div>

<div class="card" style="margin-bottom: 1rem;">
  <div class="card-body" style="padding: 0.75rem 1rem;">
    <form method="GET" action="<?= APP_URL ?>/modules/accounts/ledger.php" style="display: flex; gap: 0.75rem; align-items: center;">
      <select name="account_id" class="form-select" style="max-width: 350px;" onchange="this.form.submit()">
        <option value="">-- Select GL Account to Inspect --</option>
        <?php foreach ($accounts as $a): ?>
          <option value="<?= $a['id'] ?>" <?= ($account_id === (int)$a['id']) ? 'selected' : '' ?>>
            <?= e($a['account_code']) ?> - <?= e($a['account_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-secondary">View Ledger</button>
    </form>
  </div>
</div>

<?php if ($account): ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title">
      GL [<?= e($account['account_code']) ?>] <?= e($account['account_name']) ?>
    </h2>
    <div style="font-weight: 700; color: var(--accent);">
      Current Balance: <?= format_currency($account['current_balance']) ?>
    </div>
  </div>
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Voucher #</th>
            <th>Reference</th>
            <th>Narration / Memo</th>
            <th style="text-align: right;">Debit</th>
            <th style="text-align: right;">Credit</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($lines)): ?>
            <tr>
              <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2rem;">No transaction entries posted to this account yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($lines as $ln): ?>
              <tr>
                <td><?= format_date($ln['entry_date']) ?></td>
                <td><strong style="font-family: monospace;"><?= e($ln['entry_number']) ?></strong></td>
                <td style="font-size: 0.8rem;"><?= e($ln['reference_type']) ?> <?= $ln['reference_number'] ? '(' . e($ln['reference_number']) . ')' : '' ?></td>
                <td><?= e($ln['line_narration'] ?: $ln['header_narration']) ?></td>
                <td style="text-align: right; color: <?= ($ln['debit'] > 0) ? 'var(--text-main)' : 'var(--text-muted)' ?>; font-weight: <?= ($ln['debit'] > 0) ? '600' : 'normal' ?>;">
                  <?= ($ln['debit'] > 0) ? format_currency($ln['debit']) : '-' ?>
                </td>
                <td style="text-align: right; color: <?= ($ln['credit'] > 0) ? 'var(--text-main)' : 'var(--text-muted)' ?>; font-weight: <?= ($ln['credit'] > 0) ? '600' : 'normal' ?>;">
                  <?= ($ln['credit'] > 0) ? format_currency($ln['credit']) : '-' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
