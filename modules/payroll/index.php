<?php
$page_title = 'Payroll Management';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_permission('payroll', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// Filters
$cycle_filter  = (int)($_GET['cycle_id'] ?? 0);
$status_filter = trim($_GET['status'] ?? 'all');
$month_filter  = trim($_GET['month'] ?? '');

// Fetch cycles for filter
$cycles = $db->query("SELECT id, cycle_name, cycle_code FROM payroll_cycles WHERE company_id = {$company_id} ORDER BY is_system DESC, id ASC")->fetchAll();

// Base query
$query = "
    SELECT p.*, pc.cycle_name, pc.cycle_code, u.full_name as author_name,
           je.entry_number as journal_number,
           exp.expense_number as expense_voucher_number,
           acc_pay.account_name as payment_account_name,
           acc_exp.account_name as expense_account_name,
           (SELECT COUNT(*) FROM payroll_items WHERE payroll_id = p.id) as staff_count
    FROM payrolls p
    LEFT JOIN payroll_cycles pc ON p.payroll_cycle_id = pc.id
    LEFT JOIN users u ON p.created_by = u.id
    LEFT JOIN journal_entries je ON p.journal_entry_id = je.id
    LEFT JOIN expenses exp ON p.expense_id = exp.id
    LEFT JOIN accounts acc_pay ON p.payment_account_id = acc_pay.id
    LEFT JOIN accounts acc_exp ON p.expense_account_id = acc_exp.id
    WHERE p.company_id = ?
";
$params = [$company_id];

if ($cycle_filter > 0) {
    $query .= " AND p.payroll_cycle_id = ?";
    $params[] = $cycle_filter;
}

if (!empty($status_filter) && $status_filter !== 'all') {
    $query .= " AND p.status = ?";
    $params[] = $status_filter;
}

if (!empty($month_filter)) {
    $query .= " AND p.period_end LIKE ?";
    $params[] = "{$month_filter}%";
}

$query .= " ORDER BY p.period_end DESC, p.id DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$payrolls = $stmt->fetchAll();

// Metrics
$statsStmt = $db->prepare("
    SELECT 
        SUM(CASE WHEN status = 'paid' THEN total_net ELSE 0 END) as total_paid_all,
        SUM(CASE WHEN status = 'paid' AND period_end >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN total_net ELSE 0 END) as paid_this_month,
        SUM(CASE WHEN status IN ('draft', 'approved') THEN total_net ELSE 0 END) as pending_disbursement,
        COUNT(CASE WHEN status IN ('draft', 'approved') THEN 1 END) as pending_runs_count,
        COUNT(*) as total_runs
    FROM payrolls
    WHERE company_id = ?
");
$statsStmt->execute([$company_id]);
$stats = $statsStmt->fetch();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Payroll Management & Wage Processing</h1>
    <p class="page-subtitle">Multi-frequency payroll processing for daily factory labor, weekly shifts, piece-rate output, and monthly staff</p>
  </div>
  <div class="page-actions">
    <?php if (has_permission('payroll', 'create')): ?>
      <a href="<?= APP_URL ?>/modules/payroll/create.php" class="btn btn-primary">
        <span>➕ Run New Payroll</span>
      </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/modules/staff/index.php" class="btn btn-secondary">
      <span>👷 Staff Directory</span>
    </a>
  </div>
</div>

<!-- KPI Metric Deck -->
<div class="kpi-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1.2rem; margin-bottom: 1.5rem;">
  
  <!-- Paid This Month -->
  <div style="background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #10b981; border-radius: 12px; padding: 1.2rem 1.35rem; box-shadow: 0 2px 6px rgba(0,0,0,0.03); transition: transform 0.2s, box-shadow 0.2s; display: flex; flex-direction: column; justify-content: space-between; gap: 0.85rem;" onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 8px 18px rgba(16,185,129,0.08)';" onmouseout="this.style.transform='none';this.style.boxShadow='0 2px 6px rgba(0,0,0,0.03)';">
    <div style="display: flex; justify-content: space-between; align-items: center;">
      <span style="font-size: 0.73rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em; color: #64748b;">Paid This Month</span>
      <div style="width: 36px; height: 36px; border-radius: 9px; background: #ecfdf5; border: 1px solid #d1fae5; display: flex; align-items: center; justify-content: center; color: #059669;">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="2" y="6" width="20" height="12" rx="2"></rect>
          <circle cx="12" cy="12" r="2"></circle>
          <path d="M6 12h.01M18 12h.01"></path>
        </svg>
      </div>
    </div>
    <div>
      <div style="font-size: 1.6rem; font-weight: 700; color: #047857; letter-spacing: -0.02em; line-height: 1.15;">
        Rs. <?= number_format($stats['paid_this_month'] ?? 0, 2) ?>
      </div>
    </div>
    <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.76rem; color: #64748b; padding-top: 0.4rem; border-top: 1px dashed #f1f5f9;">
      <span style="background: #ecfdf5; color: #065f46; font-weight: 600; padding: 0.15rem 0.5rem; border-radius: 9999px; font-size: 0.7rem;">✓ Settled</span>
      <span><?= date('F Y') ?> disbursements</span>
    </div>
  </div>

  <!-- Pending Approval / Payout -->
  <div style="background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #f59e0b; border-radius: 12px; padding: 1.2rem 1.35rem; box-shadow: 0 2px 6px rgba(0,0,0,0.03); transition: transform 0.2s, box-shadow 0.2s; display: flex; flex-direction: column; justify-content: space-between; gap: 0.85rem;" onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 8px 18px rgba(245,158,11,0.08)';" onmouseout="this.style.transform='none';this.style.boxShadow='0 2px 6px rgba(0,0,0,0.03)';">
    <div style="display: flex; justify-content: space-between; align-items: center;">
      <span style="font-size: 0.73rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em; color: #64748b;">Pending Disbursement</span>
      <div style="width: 36px; height: 36px; border-radius: 9px; background: #fffbeb; border: 1px solid #fef3c7; display: flex; align-items: center; justify-content: center; color: #d97706;">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="10"></circle>
          <polyline points="12 6 12 12 16 14"></polyline>
        </svg>
      </div>
    </div>
    <div>
      <div style="font-size: 1.6rem; font-weight: 700; color: <?= ($stats['pending_disbursement'] > 0) ? '#b45309' : '#0f172a' ?>; letter-spacing: -0.02em; line-height: 1.15;">
        Rs. <?= number_format($stats['pending_disbursement'] ?? 0, 2) ?>
      </div>
    </div>
    <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.76rem; color: #64748b; padding-top: 0.4rem; border-top: 1px dashed #f1f5f9;">
      <?php if (($stats['pending_disbursement'] ?? 0) > 0): ?>
        <span style="background: #fffbeb; color: #b45309; font-weight: 600; padding: 0.15rem 0.5rem; border-radius: 9999px; font-size: 0.7rem; border: 1px solid #fde68a;">⚠️ Action Required</span>
        <span><?= (int)$stats['pending_runs_count'] ?> run(s) awaiting payout</span>
      <?php else: ?>
        <span style="background: #f1f5f9; color: #475569; font-weight: 600; padding: 0.15rem 0.5rem; border-radius: 9999px; font-size: 0.7rem;">Clear</span>
        <span>No pending runs</span>
      <?php endif; ?>
    </div>
  </div>

  <!-- Total Cumulative Wages Paid -->
  <div style="background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #0284c7; border-radius: 12px; padding: 1.2rem 1.35rem; box-shadow: 0 2px 6px rgba(0,0,0,0.03); transition: transform 0.2s, box-shadow 0.2s; display: flex; flex-direction: column; justify-content: space-between; gap: 0.85rem;" onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 8px 18px rgba(2,132,199,0.08)';" onmouseout="this.style.transform='none';this.style.boxShadow='0 2px 6px rgba(0,0,0,0.03)';">
    <div style="display: flex; justify-content: space-between; align-items: center;">
      <span style="font-size: 0.73rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em; color: #64748b;">Lifetime Wages Paid</span>
      <div style="width: 36px; height: 36px; border-radius: 9px; background: #f0f9ff; border: 1px solid #e0f2fe; display: flex; align-items: center; justify-content: center; color: #0284c7;">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"></path>
          <path d="M3 5v14a2 2 0 0 0 2 2h16v-5"></path>
          <path d="M18 12a2 2 0 0 0 0 4h4v-4Z"></path>
        </svg>
      </div>
    </div>
    <div>
      <div style="font-size: 1.6rem; font-weight: 700; color: #0369a1; letter-spacing: -0.02em; line-height: 1.15;">
        Rs. <?= number_format($stats['total_paid_all'] ?? 0, 2) ?>
      </div>
    </div>
    <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.76rem; color: #64748b; padding-top: 0.4rem; border-top: 1px dashed #f1f5f9;">
      <span style="background: #f0f9ff; color: #0369a1; font-weight: 600; padding: 0.15rem 0.5rem; border-radius: 9999px; font-size: 0.7rem;">💼 Ledger</span>
      <span>Cumulative historical disbursements</span>
    </div>
  </div>

  <!-- Total Runs Count -->
  <div style="background: #ffffff; border: 1px solid #e2e8f0; border-top: 3px solid #6366f1; border-radius: 12px; padding: 1.2rem 1.35rem; box-shadow: 0 2px 6px rgba(0,0,0,0.03); transition: transform 0.2s, box-shadow 0.2s; display: flex; flex-direction: column; justify-content: space-between; gap: 0.85rem;" onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 8px 18px rgba(99,102,241,0.08)';" onmouseout="this.style.transform='none';this.style.boxShadow='0 2px 6px rgba(0,0,0,0.03)';">
    <div style="display: flex; justify-content: space-between; align-items: center;">
      <span style="font-size: 0.73rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.05em; color: #64748b;">Payroll Runs Executed</span>
      <div style="width: 36px; height: 36px; border-radius: 9px; background: #eef2ff; border: 1px solid #e0e7ff; display: flex; align-items: center; justify-content: center; color: #6366f1;">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
          <polyline points="14 2 14 8 20 8"></polyline>
          <line x1="16" y1="13" x2="8" y2="13"></line>
          <line x1="16" y1="17" x2="8" y2="17"></line>
        </svg>
      </div>
    </div>
    <div>
      <div style="font-size: 1.6rem; font-weight: 700; color: #312e81; letter-spacing: -0.02em; line-height: 1.15;">
        <?= (int)$stats['total_runs'] ?> <span style="font-size: 0.9rem; font-weight: 500; color: #64748b;">runs</span>
      </div>
    </div>
    <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.76rem; color: #64748b; padding-top: 0.4rem; border-top: 1px dashed #f1f5f9;">
      <span style="background: #eef2ff; color: #4338ca; font-weight: 600; padding: 0.15rem 0.5rem; border-radius: 9999px; font-size: 0.7rem;">📊 Filter</span>
      <span><?= count($payrolls) ?> runs currently in view</span>
    </div>
  </div>

</div>

<!-- Filter Bar -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-body" style="padding: 1rem 1.25rem;">
    <form method="GET" style="display:flex; flex-wrap:wrap; gap:1rem; align-items:flex-end;">
      <div style="flex:1; min-width:180px;">
        <label class="form-label" style="font-size:0.8rem; margin-bottom:0.25rem;">Payroll Cycle</label>
        <select name="cycle_id" class="form-control" onchange="this.form.submit()">
          <option value="0">All Cycles (Daily, Weekly, Monthly...)</option>
          <?php foreach ($cycles as $cyc): ?>
            <option value="<?= $cyc['id'] ?>" <?= ($cycle_filter == $cyc['id']) ? 'selected' : '' ?>>
              <?= e($cyc['cycle_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="flex:1; min-width:150px;">
        <label class="form-label" style="font-size:0.8rem; margin-bottom:0.25rem;">Status</label>
        <select name="status" class="form-control" onchange="this.form.submit()">
          <option value="all" <?= ($status_filter === 'all') ? 'selected' : '' ?>>All Statuses</option>
          <option value="draft" <?= ($status_filter === 'draft') ? 'selected' : '' ?>>Draft</option>
          <option value="approved" <?= ($status_filter === 'approved') ? 'selected' : '' ?>>Approved</option>
          <option value="paid" <?= ($status_filter === 'paid') ? 'selected' : '' ?>>Paid & Posted</option>
        </select>
      </div>

      <div style="flex:1; min-width:160px;">
        <label class="form-label" style="font-size:0.8rem; margin-bottom:0.25rem;">Month</label>
        <input type="month" name="month" class="form-control" value="<?= e($month_filter) ?>" onchange="this.form.submit()">
      </div>

      <div>
        <a href="<?= APP_URL ?>/modules/payroll/index.php" class="btn btn-secondary">Reset Filters</a>
      </div>
    </form>
  </div>
</div>

<!-- Payroll Runs Table -->
<div class="card">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h2 class="card-title">All Payroll Runs & Disbursements</h2>
    <span style="font-size:0.875rem; color:var(--text-muted);"><?= count($payrolls) ?> records found</span>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Run #</th>
          <th>Payroll Title & Cycle</th>
          <th>Period</th>
          <th>Staff Count</th>
          <th>Gross Pay</th>
          <th>Deductions</th>
          <th>Net Disbursement</th>
          <th>Accounting Post</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($payrolls)): ?>
          <tr>
            <td colspan="10" style="text-align:center; padding:2.5rem; color:var(--text-muted);">
              <div>💵 No payroll runs matching your search criteria.</div>
              <a href="<?= APP_URL ?>/modules/payroll/create.php" class="btn btn-primary" style="margin-top:1rem;">➕ Run Your First Payroll</a>
            </td>
          </tr>
        <?php else: foreach ($payrolls as $p): ?>
          <tr>
            <td>
              <a href="<?= APP_URL ?>/modules/payroll/view.php?id=<?= $p['id'] ?>" style="font-weight:700;">
                <code><?= e($p['payroll_number']) ?></code>
              </a>
            </td>
            <td>
              <div style="font-weight:600;"><?= e($p['title']) ?></div>
              <div style="display:flex; gap:0.4rem; align-items:center; margin-top:0.2rem;">
                <span class="badge badge-info" style="font-size:0.7rem; text-transform:uppercase;">
                  <?= e($p['cycle_name']) ?>
                </span>
                <?php if ($p['author_name']): ?>
                  <span style="font-size:0.75rem; color:var(--text-muted);">by <?= e($p['author_name']) ?></span>
                <?php endif; ?>
              </div>
            </td>
            <td>
              <div style="font-size:0.875rem; font-weight:500;">
                <?= date('d M Y', strtotime($p['period_start'])) ?>
              </div>
              <div style="font-size:0.75rem; color:var(--text-muted);">
                to <?= date('d M Y', strtotime($p['period_end'])) ?>
              </div>
            </td>
            <td>
              <span class="badge badge-secondary"><?= (int)$p['staff_count'] ?> staff</span>
            </td>
            <td>Rs. <?= number_format($p['total_gross'], 2) ?></td>
            <td style="color:var(--danger);">- Rs. <?= number_format($p['total_deductions'], 2) ?></td>
            <td>
              <strong style="color:var(--success); font-size:1.05rem;">
                Rs. <?= number_format($p['total_net'], 2) ?>
              </strong>
            </td>
            <td>
              <?php if ($p['journal_number'] || !empty($p['expense_voucher_number'])): ?>
                <?php if ($p['journal_number']): ?>
                  <a href="<?= APP_URL ?>/modules/accounts/view_entry.php?id=<?= $p['journal_entry_id'] ?>" style="font-size:0.8rem; font-weight:600;" title="View double-entry journal entry">
                    GL #<?= e($p['journal_number']) ?>
                  </a>
                <?php endif; ?>
                <?php if (!empty($p['expense_voucher_number'])): ?>
                  <div>
                    <a href="<?= APP_URL ?>/modules/expenses/print.php?id=<?= $p['expense_id'] ?>" target="_blank" style="font-size:0.75rem; color:var(--primary); font-weight:600;" title="View Expense Voucher">
                      🧾 <?= e($p['expense_voucher_number']) ?>
                    </a>
                  </div>
                <?php endif; ?>
                <div style="font-size:0.7rem; color:var(--text-muted);"><?= e($p['payment_account_name']) ?></div>
              <?php else: ?>
                <span style="font-size:0.75rem; color:var(--text-muted);">Unposted</span>
              <?php endif; ?>
            </td>
            <td>
              <?php
                $badgeClass = match($p['status']) {
                  'paid' => 'success',
                  'approved' => 'info',
                  default => 'secondary'
                };
              ?>
              <span class="badge badge-<?= $badgeClass ?>">
                <?= ucfirst($p['status']) ?>
              </span>
            </td>
            <td>
              <div style="display:flex; gap:0.35rem;">
                <a href="<?= APP_URL ?>/modules/payroll/view.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-secondary" title="View Details">
                  👁️ View
                </a>
                <a href="<?= APP_URL ?>/modules/payroll/slip.php?payroll_id=<?= $p['id'] ?>" target="_blank" class="btn btn-sm btn-secondary" title="Print All Pay Slips">
                  🖨️ Slips
                </a>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
