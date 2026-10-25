<?php
$page_title = 'Manage Categories';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/audit.php';

require_permission('items', 'view');

$db = get_db_connection();
$company_id = current_company_id();

// Handle Delete
if (isset($_GET['delete_id'])) {
    validate_csrf_request();
    require_permission('items', 'delete');

    $del_id = (int)$_GET['delete_id'];

    // Check if items use this category
    $chk = $db->prepare("SELECT COUNT(*) FROM items WHERE category_id = ? AND company_id = ?");
    $chk->execute([$del_id, $company_id]);
    $count = (int)$chk->fetchColumn();

    if ($count > 0) {
        set_flash('error', "Cannot delete category: {$count} item(s) are currently assigned to it.");
    } else {
        $del = $db->prepare("DELETE FROM item_categories WHERE id = ? AND company_id = ?");
        $del->execute([$del_id, $company_id]);
        log_audit('categories', 'delete', $del_id, "Deleted category ID {$del_id}");
        set_flash('success', "Category deleted successfully.");
    }
    header("Location: " . APP_URL . "/modules/categories/index.php");
    exit;
}

// Handle Add / Edit POST
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    require_permission('items', 'create');

    $cat_id        = (int)($_POST['category_id'] ?? 0);
    $category_name = trim($_POST['category_name'] ?? '');
    $category_code = trim($_POST['category_code'] ?? '');
    $description   = trim($_POST['description'] ?? '');

    if (empty($category_name)) $errors[] = "Category name is required.";

    $category_code = strtoupper(slugify($category_code ?: ('CAT-' . substr($category_name, 0, 8)), '-'));

    if (empty($errors)) {
        if ($cat_id > 0) {
            // Update
            $chk = $db->prepare("SELECT id FROM item_categories WHERE company_id = ? AND category_code = ? AND id != ?");
            $chk->execute([$company_id, $category_code, $cat_id]);
            if ($chk->fetch()) {
                $errors[] = "Category code '{$category_code}' is already in use.";
            } else {
                $upd = $db->prepare("
                    UPDATE item_categories
                    SET category_name = ?, category_code = ?, description = ?
                    WHERE id = ? AND company_id = ?
                ");
                $upd->execute([$category_name, $category_code, $description, $cat_id, $company_id]);
                log_audit('categories', 'edit', $cat_id, "Updated category {$category_code}");
                set_flash('success', "Category updated successfully.");
                header("Location: " . APP_URL . "/modules/categories/index.php");
                exit;
            }
        } else {
            // Insert
            $chk = $db->prepare("SELECT id FROM item_categories WHERE company_id = ? AND category_code = ?");
            $chk->execute([$company_id, $category_code]);
            if ($chk->fetch()) {
                $errors[] = "Category code '{$category_code}' already exists.";
            } else {
                $ins = $db->prepare("
                    INSERT INTO item_categories (company_id, category_code, category_name, description, created_at)
                    VALUES (?, ?, ?, ?, NOW())
                ");
                $ins->execute([$company_id, $category_code, $category_name, $description]);
                $new_id = $db->lastInsertId();
                log_audit('categories', 'create', $new_id, "Created category {$category_code}");
                set_flash('success', "Category created successfully.");
                header("Location: " . APP_URL . "/modules/categories/index.php");
                exit;
            }
        }
    }
}

// Fetch list with item count
$search = trim($_GET['q'] ?? '');
$query = "
    SELECT c.*, COUNT(i.id) as item_count
    FROM item_categories c
    LEFT JOIN items i ON c.id = i.category_id AND i.company_id = c.company_id
    WHERE c.company_id = ?
";
$params = [$company_id];

if (!empty($search)) {
    $query .= " AND (c.category_name LIKE ? OR c.category_code LIKE ?)";
    $term = "%{$search}%";
    $params[] = $term;
    $params[] = $term;
}

$query .= " GROUP BY c.id ORDER BY c.category_name ASC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$categories = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Item Categories</h1>
    <p class="page-subtitle">Organize and group raw materials, sub-assemblies, and finished inventory</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" onclick="openAddCategoryModal()">
      <span>➕ Create Category</span>
    </button>
    <a href="<?= APP_URL ?>/modules/items/index.php" class="btn btn-secondary">Item Master</a>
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

<!-- Search Bar -->
<div class="card" style="margin-bottom: 1rem;">
  <div class="card-body" style="padding: 0.75rem 1rem;">
    <form method="GET" action="<?= APP_URL ?>/modules/categories/index.php" style="display: flex; gap: 0.75rem;">
      <input type="text" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Search by Category Name or Code..." style="max-width: 320px;">
      <button type="submit" class="btn btn-secondary">Filter</button>
      <?php if (!empty($search)): ?>
        <a href="<?= APP_URL ?>/modules/categories/index.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Category Code</th>
            <th>Category Name</th>
            <th>Description</th>
            <th>Assigned Items</th>
            <th>Created Date</th>
            <th style="text-align: right;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($categories)): ?>
            <tr>
              <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2.5rem;">
                No categories found.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($categories as $cat): ?>
              <tr>
                <td><strong><?= e($cat['category_code']) ?></strong></td>
                <td><strong><?= e($cat['category_name']) ?></strong></td>
                <td style="color: var(--text-muted); font-size: 0.85rem;"><?= e($cat['description'] ?: '-') ?></td>
                <td>
                  <span class="badge badge-info"><?= $cat['item_count'] ?> Items</span>
                </td>
                <td><?= format_date($cat['created_at']) ?></td>
                <td style="text-align: right;">
                  <button type="button" class="btn btn-sm btn-secondary" onclick='openEditCategoryModal(<?= json_encode($cat) ?>)'>Edit</button>
                  <?php if ($cat['item_count'] == 0): ?>
                    <a href="<?= APP_URL ?>/modules/categories/index.php?delete_id=<?= $cat['id'] ?>&csrf_token=<?= e(csrf_token()) ?>" 
                       class="btn btn-sm btn-danger" 
                       onclick="return confirm('Are you sure you want to delete this category?');">
                      Delete
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal: Add / Edit Category -->
<div class="modal-backdrop" id="modalCategory">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title" id="catModalTitle">Create Category</h3>
      <button type="button" class="modal-close" onclick="closeModal('modalCategory')">&times;</button>
    </div>
    <form method="POST" action="<?= APP_URL ?>/modules/categories/index.php">
      <?= csrf_field() ?>
      <input type="hidden" name="category_id" id="edit_cat_id" value="0">

      <div class="modal-body">
        <div class="form-group">
          <label class="form-label" for="category_name">Category Name <span style="color:var(--danger)">*</span></label>
          <input type="text" id="cat_name" name="category_name" class="form-control" placeholder="e.g. Aluminum Alloys" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="category_code">Category Code</label>
          <input type="text" id="cat_code" name="category_code" class="form-control" placeholder="e.g. CAT-ALUM (auto-generated if empty)">
        </div>

        <div class="form-group">
          <label class="form-label" for="cat_desc">Description / Scope</label>
          <textarea id="cat_desc" name="description" class="form-control" rows="2" placeholder="Brief description of items grouped here..."></textarea>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalCategory')">Cancel</button>
        <button type="submit" class="btn btn-primary" id="catSubmitBtn">Save Category</button>
      </div>
    </form>
  </div>
</div>

<script>
function openAddCategoryModal() {
  document.getElementById('catModalTitle').innerText = 'Create Category';
  document.getElementById('catSubmitBtn').innerText = 'Create Category';
  document.getElementById('edit_cat_id').value = '0';
  document.getElementById('cat_name').value = '';
  document.getElementById('cat_code').value = '';
  document.getElementById('cat_desc').value = '';
  openModal('modalCategory');
}

function openEditCategoryModal(cat) {
  document.getElementById('catModalTitle').innerText = 'Edit Category: ' + cat.category_name;
  document.getElementById('catSubmitBtn').innerText = 'Update Category';
  document.getElementById('edit_cat_id').value = cat.id;
  document.getElementById('cat_name').value = cat.category_name;
  document.getElementById('cat_code').value = cat.category_code;
  document.getElementById('cat_desc').value = cat.description || '';
  openModal('modalCategory');
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
