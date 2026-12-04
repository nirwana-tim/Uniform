/**
 * UNISTOK - GLOBAL APP MODAL MANAGER
 * Menangani modal notifikasi/alert responsif:
 * - Layar HP (< 768px): Muncul meluncur dari bawah (Bottom Sheet)
 * - Layar Tablet & Desktop (>= 768px): Modal dialog mengambang di tengah layar (Centered Dialog)
 */

function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

export function showAppModal(options) {
  const opts = typeof options === 'string' ? { message: options } : (options || {});
  const rawType = opts.type || 'success';
  const type = rawType === 'error' ? 'danger' : rawType;
  const defaultTitle = type === 'info'
    ? 'Informasi'
    : (type === 'warning'
        ? 'Perhatian'
        : (type === 'danger' ? 'Gagal' : 'Berhasil!'));
  const message = escapeHtml(opts.message || 'Operasi berhasil diproses.');
  const title = escapeHtml(opts.title || defaultTitle);
  const confirmText = escapeHtml(opts.confirmText || 'Oke, Mengerti');
  const cancelText = opts.cancelText ? escapeHtml(opts.cancelText) : null;
  const onCancel = opts.onCancel || null;
  const onConfirm = opts.onConfirm || null;

  let backdrop = document.getElementById('globalAlertBackdrop');
  let card = document.getElementById('globalAlertCard');

  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.id = 'globalAlertBackdrop';
    backdrop.className = 'alert-modal-backdrop';
    document.body.appendChild(backdrop);
  }

  if (!card) {
    card = document.createElement('div');
    card.id = 'globalAlertCard';
    card.className = 'alert-modal-card';
    document.body.appendChild(card);
  }

  const iconSvgMap = {
    info: '<svg width="28" height="28" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
    warning: '<svg width="28" height="28" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>',
    question: '<svg width="28" height="28" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
    danger: '<svg width="28" height="28" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
    success: '<svg width="28" height="28" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
  };
  const iconHtml = iconSvgMap[type] || iconSvgMap.success;

  const confirmBtnClass = type === 'danger' ? 'alert-modal-btn-danger' : 'alert-modal-btn-confirm';

  const actionsHtml = cancelText ? `
    <div class="alert-modal-actions">
      <button type="button" id="alertModalCancelBtn" class="alert-modal-btn-cancel">
        ${cancelText}
      </button>
      <button type="button" id="alertModalConfirmBtn" class="${confirmBtnClass}">
        ${confirmText}
      </button>
    </div>
  ` : `
    <button type="button" id="alertModalConfirmBtn" class="${type === 'danger' ? 'alert-modal-btn-danger' : 'alert-modal-btn'}">
      ${confirmText}
    </button>
  `;

  card.innerHTML = `
    <div class="alert-modal-handle"></div>
    <div class="alert-modal-icon ${type}">
      ${iconHtml}
    </div>
    <h3 class="alert-modal-title">${title}</h3>
    <p class="alert-modal-message">${message}</p>
    ${actionsHtml}
  `;

  let isClosing = false;
  function closeModal(callback) {
    if (isClosing) return;
    isClosing = true;
    backdrop.classList.remove('show');
    card.classList.remove('show');
    document.removeEventListener('keydown', handleKey);
    setTimeout(() => {
      if (typeof callback === 'function') {
        callback();
      }
      isClosing = false;
    }, 280);
  }

  function handleKey(e) {
    if (e.key === 'Escape') {
      closeModal(onCancel);
    } else if (e.key === 'Enter') {
      closeModal(onConfirm);
    }
  }

  const confirmBtn = document.getElementById('alertModalConfirmBtn');
  const cancelBtn = document.getElementById('alertModalCancelBtn');
  
  if (confirmBtn) confirmBtn.onclick = () => closeModal(onConfirm);
  if (cancelBtn) cancelBtn.onclick = () => closeModal(onCancel);
  backdrop.onclick = () => closeModal(onCancel);
  document.addEventListener('keydown', handleKey);

  // Trigger animasi muncul
  requestAnimationFrame(() => {
    backdrop.classList.add('show');
    card.classList.add('show');
    if (confirmBtn) confirmBtn.focus();
  });
}

// Global Logout Confirmation Modal
export function confirmLogout(redirectUrl = '/login') {
  showAppModal({
    title: 'Keluar dari Akun?',
    message: 'Apakah Anda yakin ingin keluar dari akun HorizonU Uniform? Anda harus login kembali untuk mengakses data seragam Anda.',
    type: 'danger',
    cancelText: 'Batal',
    confirmText: 'Ya, Logout',
    onConfirm: () => {
      const form = document.getElementById('logout-form');
      if (form) {
        form.submit();
      } else {
        window.location.href = redirectUrl;
      }
    }
  });
}

if (typeof window !== 'undefined') {
  window.showAppModal = showAppModal;
  window.confirmLogout = confirmLogout;
  window.alert = function(message) {
    showAppModal({
      type: 'warning',
      title: 'Perhatian',
      message: String(message),
    });
  };
}
