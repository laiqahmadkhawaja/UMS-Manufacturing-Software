<!-- Quick Add Modals (Item Type, Category, Unit) Shared Component -->

<!-- 1. Modal: Add Item Type -->
<div class="modal-backdrop" id="modalAddType">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Add Item Type</h3>
      <button type="button" class="modal-close" onclick="closeModal('modalAddType')">&times;</button>
    </div>
    <form onsubmit="event.preventDefault(); submitQuickMaster('add_type', this, 'item_type', 'modalAddType');">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Type Name <span style="color:var(--danger)">*</span></label>
          <input type="text" name="type_name" class="form-control" placeholder="e.g. Chemical Additive" required>
        </div>
        <div class="form-group">
          <label class="form-label">Type Code (Optional)</label>
          <input type="text" name="type_code" class="form-control" placeholder="e.g. chemical_additive (auto-generated if empty)">
        </div>
        <div class="form-group">
          <label class="form-label">Description</label>
          <textarea name="description" class="form-control" rows="2" placeholder="Brief explanation of this item classification..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalAddType')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Item Type</button>
      </div>
    </form>
  </div>
</div>

<!-- 2. Modal: Add Category -->
<div class="modal-backdrop" id="modalAddCategory">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Add Item Category</h3>
      <button type="button" class="modal-close" onclick="closeModal('modalAddCategory')">&times;</button>
    </div>
    <form onsubmit="event.preventDefault(); submitQuickMaster('add_category', this, 'category_id', 'modalAddCategory');">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Category Name <span style="color:var(--danger)">*</span></label>
          <input type="text" name="category_name" class="form-control" placeholder="e.g. Aluminum Extrusions" required>
        </div>
        <div class="form-group">
          <label class="form-label">Category Code (Optional)</label>
          <input type="text" name="category_code" class="form-control" placeholder="e.g. CAT-ALUM (auto-generated if empty)">
        </div>
        <div class="form-group">
          <label class="form-label">Description</label>
          <textarea name="description" class="form-control" rows="2" placeholder="Category notes..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalAddCategory')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Category</button>
      </div>
    </form>
  </div>
</div>

<!-- 3. Modal: Add Unit -->
<div class="modal-backdrop" id="modalAddUnit">
  <div class="modal-dialog">
    <div class="modal-header">
      <h3 class="modal-title">Add Unit of Measurement</h3>
      <button type="button" class="modal-close" onclick="closeModal('modalAddUnit')">&times;</button>
    </div>
    <form onsubmit="event.preventDefault(); submitQuickMaster('add_unit', this, 'base_unit_id', 'modalAddUnit');">
      <div class="modal-body">
        <div class="form-row form-row-2">
          <div class="form-group">
            <label class="form-label">Unit Name <span style="color:var(--danger)">*</span></label>
            <input type="text" name="unit_name" class="form-control" placeholder="e.g. Rolls, Packs, Bundles" required>
          </div>
          <div class="form-group">
            <label class="form-label">Symbol / Abbreviation <span style="color:var(--danger)">*</span></label>
            <input type="text" name="unit_symbol" class="form-control" placeholder="e.g. Roll, Pk, Bdl" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Measurement Type</label>
          <select name="unit_type" class="form-select">
            <option value="count">Count / Quantity</option>
            <option value="weight">Weight (Mass)</option>
            <option value="length">Length</option>
            <option value="volume">Volume (Liquid/Gas)</option>
            <option value="area">Surface Area</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('modalAddUnit')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Unit</button>
      </div>
    </form>
  </div>
</div>
