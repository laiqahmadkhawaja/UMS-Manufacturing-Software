<?php
$page_title = 'Company Management';
require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('settings', 'manage');

$db = get_db_connection();
$current_cid = current_company_id();

// Handle Switch Active Company
if (isset($_GET['switch_id'])) {
    validate_csrf_request();
    $switch_id = (int)$_GET['switch_id'];

    $target = $db->prepare("SELECT * FROM companies WHERE id = ? AND status = 'active'");
    $target->execute([$switch_id]);
    $comp = $target->fetch();

    if ($comp) {
        $_SESSION['user']['company_id']      = $comp['id'];
        $_SESSION['user']['company_name']    = $comp['company_name'];
        $_SESSION['user']['company_code']    = $comp['company_code'];
        $_SESSION['user']['currency_code']   = $comp['currency_code'];
        $_SESSION['user']['currency_symbol'] = $comp['currency_symbol'];

        log_audit('companies', 'switch', $comp['id'], "Switched active workspace to company {$comp['company_name']}");
        set_flash('success', "Active workspace switched to: " . $comp['company_name']);
    } else {
        set_flash('error', "Invalid or inactive company.");
    }
    redirect(APP_URL . "/modules/companies/index.php");
}

// Handle Delete with Strict Dependency Check
if (isset($_GET['delete_id'])) {
    validate_csrf_request();

    $del_id = (int)$_GET['delete_id'];

    if ($del_id === 1) {
        set_flash('error', "The primary default system company (ID #1) cannot be deleted.");
        redirect(APP_URL . "/modules/companies/index.php");
    }

    if ($del_id === $current_cid) {
        set_flash('error', "Cannot delete the company you are currently active in. Switch to another company first.");
        redirect(APP_URL . "/modules/companies/index.php");
    }

    $cStmt = $db->prepare("SELECT company_code, company_name FROM companies WHERE id = ?");
    $cStmt->execute([$del_id]);
    $comp = $cStmt->fetch();

    if (!$comp) {
        set_flash('error', "Company not found.");
    } else {
        $deps = [];

        // Check branches
        $chkBr = $db->prepare("SELECT COUNT(*) FROM branches WHERE company_id = ?");
        $chkBr->execute([$del_id]);
        $brCount = (int)$chkBr->fetchColumn();
        if ($brCount > 0) $deps[] = "{$brCount} branch(es)";

        // Check warehouses
        $chkWh = $db->prepare("SELECT COUNT(*) FROM warehouses WHERE company_id = ?");
        $chkWh->execute([$del_id]);
        $whCount = (int)$chkWh->fetchColumn();
        if ($whCount > 0) $deps[] = "{$whCount} warehouse(s)";

        // Check items
        $chkItems = $db->prepare("SELECT COUNT(*) FROM items WHERE company_id = ?");
        $chkItems->execute([$del_id]);
        $itemCount = (int)$chkItems->fetchColumn();
        if ($itemCount > 0) $deps[] = "{$itemCount} catalog item(s)";

        // Check users
        $chkUsers = $db->prepare("SELECT COUNT(*) FROM users WHERE company_id = ?");
        $chkUsers->execute([$del_id]);
        $uCount = (int)$chkUsers->fetchColumn();
        if ($uCount > 0) $deps[] = "{$uCount} user(s)";

        // Check journal entries
        $chkJE = $db->prepare("SELECT COUNT(*) FROM journal_entries WHERE company_id = ?");
        $chkJE->execute([$del_id]);
        $jeCount = (int)$chkJE->fetchColumn();
        if ($jeCount > 0) $deps[] = "{$jeCount} general ledger transaction(s)";

        if (!empty($deps)) {
            set_flash('error', "Cannot delete company '{$comp['company_name']}': Dependent on " . implode(', ', $deps) . ". You can deactivate it instead.");
        } else {
            $del = $db->prepare("DELETE FROM companies WHERE id = ?");
            $del->execute([$del_id]);
            log_audit('companies', 'delete', $del_id, "Deleted independent company {$comp['company_code']}");
            set_flash('success', "Company '{$comp['company_name']}' deleted successfully.");
        }
    }
    redirect(APP_URL . "/modules/companies/index.php");
}

// Handle Add / Edit POST
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();

    $cid             = (int)($_POST['company_id'] ?? 0);
    $company_name    = trim($_POST['company_name'] ?? '');
    $company_code    = strtoupper(trim($_POST['company_code'] ?? ''));
    $phone           = trim($_POST['phone'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $tax_number      = trim($_POST['tax_number'] ?? '');
    $currency_code   = trim($_POST['currency_code'] ?? 'PKR');
    $currency_symbol = trim($_POST['currency_symbol'] ?? 'Rs');
    $costing_method  = trim($_POST['costing_method'] ?? 'FIFO');
    $industry_profile= trim($_POST['industry_profile'] ?? 'general');
    $address         = trim($_POST['address'] ?? '');
    $status          = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if (empty($company_name)) $errors[] = "Company Name is required.";
    if (empty($company_code)) {
        $company_code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $company_name), 0, 8));
    }

    if (empty($errors)) {
        if ($cid > 0) {
            // Update
            $chk = $db->prepare("SELECT id FROM companies WHERE company_code = ? AND id != ?");
            $chk->execute([$company_code, $cid]);
            if ($chk->fetch()) {
                $errors[] = "Company code '{$company_code}' is already registered.";
            } else {
                $upd = $db->prepare("
                    UPDATE companies
                    SET company_name = ?, company_code = ?, phone = ?, email = ?, tax_number = ?,
                        currency_code = ?, currency_symbol = ?, costing_method = ?, industry_profile = ?,
                        address = ?, status = ?
                    WHERE id = ?
                ");
                $upd->execute([
                    $company_name, $company_code, $phone, $email, $tax_number,
                    $currency_code, $currency_symbol, $costing_method, $industry_profile,
                    $address, $status, $cid
                ]);

                // If updating current company, sync session
                if ($cid === $current_cid) {
                    $_SESSION['user']['company_name']    = $company_name;
                    $_SESSION['user']['company_code']    = $company_code;
                    $_SESSION['user']['currency_code']   = $currency_code;
                    $_SESSION['user']['currency_symbol'] = $currency_symbol;
                }

                log_audit('companies', 'edit', $cid, "Updated company {$company_code}");
                set_flash('success', "Company '{$company_name}' updated successfully.");
                redirect(APP_URL . "/modules/companies/index.php");
            }
        } else {
            // Insert
            $chk = $db->prepare("SELECT id FROM companies WHERE company_code = ?");
            $chk->execute([$company_code]);
            if ($chk->fetch()) {
                $errors[] = "Company code '{$company_code}' already exists.";
            } else {
                $ins = $db->prepare("
                    INSERT INTO companies (
                        company_code, company_name, phone, email, tax_number,
                        currency_code, currency_symbol, costing_method, industry_profile,
                        address, status, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $ins->execute([
                    $company_code, $company_name, $phone, $email, $tax_number,
                    $currency_code, $currency_symbol, $costing_method, $industry_profile,
                    $address, $status
                ]);
                $new_id = $db->lastInsertId();

                // Automatically create a default head-office branch for this new company
                $brIns = $db->prepare("
                    INSERT INTO branches (company_id, branch_code, branch_name, is_head_office, status, created_at)
                    VALUES (?, 'HQ-01', ?, 1, 'active', NOW())
                ");
                $brIns->execute([$new_id, $company_name . ' - Head Office']);

                // Create default warehouse
                $whIns = $db->prepare("
                    INSERT INTO warehouses (company_id, branch_id, warehouse_code, warehouse_name, warehouse_type, status, created_at)
                    VALUES (?, ?, 'WH-MAIN', 'Central Main Warehouse', 'general', 'active', NOW())
                ");
                $whIns->execute([$new_id, $db->lastInsertId()]);

                log_audit('companies', 'create', $new_id, "Created company {$company_code}");
                set_flash('success', "Company '{$company_name}' registered successfully with default HQ branch and main warehouse.");
                redirect(APP_URL . "/modules/companies/index.php");
            }
        }
    }
}

// Industry profiles (default + dynamically added)
$default_profiles = [
    'general'        => 'General Manufacturing',
    'textile'        => 'Garments & Textile',
    'furniture'      => 'Furniture & Woodworking',
    'plastic'        => 'Plastic & Polymer Products',
    'food'           => 'Food & Beverage Processing',
    'metal'          => 'Steel & Metal Fabrication',
    'chemical'       => 'Cosmetics & Chemical',
    'electronics'    => 'Electronics & Machinery',
    'packaging'      => 'Packaging & Printing',
    'pharmaceutical' => 'Pharmaceuticals & Healthcare',
    'automotive'     => 'Automotive & Auto Parts',
    'leather'        => 'Leather & Footwear'
];

$db->exec("
    CREATE TABLE IF NOT EXISTS industry_profiles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        profile_code VARCHAR(60) NOT NULL UNIQUE,
        profile_name VARCHAR(120) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$dbProfiles = $db->query("SELECT profile_code, profile_name FROM industry_profiles ORDER BY profile_name ASC")->fetchAll(PDO::FETCH_KEY_PAIR);
$all_profiles = array_merge($default_profiles, $dbProfiles);
asort($all_profiles);

// Fetch all companies with stats
$query = "
    SELECT c.*,
           (SELECT COUNT(*) FROM branches WHERE company_id = c.id) as branch_count,
           (SELECT COUNT(*) FROM warehouses WHERE company_id = c.id) as warehouse_count,
           (SELECT COUNT(*) FROM users WHERE company_id = c.id) as user_count,
           (SELECT COUNT(*) FROM items WHERE company_id = c.id) as item_count
    FROM companies c
    ORDER BY c.id ASC
";
$companies = $db->query($query)->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Company & Legal Entity Management</h1>
    <p class="page-subtitle">Configure multi-company manufacturing organizations, fiscal currencies, and industry presets</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="openAddModal()">
      <span>➕ Register Company</span>
    </button>
    <a href="<?= APP_URL ?>/modules/branches/index.php" class="btn btn-secondary">
      <span>🏢 Branches & Plants</span>
    </a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger">
    <ul style="margin:0; padding-left:1.25rem;">
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<!-- Inline Expandable Form: Add / Edit Company -->
<div id="companyFormSection" class="card" style="display:none; margin-bottom:1.5rem; border:1px solid #3b82f6; box-shadow:0 4px 16px rgba(59,130,246,0.12);">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; background:rgba(59,130,246,0.04); border-bottom:1px solid rgba(59,130,246,0.15);">
    <h3 class="card-title" id="formTitle" style="color:#1d4ed8; margin:0;">➕ Register New Company</h3>
    <button type="button" class="btn btn-sm btn-secondary" onclick="hideCompanyForm()">✕ Cancel</button>
  </div>
  <form method="POST" action="<?= APP_URL ?>/modules/companies/index.php">
    <?= csrf_field() ?>
    <input type="hidden" name="company_id" id="form_company_id" value="0">
    <div class="card-body">
      <!-- Inline Expandable Quick Add Industry Profile Section -->
      <div id="quickAddIndustrySection" class="card quick-master-panel" style="display:none; margin-bottom:1.25rem; border:1px solid #3b82f6; background:rgba(59,130,246,0.03); box-shadow:0 4px 12px rgba(59,130,246,0.1);">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; padding:0.6rem 1rem; border-bottom:1px solid rgba(59,130,246,0.15);">
          <h4 style="margin:0; font-size:0.95rem; color:#1d4ed8; font-weight:600;">➕ Quick Add Industry Profile</h4>
          <button type="button" class="btn btn-sm btn-secondary" onclick="toggleQuickIndustry(false)">✕ Close</button>
        </div>
        <div class="card-body" style="padding:1rem;">
          <div class="form-group" style="margin:0;">
            <label class="form-label">Industry Profile Name <span style="color:var(--danger)">*</span></label>
            <div style="display:flex; gap:0.5rem; margin-top:0.35rem;">
              <input type="text" data-name="profile_name" id="new_industry_name" class="form-control" placeholder="e.g. Pharmaceuticals & Healthcare, Ceramics & Tiles..." data-required="true" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_industry_profile', this.closest('.quick-master-panel'), 'form_industry_profile', 'quickAddIndustrySection');}">
              <button type="button" class="btn btn-primary" style="white-space:nowrap;" onclick="submitQuickMaster('add_industry_profile', this.closest('.quick-master-panel'), 'form_industry_profile', 'quickAddIndustrySection')">Save & Select</button>
              <button type="button" class="btn btn-secondary" onclick="toggleQuickIndustry(false)">Cancel</button>
            </div>
          </div>
        </div>
      </div>

      <div class="form-group" style="margin-bottom:1rem;">
        <label class="form-label">Company Legal Name *</label>
        <input type="text" name="company_name" id="form_company_name" class="form-control" required placeholder="e.g. Apex Industrial Manufacturing Ltd">
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Company Code *</label>
          <input type="text" name="company_code" id="form_company_code" class="form-control" placeholder="e.g. APEX">
        </div>
        <div class="form-group">
          <div class="field-label-row">
            <label class="form-label" for="form_industry_profile">Industry Profile</label>
            <button type="button" class="btn btn-xs btn-secondary" onclick="toggleQuickIndustry(true)">➕ Add Profile</button>
          </div>
          <select name="industry_profile" id="form_industry_profile" class="form-control">
            <?php foreach ($all_profiles as $pcode => $pname): ?>
              <option value="<?= e($pcode) ?>"><?= e($pname) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="grid grid-3" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Currency Symbol</label>
          <input type="text" name="currency_symbol" id="form_currency_symbol" class="form-control" value="Rs" placeholder="Rs, $, €">
        </div>
        <div class="form-group">
          <label class="form-label">Currency Code</label>
          <input type="text" name="currency_code" id="form_currency_code" class="form-control" value="PKR" placeholder="PKR, USD">
        </div>
        <div class="form-group">
          <label class="form-label">Costing Method</label>
          <select name="costing_method" id="form_costing_method" class="form-control">
            <option value="FIFO">FIFO (First In First Out)</option>
            <option value="WAC">Weighted Average (WAC)</option>
          </select>
        </div>
      </div>

      <div class="grid grid-3" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Phone</label>
          <input type="text" name="phone" id="form_phone" class="form-control" placeholder="+92 42 ...">
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" name="email" id="form_email" class="form-control" placeholder="info@apex.com">
        </div>
        <div class="form-group">
          <label class="form-label">Tax / NTN #</label>
          <input type="text" name="tax_number" id="form_tax_number" class="form-control" placeholder="NTN / STRN">
        </div>
      </div>

      <div class="grid grid-2" style="gap:1rem; margin-bottom:1rem;">
        <div class="form-group">
          <label class="form-label">Head Office Address</label>
          <textarea name="address" id="form_address" class="form-control" rows="2" placeholder="Registered office address..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Status *</label>
          <select name="status" id="form_status" class="form-control" required>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
      </div>
    </div>
    <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; background:rgba(0,0,0,0.01);">
      <button type="button" class="btn btn-secondary" onclick="hideCompanyForm()">Cancel</button>
      <button type="submit" class="btn btn-primary" id="formSubmitBtn">Save Company</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
    <h2 class="card-title">Registered Companies & Workspaces</h2>
    <span style="font-size:0.875rem; color:var(--text-muted);"><?= count($companies) ?> company(ies) registered</span>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Code</th>
          <th>Company Name</th>
          <th>Active Workspace</th>
          <th>Industry</th>
          <th>Currency</th>
          <th>Branches</th>
          <th>Warehouses</th>
          <th>Catalog Items</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($companies as $c): ?>
          <tr style="<?= ($c['id'] == $current_cid) ? 'background:rgba(37,99,235,0.05); font-weight:600;' : '' ?>">
            <td><code><?= e($c['company_code']) ?></code></td>
            <td>
              <strong><?= e($c['company_name']) ?></strong>
              <?php if ($c['phone'] || $c['email']): ?>
                <div style="font-size:0.75rem; color:var(--text-muted);">
                  <?= e($c['phone']) ?> <?= $c['email'] ? '&bull; ' . e($c['email']) : '' ?>
                </div>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($c['id'] == $current_cid): ?>
                <span class="badge badge-success">✓ Current Active</span>
              <?php else: ?>
                <a href="<?= APP_URL ?>/modules/companies/index.php?switch_id=<?= $c['id'] ?>&csrf_token=<?= csrf_token() ?>" class="btn btn-sm btn-secondary" style="font-size:0.75rem; padding:0.2rem 0.5rem;">
                  Switch Workspace
                </a>
              <?php endif; ?>
            </td>
            <td><span class="badge badge-info"><?= ucfirst(e($c['industry_profile'] ?? 'General')) ?></span></td>
            <td><?= e($c['currency_symbol']) ?> (<?= e($c['currency_code']) ?>)</td>
            <td><span class="badge badge-secondary"><?= (int)$c['branch_count'] ?></span></td>
            <td><span class="badge badge-secondary"><?= (int)$c['warehouse_count'] ?></span></td>
            <td><span class="badge badge-secondary"><?= (int)$c['item_count'] ?> items</span></td>
            <td>
              <span class="badge badge-<?= $c['status'] === 'active' ? 'success' : 'secondary' ?>">
                <?= ucfirst($c['status']) ?>
              </span>
            </td>
            <td>
              <div style="display:flex; gap:0.25rem;">
                <button type="button" class="btn btn-sm btn-secondary" onclick='openEditModal(<?= json_encode($c) ?>)'>
                  Edit
                </button>
                <?php if ($c['id'] != 1 && $c['id'] != $current_cid): ?>
                  <a href="<?= APP_URL ?>/modules/companies/index.php?delete_id=<?= $c['id'] ?>&csrf_token=<?= csrf_token() ?>" 
                     class="btn btn-sm btn-danger" 
                     onclick="return confirm('Are you sure you want to delete company \'<?= e($c['company_name']) ?>\'? Deletion is blocked if any branches, items or records exist.');">
                    Delete
                  </a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function openAddModal() {
  document.getElementById('formTitle').innerText = '➕ Register New Company';
  document.getElementById('formSubmitBtn').innerText = 'Save Company';
  document.getElementById('form_company_id').value = '0';
  document.getElementById('form_company_name').value = '';
  document.getElementById('form_company_code').value = '';
  document.getElementById('form_industry_profile').value = 'general';
  document.getElementById('form_currency_symbol').value = 'Rs';
  document.getElementById('form_currency_code').value = 'PKR';
  document.getElementById('form_costing_method').value = 'FIFO';
  document.getElementById('form_phone').value = '';
  document.getElementById('form_email').value = '';
  document.getElementById('form_tax_number').value = '';
  document.getElementById('form_address').value = '';
  document.getElementById('form_status').value = 'active';

  const sec = document.getElementById('companyFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('form_company_name').focus(), 150);
}

function openEditModal(c) {
  document.getElementById('formTitle').innerText = '✏️ Edit Company: ' + c.company_name;
  document.getElementById('formSubmitBtn').innerText = 'Update Company';
  document.getElementById('form_company_id').value = c.id;
  document.getElementById('form_company_name').value = c.company_name;
  document.getElementById('form_company_code').value = c.company_code;
  document.getElementById('form_industry_profile').value = c.industry_profile || 'general';
  document.getElementById('form_currency_symbol').value = c.currency_symbol || 'Rs';
  document.getElementById('form_currency_code').value = c.currency_code || 'PKR';
  document.getElementById('form_costing_method').value = c.costing_method || 'FIFO';
  document.getElementById('form_phone').value = c.phone || '';
  document.getElementById('form_email').value = c.email || '';
  document.getElementById('form_tax_number').value = c.tax_number || '';
  document.getElementById('form_address').value = c.address || '';
  document.getElementById('form_status').value = c.status;

  const sec = document.getElementById('companyFormSection');
  sec.style.display = 'block';
  sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  setTimeout(() => document.getElementById('form_company_name').focus(), 150);
}

function hideCompanyForm() {
  document.getElementById('companyFormSection').style.display = 'none';
}

function toggleQuickIndustry(show) {
  const el = document.getElementById('quickAddIndustrySection');
  if (!el) return;
  if (show === undefined) show = (el.style.display === 'none');
  el.style.display = show ? 'block' : 'none';
  if (show) {
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    setTimeout(() => {
      const inp = document.getElementById('new_industry_name');
      if (inp) inp.focus();
    }, 100);
  }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
