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


// In-page Section & Panel Display Helpers (replaces overlay modals with inline expandable elements)
function openModal(id) {
  const el = document.getElementById(id);
  if (el) {
    el.style.display = 'block';
    el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    const firstInput = el.querySelector('input:not([type="hidden"]), select, textarea');
    if (firstInput) {
      setTimeout(() => firstInput.focus(), 100);
    }
  }
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (el) {
    el.style.display = 'none';
  }
}

// Close expandable inline panels with Escape key
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    document.querySelectorAll('[id$="FormSection"], [id^="quickAdd"]').forEach(m => {
      m.style.display = 'none';
    });
  }
});

// Quick Add Master via AJAX
async function submitQuickMaster(action, formOrContainer, selectTargetId, modalId) {
  let formData;
  if (formOrContainer instanceof HTMLFormElement) {
    if (!formOrContainer.checkValidity()) {
      formOrContainer.reportValidity();
      return;
    }
    formData = new FormData(formOrContainer);
  } else if (formOrContainer && formOrContainer.querySelectorAll) {
    const inputs = Array.from(formOrContainer.querySelectorAll('input, select, textarea'));
    for (const inp of inputs) {
      const isReq = inp.required || inp.getAttribute('data-required') === 'true';
      if (isReq && (!inp.value || !inp.value.trim())) {
        inp.focus();
        showToast('Please fill in required fields.', 'error');
        return;
      }
    }
    formData = new FormData();
    inputs.forEach(input => {
      const fieldName = input.getAttribute('data-name') || input.name;
      if (fieldName && !input.disabled) {
        if (input.type === 'checkbox' || input.type === 'radio') {
          if (input.checked) formData.append(fieldName, input.value);
        } else {
          formData.append(fieldName, input.value);
        }
      }
    });
  } else {
    formData = new FormData();
  }

  formData.append('action', action);

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
  formData.append('csrf_token', csrfToken);

  const submitBtn = formOrContainer ? formOrContainer.querySelector('button[type="submit"], button.btn-primary') : null;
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
        select.appendChild(opt);
      } else if (action === 'add_category') {
        opt.value = res.data.id;
        opt.textContent = res.data.category_name;
        select.appendChild(opt);
      } else if (action === 'add_expense_category') {
        opt.value = res.data.category_name;
        opt.textContent = res.data.category_name;
        const customOpt = select.querySelector('option[value="__custom__"]');
        if (customOpt) {
          select.insertBefore(opt, customOpt);
        } else {
          select.appendChild(opt);
        }
      } else if (action === 'add_industry_profile') {
        opt.value = res.data.profile_code;
        opt.textContent = res.data.profile_name;
        select.appendChild(opt);
      } else if (action === 'add_unit') {
        opt.value = res.data.id;
        opt.textContent = `${res.data.unit_name} (${res.data.unit_symbol})`;
        select.appendChild(opt);
      }
      select.value = opt.value;
      // Trigger change event in case listeners exist
      select.dispatchEvent(new Event('change'));
    }

    showToast(res.message, 'success');

    if (formOrContainer instanceof HTMLFormElement) {
      formOrContainer.reset();
    } else if (formOrContainer && formOrContainer.querySelectorAll) {
      formOrContainer.querySelectorAll('input, select, textarea').forEach(inp => {
        if (inp.type !== 'button' && inp.type !== 'submit') {
          inp.value = '';
        }
      });
    }

    if (typeof closeQuickMaster === 'function') {
      closeQuickMaster(modalId);
    }
    if (typeof closeModal === 'function') {
      closeModal(modalId);
    }
    const modalEl = document.getElementById(modalId);
    if (modalEl) modalEl.style.display = 'none';

  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerText = originalBtnText;
    }
  }
}
