<?php
$page_title = 'Chart of Accounts';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../config/constants.php';

require_permission('accounts', 'view');

$db = get_db_connection();
$company_id = current_company_id();

$stmt = $db->prepare("
    SELECT * FROM accounts 
    WHERE company_id = ? 
    ORDER BY account_code ASC
");
$stmt->execute([$company_id]);
$accounts = $stmt->fetchAll();

// Group by type
$grouped = [];
foreach ($accounts as $acc) {
    $grouped[$acc['account_type']][] = $acc;
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Chart of Accounts & General Ledger</h1>
    <p class="page-subtitle">Double-entry accounting structure for manufacturing inventory, WIP, receivables, and payables</p>
  </div>
  <?php if (has_permission('accounts', 'post')): ?>
  <div class="page-actions">
    <a href="<?= APP_URL ?>/modules/accounts/journal.php" class="btn btn-primary">
      <span>➕ Post Journal Voucher</span>
    </a>
  </div>
  <?php endif; ?>
</div>

<?php foreach (['asset' => 'Assets (1000 - 1999)', 'liability' => 'Liabilities (2000 - 2999)', 'equity' => 'Equity & Capital (3000 - 3999)', 'revenue' => 'Operating & Other Revenues (4000 - 4999)', 'expense' => 'Manufacturing Costs & Expenses (5000 - 6999)'] as $typeKey => $title): ?>
  <?php if (!empty($grouped[$typeKey])): ?>
    <div class="card" style="margin-bottom: 1.25rem;">
      <div class="card-header">
        <h2 class="card-title"><?= e($title) ?></h2>
      </div>
      <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
          <table class="table">
            <thead>
              <tr>
                <th style="width: 15%;">Account Code</th>
                <th style="width: 40%;">Account Name</th>
                <th style="width: 20%;">Sub-Category</th>
                <th style="width: 15%; text-align: right;">Current Balance</th>
                <th style="width: 10%; text-align: center;">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($grouped[$typeKey] as $acc): ?>
                <tr>
                  <td><strong><?= e($acc['account_code']) ?></strong></td>
                  <td><strong><?= e($acc['account_name']) ?></strong></td>
                  <td style="font-size: 0.8rem; text-transform: capitalize; color: var(--text-muted);">
                    <?= str_replace('_', ' ', e($acc['sub_type'])) ?>
                  </td>
                  <td style="text-align: right; font-weight: 700;">
                    <?= format_currency($acc['current_balance']) ?>
                  </td>
                  <td style="text-align: center;">
                    <a href="<?= APP_URL ?>/modules/accounts/ledger.php?account_id=<?= $acc['id'] ?>" class="btn btn-sm btn-secondary">Ledger</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  <?php endif; ?>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
