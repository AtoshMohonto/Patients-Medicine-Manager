(function () {
  'use strict';

  // ── Toast notifications ────────────────────────────────────────────────────
  window.mmToast = function (message, type) {
    var container = document.getElementById('mm-toast-container');
    if (!container) return;

    var toast = document.createElement('div');
    toast.className = 'mm-toast' + (type === 'error' ? ' is-error' : type === 'success' ? ' is-success' : '');
    toast.setAttribute('role', 'status');
    toast.textContent = message;
    container.appendChild(toast);

    window.setTimeout(function () {
      toast.style.transition = 'opacity 0.2s ease, transform 0.2s ease';
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(6px)';
      window.setTimeout(function () {
        if (toast.parentNode) toast.parentNode.removeChild(toast);
      }, 220);
    }, 2800);
  };

  // ── Modal / Bottom-sheet helpers ───────────────────────────────────────────
  window.mmOpenModal = function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.classList.add('is-open');
    el.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
  };

  window.mmCloseModal = function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('is-open');
    el.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal-backdrop.is-open')) {
      document.body.style.overflow = '';
    }
  };

  document.addEventListener('click', function (e) {
    var openBtn = e.target.closest('[data-open-modal]');
    if (openBtn) {
      e.preventDefault();
      window.mmOpenModal(openBtn.getAttribute('data-open-modal'));
      return;
    }

    var closeBtn = e.target.closest('[data-close-modal]');
    if (closeBtn) {
      e.preventDefault();
      var targetId = closeBtn.getAttribute('data-close-modal');
      if (targetId) {
        window.mmCloseModal(targetId);
      } else {
        var backdrop = closeBtn.closest('.modal-backdrop');
        if (backdrop && backdrop.id) window.mmCloseModal(backdrop.id);
      }
      return;
    }

    // Close when clicking the backdrop outside the panel
    if (e.target.classList && e.target.classList.contains('modal-backdrop') && e.target.id) {
      window.mmCloseModal(e.target.id);
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.modal-backdrop.is-open').forEach(function (el) {
        if (el.id) window.mmCloseModal(el.id);
      });
    }
  });

  // ── Custom delete confirmation modal (replaces native browser confirm) ─────
  var pendingConfirmForm = null;

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    var message = form.getAttribute('data-confirm');
    if (!message || form.getAttribute('data-confirmed') === '1') return;

    var confirmModal = document.getElementById('mm-confirm-modal');
    if (!confirmModal) return; // fallback if modal unavailable

    e.preventDefault();
    pendingConfirmForm = form;
    var msgEl = document.getElementById('mm-confirm-message');
    if (msgEl) msgEl.textContent = message;
    var titleEl = document.getElementById('mm-confirm-title');
    if (titleEl) titleEl.textContent = form.getAttribute('data-confirm-title') || 'Confirm deletion';
    document.getElementById('mm-confirm-accept').textContent = form.getAttribute('data-confirm-button') || 'Delete';
    window.mmOpenModal('mm-confirm-modal');
  });

  var confirmAccept = document.getElementById('mm-confirm-accept');
  if (confirmAccept) {
    confirmAccept.addEventListener('click', function () {
      if (!pendingConfirmForm) return;
      var form = pendingConfirmForm;
      pendingConfirmForm = null;
      form.setAttribute('data-confirmed', '1');
      window.mmCloseModal('mm-confirm-modal');
      form.submit();
    });
  }

  // ── PWA Install prompt handler (subtle, clean button inside menu) ──────────
  var deferredInstallPrompt = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredInstallPrompt = e;
    document.querySelectorAll('[data-pwa-install]').forEach(function (btn) {
      btn.classList.remove('hidden');
    });
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-pwa-install]');
    if (!btn || !deferredInstallPrompt) return;
    e.preventDefault();
    deferredInstallPrompt.prompt();
    deferredInstallPrompt.userChoice.finally(function () {
      deferredInstallPrompt = null;
      document.querySelectorAll('[data-pwa-install]').forEach(function (el) {
        el.classList.add('hidden');
      });
    });
  });

  window.addEventListener('appinstalled', function () {
    document.querySelectorAll('[data-pwa-install]').forEach(function (el) {
      el.classList.add('hidden');
    });
    window.mmToast('App installed on your device', 'success');
  });

  // ── Light / dark ───────────────────────────────────────────────────────────
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-theme-toggle]')) return;
    var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    document.cookie = 'mm_theme=' + next + '; path=/; max-age=31536000; samesite=lax';
  });

  // ── Desktop side menu: names and icons, or icons only ──────────────────────
  document.addEventListener('click', function (e) {
    var button = e.target.closest('[data-menu-toggle]');
    if (!button) return;
    var next = document.documentElement.getAttribute('data-menu') === 'small' ? 'wide' : 'small';
    document.documentElement.setAttribute('data-menu', next);
    button.setAttribute('aria-expanded', next === 'wide' ? 'true' : 'false');
    document.cookie = 'mm_menu=' + next + '; path=/; max-age=31536000; samesite=lax';
    window.dispatchEvent(new Event('resize')); // charts fit the new width
  });

  // ── Copy and share links ───────────────────────────────────────────────────
  document.addEventListener('click', function (e) {
    var copy = e.target.closest('[data-copy]');
    if (copy) {
      var link = copy.getAttribute('data-copy');
      var done = function () { window.mmToast('Link copied', 'success'); };
      if (navigator.clipboard) navigator.clipboard.writeText(link).then(done, function () { window.prompt('', link); });
      else window.prompt('', link);
    }
    var share = e.target.closest('[data-share-url]');
    if (share) navigator.share({ text: share.getAttribute('data-share-text'), url: share.getAttribute('data-share-url') }).catch(function () {});
  });
  if (navigator.share) {
    document.querySelectorAll('[data-share-url]').forEach(function (b) { b.classList.remove('hidden'); });
  }

  // ── Tie each label to the field next to it (screen readers, tap on label) ──
  var labelCount = 0;
  function linkLabels() {
    document.querySelectorAll('label:not([for])').forEach(function (label) {
      if (label.querySelector('input, select, textarea') || !label.parentElement) return;
      var field = label.parentElement.querySelector('input:not([type=hidden]), select, textarea');
      if (!field || (field.labels && field.labels.length)) return;
      if (!field.id) field.id = 'mm-field-' + (++labelCount);
      label.htmlFor = field.id;
    });
    // Fields that only show a hint inside
    document.querySelectorAll('input:not([type=hidden]):not([aria-label])').forEach(function (field) {
      var hint = field.title || field.placeholder;
      if (hint && !(field.labels && field.labels.length)) field.setAttribute('aria-label', hint);
    });
  }
  linkLabels();
  // Medicine rows are added while the page is open
  new MutationObserver(linkLabels).observe(document.body, { childList: true, subtree: true });

  // ── Auto-dismiss server flash toast ────────────────────────────────────────
  var flashEl = document.getElementById('mm-flash-data');
  if (flashEl) {
    var msg = flashEl.getAttribute('data-message');
    var kind = flashEl.getAttribute('data-type');
    if (msg) window.mmToast(msg, kind);
  }
})();
