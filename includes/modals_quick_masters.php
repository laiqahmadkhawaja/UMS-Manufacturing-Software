<!-- Quick Add Inline Panels (Item Type, Category, Unit) Shared Component -->
<div id="quickMastersContainer" style="margin-bottom: 1rem;">

  <!-- 1. Quick Add Item Type Panel -->
  <div id="quickAddType" class="card quick-master-panel" style="display:none; border: 1px solid #3b82f6; background: rgba(59,130,246,0.03); margin-bottom: 1rem; box-shadow: 0 4px 12px rgba(59,130,246,0.1);">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; padding: 0.75rem 1rem; border-bottom: 1px solid rgba(59,130,246,0.15);">
      <h4 style="margin:0; font-size: 0.95rem; color:#1d4ed8; font-weight: 600;">➕ Quick Add Item Type</h4>
      <button type="button" class="btn btn-sm btn-secondary" onclick="closeQuickMaster('quickAddType')">✕ Close</button>
    </div>
    <div class="quick-master-content">
      <div class="card-body" style="padding: 1rem;">
        <div class="grid grid-2" style="gap:1rem; margin-bottom:0.75rem;">
          <div class="form-group">
            <label class="form-label">Type Name <span style="color:var(--danger)">*</span></label>
            <input type="text" data-name="type_name" class="form-control" placeholder="e.g. Chemical Additive" data-required="true" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_type', this.closest('.quick-master-panel'), 'item_type', 'quickAddType');}">
          </div>
          <div class="form-group">
            <label class="form-label">Type Code (Optional)</label>
            <input type="text" data-name="type_code" class="form-control" placeholder="e.g. chemical_additive (auto-generated if empty)" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_type', this.closest('.quick-master-panel'), 'item_type', 'quickAddType');}">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Description</label>
          <input type="text" data-name="description" class="form-control" placeholder="Brief explanation of this item classification..." onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_type', this.closest('.quick-master-panel'), 'item_type', 'quickAddType');}">
        </div>
      </div>
      <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; padding: 0.6rem 1rem; background:rgba(0,0,0,0.01);">
        <button type="button" class="btn btn-secondary btn-sm" onclick="closeQuickMaster('quickAddType')">Cancel</button>
        <button type="button" class="btn btn-primary btn-sm" onclick="submitQuickMaster('add_type', this.closest('.quick-master-panel'), 'item_type', 'quickAddType')">Save & Select Type</button>
      </div>
    </div>
  </div>

  <!-- 2. Quick Add Category Panel -->
  <div id="quickAddCategory" class="card quick-master-panel" style="display:none; border: 1px solid #3b82f6; background: rgba(59,130,246,0.03); margin-bottom: 1rem; box-shadow: 0 4px 12px rgba(59,130,246,0.1);">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; padding: 0.75rem 1rem; border-bottom: 1px solid rgba(59,130,246,0.15);">
      <h4 style="margin:0; font-size: 0.95rem; color:#1d4ed8; font-weight: 600;">➕ Quick Add Category</h4>
      <button type="button" class="btn btn-sm btn-secondary" onclick="closeQuickMaster('quickAddCategory')">✕ Close</button>
    </div>
    <div class="quick-master-content">
      <div class="card-body" style="padding: 1rem;">
        <div class="grid grid-2" style="gap:1rem; margin-bottom:0.75rem;">
          <div class="form-group">
            <label class="form-label">Category Name <span style="color:var(--danger)">*</span></label>
            <input type="text" data-name="category_name" class="form-control" placeholder="e.g. Aluminum Extrusions" data-required="true" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_category', this.closest('.quick-master-panel'), 'category_id', 'quickAddCategory');}">
          </div>
          <div class="form-group">
            <label class="form-label">Category Code (Optional)</label>
            <input type="text" data-name="category_code" class="form-control" placeholder="e.g. CAT-ALUM (auto-generated if empty)" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_category', this.closest('.quick-master-panel'), 'category_id', 'quickAddCategory');}">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Description</label>
          <input type="text" data-name="description" class="form-control" placeholder="Category notes..." onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_category', this.closest('.quick-master-panel'), 'category_id', 'quickAddCategory');}">
        </div>
      </div>
      <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; padding: 0.6rem 1rem; background:rgba(0,0,0,0.01);">
        <button type="button" class="btn btn-secondary btn-sm" onclick="closeQuickMaster('quickAddCategory')">Cancel</button>
        <button type="button" class="btn btn-primary btn-sm" onclick="submitQuickMaster('add_category', this.closest('.quick-master-panel'), 'category_id', 'quickAddCategory')">Save & Select Category</button>
      </div>
    </div>
  </div>

  <!-- 3. Quick Add Unit Panel -->
  <div id="quickAddUnit" class="card quick-master-panel" style="display:none; border: 1px solid #3b82f6; background: rgba(59,130,246,0.03); margin-bottom: 1rem; box-shadow: 0 4px 12px rgba(59,130,246,0.1);">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; padding: 0.75rem 1rem; border-bottom: 1px solid rgba(59,130,246,0.15);">
      <h4 style="margin:0; font-size: 0.95rem; color:#1d4ed8; font-weight: 600;">➕ Quick Add Unit of Measurement</h4>
      <button type="button" class="btn btn-sm btn-secondary" onclick="closeQuickMaster('quickAddUnit')">✕ Close</button>
    </div>
    <div class="quick-master-content">
      <div class="card-body" style="padding: 1rem;">
        <div class="grid grid-3" style="gap:1rem;">
          <div class="form-group">
            <label class="form-label">Unit Name <span style="color:var(--danger)">*</span></label>
            <input type="text" data-name="unit_name" class="form-control" placeholder="e.g. Rolls, Packs, Bundles" data-required="true" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_unit', this.closest('.quick-master-panel'), 'base_unit_id', 'quickAddUnit');}">
          </div>
          <div class="form-group">
            <label class="form-label">Symbol / Abbr <span style="color:var(--danger)">*</span></label>
            <input type="text" data-name="unit_symbol" class="form-control" placeholder="e.g. Roll, Pk, Bdl" data-required="true" onkeydown="if(event.key==='Enter'){event.preventDefault(); submitQuickMaster('add_unit', this.closest('.quick-master-panel'), 'base_unit_id', 'quickAddUnit');}">
          </div>
          <div class="form-group">
            <label class="form-label">Measurement Type</label>
            <select data-name="unit_type" class="form-control">
              <option value="count">Count / Quantity</option>
              <option value="weight">Weight (Mass)</option>
              <option value="length">Length</option>
              <option value="volume">Volume (Liquid/Gas)</option>
              <option value="area">Surface Area</option>
            </select>
          </div>
        </div>
      </div>
      <div class="card-footer" style="display:flex; justify-content:flex-end; gap:0.5rem; padding: 0.6rem 1rem; background:rgba(0,0,0,0.01);">
        <button type="button" class="btn btn-secondary btn-sm" onclick="closeQuickMaster('quickAddUnit')">Cancel</button>
        <button type="button" class="btn btn-primary btn-sm" onclick="submitQuickMaster('add_unit', this.closest('.quick-master-panel'), 'base_unit_id', 'quickAddUnit')">Save & Select Unit</button>
      </div>
    </div>
  </div>

</div>

<script>
function openQuickMaster(id) {
  // Support both new IDs and old modal IDs
  let targetId = id;
  if (id === 'modalAddType') targetId = 'quickAddType';
  if (id === 'modalAddCategory') targetId = 'quickAddCategory';
  if (id === 'modalAddUnit') targetId = 'quickAddUnit';

  ['quickAddType', 'quickAddCategory', 'quickAddUnit'].forEach(secId => {
    const el = document.getElementById(secId);
    if (el) el.style.display = (secId === targetId) ? 'block' : 'none';
  });

  const sec = document.getElementById(targetId);
  if (sec) {
    sec.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    setTimeout(() => {
      const inp = sec.querySelector('input:not([type="hidden"])');
      if (inp) inp.focus();
    }, 100);
  }
}

function closeQuickMaster(id) {
  let targetId = id;
  if (id === 'modalAddType') targetId = 'quickAddType';
  if (id === 'modalAddCategory') targetId = 'quickAddCategory';
  if (id === 'modalAddUnit') targetId = 'quickAddUnit';

  const el = document.getElementById(targetId);
  if (el) el.style.display = 'none';
}

// Fallback handlers so openModal/closeModal in item forms seamlessly route here
if (typeof window.openModal !== 'function' || window.openModal.toString().indexOf('quick') === -1) {
  window.openModal = function(id) {
    openQuickMaster(id);
  };
  window.closeModal = function(id) {
    closeQuickMaster(id);
  };
}
</script>
