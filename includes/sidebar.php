<?php
/**
 * Shared Application Sidebar
 */

$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
?>
<aside class="app-sidebar" id="appSidebar">
  <div class="sidebar-header">
    <div class="brand-title">
      <span>⚙️ <?= e(APP_SHORT_NAME) ?></span>
      <span class="brand-badge">v1.0</span>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-title">Operations</div>
    <a href="<?= APP_URL ?>/dashboard.php" class="nav-link <?= ($current_page === 'dashboard.php') ? 'active' : '' ?>">
      <span class="nav-icon">📊</span>
      <span>Dashboard</span>
    </a>

    <?php if (has_permission('production', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/production/index.php" class="nav-link <?= ($current_dir === 'production') ? 'active' : '' ?>">
      <span class="nav-icon">🏭</span>
      <span>Manufacturing Orders</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('bom', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/bom/index.php" class="nav-link <?= ($current_dir === 'bom') ? 'active' : '' ?>">
      <span class="nav-icon">📋</span>
      <span>Bill of Materials (BOM)</span>
    </a>
    <?php endif; ?>

    <div class="nav-section-title">Supply & Stock</div>
    <?php if (has_permission('inventory', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/inventory/index.php" class="nav-link <?= ($current_dir === 'inventory' && $current_page !== 'ledger.php') ? 'active' : '' ?>">
      <span class="nav-icon">📦</span>
      <span>Warehouse Stock</span>
    </a>
    <a href="<?= APP_URL ?>/modules/warehouses/index.php" class="nav-link <?= ($current_dir === 'warehouses') ? 'active' : '' ?>">
      <span class="nav-icon">🏬</span>
      <span>Warehouse Master</span>
    </a>
    <a href="<?= APP_URL ?>/modules/inventory/ledger.php" class="nav-link <?= ($current_page === 'ledger.php') ? 'active' : '' ?>">
      <span class="nav-icon">📑</span>
      <span>Stock Ledger</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('items', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/items/index.php" class="nav-link <?= ($current_dir === 'items') ? 'active' : '' ?>">
      <span class="nav-icon">🏷️</span>
      <span>Universal Item Master</span>
    </a>
    <a href="<?= APP_URL ?>/modules/categories/index.php" class="nav-link <?= ($current_dir === 'categories') ? 'active' : '' ?>">
      <span class="nav-icon">📁</span>
      <span>Item Categories</span>
    </a>
    <a href="<?= APP_URL ?>/modules/units/index.php" class="nav-link <?= ($current_dir === 'units') ? 'active' : '' ?>">
      <span class="nav-icon">📏</span>
      <span>Units of Measure</span>
    </a>
    <a href="<?= APP_URL ?>/modules/item_types/index.php" class="nav-link <?= ($current_dir === 'item_types') ? 'active' : '' ?>">
      <span class="nav-icon">🗂️</span>
      <span>Item Types</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('parties', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/parties/index.php" class="nav-link <?= ($current_dir === 'parties') ? 'active' : '' ?>">
      <span class="nav-icon">👥</span>
      <span>Suppliers & Customers</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('purchases', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/purchases/index.php" class="nav-link <?= ($current_dir === 'purchases') ? 'active' : '' ?>">
      <span class="nav-icon">🛒</span>
      <span>Purchases & GRN</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('sales', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/sales/index.php" class="nav-link <?= ($current_dir === 'sales') ? 'active' : '' ?>">
      <span class="nav-icon">🚚</span>
      <span>Sales & Orders</span>
    </a>
    <?php endif; ?>

    <div class="nav-section-title">HR & Payroll</div>
    <?php if (has_permission('staff', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/staff/index.php" class="nav-link <?= ($current_dir === 'staff') ? 'active' : '' ?>">
      <span class="nav-icon">👷</span>
      <span>Staff Directory</span>
    </a>
    <a href="<?= APP_URL ?>/modules/departments/index.php" class="nav-link <?= ($current_dir === 'departments') ? 'active' : '' ?>">
      <span class="nav-icon">🏢</span>
      <span>Departments</span>
    </a>
    <?php endif; ?>
    <?php if (has_permission('payroll', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/payroll/index.php" class="nav-link <?= ($current_dir === 'payroll') ? 'active' : '' ?>">
      <span class="nav-icon">💵</span>
      <span>Payroll Management</span>
    </a>
    <?php endif; ?>

    <div class="nav-section-title">Finance & Reports</div>
    <?php if (has_permission('expenses', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/expenses/index.php" class="nav-link <?= ($current_dir === 'expenses') ? 'active' : '' ?>">
      <span class="nav-icon">🧾</span>
      <span>Expense Management</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('payments', 'view') || has_permission('parties', 'view') || has_permission('accounts', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/payments/index.php" class="nav-link <?= ($current_dir === 'payments') ? 'active' : '' ?>">
      <span class="nav-icon">💸</span>
      <span>Payments & Receipts</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('accounts', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/accounts/index.php" class="nav-link <?= ($current_dir === 'accounts') ? 'active' : '' ?>">
      <span class="nav-icon">💳</span>
      <span>General Ledger & COA</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('reports', 'view')): ?>
    <a href="<?= APP_URL ?>/modules/reports/index.php" class="nav-link <?= ($current_dir === 'reports') ? 'active' : '' ?>">
      <span class="nav-icon">📈</span>
      <span>Reports & Analytics</span>
    </a>
    <?php endif; ?>

    <?php if (has_permission('settings', 'manage')): ?>
    <div class="nav-section-title">System</div>
    <a href="<?= APP_URL ?>/modules/companies/index.php" class="nav-link <?= ($current_dir === 'companies') ? 'active' : '' ?>">
      <span class="nav-icon">🏢</span>
      <span>Companies</span>
    </a>
    <a href="<?= APP_URL ?>/modules/branches/index.php" class="nav-link <?= ($current_dir === 'branches') ? 'active' : '' ?>">
      <span class="nav-icon">📍</span>
      <span>Branches & Plants</span>
    </a>
    <a href="<?= APP_URL ?>/modules/settings/index.php" class="nav-link <?= ($current_dir === 'settings') ? 'active' : '' ?>">
      <span class="nav-icon">⚙️</span>
      <span>Settings & Roles</span>
    </a>
    <?php endif; ?>
  </nav>
</aside>
