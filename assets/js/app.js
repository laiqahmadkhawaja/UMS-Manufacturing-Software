/**
 * Universal Manufacturing ERP Client Core JS
 */

document.addEventListener('DOMContentLoaded', () => {
  // Mobile Sidebar Toggle
  const menuToggle = document.getElementById('menuToggle');
  const sidebar = document.getElementById('appSidebar');
  const overlay = document.getElementById('sidebarOverlay');

  if (menuToggle && sidebar && overlay) {
    menuToggle.addEventListener('click', () => {
      sidebar.classList.toggle('show');
      overlay.classList.toggle('show');
    });

    overlay.addEventListener('click', () => {
      sidebar.classList.remove('show');
      overlay.classList.remove('show');
    });
  }

  // Toast Container
  if (!document.getElementById('toastContainer')) {
    const container = document.createElement('div');
    container.id = 'toastContainer';
    container.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;display:flex;flex-direction:column;gap:10px;max-width:350px;width:100%;pointer-events:none;';
    document.body.appendChild(container);
  }
});

// Toast Utility
function showToast(message, type = 'info') {
  const container = document.getElementById('toastContainer');
  if (!container) return;

  const toast = document.createElement('div');
  toast.style.cssText = `
    padding: 12px 16px;
    border-radius: 8px;
    font-size: 0.875rem;
    color: #fff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transition: opacity 0.3s ease, transform 0.3s ease;
    pointer-events: auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
  `;

  if (type === 'success') {
    toast.style.backgroundColor = '#10b981';
  } else if (type === 'error' || type === 'danger') {
    toast.style.backgroundColor = '#ef4444';
  } else if (type === 'warning') {
    toast.style.backgroundColor = '#f59e0b';
  } else {
    toast.style.backgroundColor = '#0284c7';
  }

  toast.innerHTML = `<span>${message}</span>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transform = 'translateY(10px)';
    setTimeout(() => toast.remove(), 300);
  }, 4000);
}


// Modal Utilities
function openModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) {
    modal.classList.add('show');
    const firstInput = modal.querySelector('input:not([type="hidden"]), select, textarea');
    if (firstInput) {
      setTimeout(() => firstInput.focus(), 100);
    }
  }
}

function closeModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) {
    modal.classList.remove('show');
  }
}

// Close modal when clicking backdrop
document.addEventListener('click', (e) => {
  if (e.target.classList.contains('modal-backdrop')) {
    e.target.classList.remove('show');
  }
});

// Close modal with Escape key
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-backdrop.show').forEach(m => m.classList.remove('show'));
  }
});

// Quick Add Master via AJAX
async function submitQuickMaster(action, form, selectTargetId, modalId) {
  const formData = new FormData(form);
  formData.append('action', action);

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
  formData.append('csrf_token', csrfToken);

  const submitBtn = form.querySelector('button[type="submit"]');
  const originalBtnText = submitBtn ? submitBtn.innerText : 'Save';
  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.innerText = 'Saving...';
  }

  try {
    const response = await fetch(window.APP_URL ? `${window.APP_URL}/ajax/quick_masters.php` : '/UMS/ajax/quick_masters.php', {
      method: 'POST',
      headers: {
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: formData
    });

    const res = await response.json();

    if (!response.ok || !res.success) {
      throw new Error(res.message || 'Operation failed.');
    }

    // Success: append to target select element and select it
    const select = document.getElementById(selectTargetId);
    if (select) {
      let opt = document.createElement('option');
      if (action === 'add_type') {
        opt.value = res.data.type_code;
        opt.textContent = res.data.type_name;
      } else if (action === 'add_category') {
        opt.value = res.data.id;
        opt.textContent = res.data.category_name;
      } else if (action === 'add_unit') {
        opt.value = res.data.id;
        opt.textContent = `${res.data.unit_name} (${res.data.unit_symbol})`;
      }
      select.appendChild(opt);
      select.value = opt.value;
      // Trigger change event in case listeners exist
      select.dispatchEvent(new Event('change'));
    }

    showToast(res.message, 'success');
    form.reset();
    closeModal(modalId);
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerText = originalBtnText;
    }
  }
}
