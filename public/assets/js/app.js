/* ============================================================
   TIMEPULSE core front-end utilities (vanilla JS)
   ============================================================ */
(function () {
  'use strict';

  var TP = window.TP || { baseUrl: '', csrfToken: '' };

  // ---------- HTTP helper ----------
  function http(url, options) {
    options = options || {};
    var headers = options.headers || {};
    headers['X-Requested-With'] = 'XMLHttpRequest';
    headers['X-CSRF-Token'] = TP.csrfToken;
    if (options.json) {
      headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(options.json);
    }
    if (options.form) {
      options.body = options.form;
    }
    return fetch(url, {
      method: options.method || (options.body ? 'POST' : 'GET'),
      headers: headers,
      body: options.body,
      credentials: 'same-origin',
    }).then(function (res) {
      return res.json().catch(function () { return { success: false, message: 'Invalid server response.' }; })
        .then(function (data) { return { ok: res.ok, status: res.status, data: data }; });
    });
  }

  // ---------- Toasts ----------
  function toast(message, type, sticky) {
    var stack = document.getElementById('toastStack');
    if (!stack) { stack = createToastStack(); }
    var el = document.createElement('div');
    el.className = 'toast ' + (type || 'success');
    el.textContent = message;
    stack.appendChild(el);
    if (!sticky) {
      setTimeout(function () {
        el.style.opacity = '0';
        el.style.transition = 'opacity .3s';
        setTimeout(function () { el.remove(); }, 320);
      }, type === 'error' ? 6000 : 3600);
    }
    return el;
  }

  function createToastStack() {
    var stack = document.createElement('div');
    stack.className = 'toast-stack';
    stack.id = 'toastStack';
    document.body.appendChild(stack);
    return stack;
  }

  // Convert inline flash alerts into toasts (non-blocking UX).
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-toast]').forEach(function (alertEl) {
      var type = alertEl.getAttribute('data-toast');
      toast(alertEl.textContent.trim(), type);
      alertEl.remove();
    });
  });

  // ---------- Sidebar (mobile) ----------
  document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.getElementById('menuToggle');
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    if (toggle && sidebar && backdrop) {
      toggle.addEventListener('click', function () {
        sidebar.classList.toggle('open');
        backdrop.classList.toggle('show');
      });
      backdrop.addEventListener('click', function () {
        sidebar.classList.remove('open');
        backdrop.classList.remove('show');
      });
    }
  });

  // ---------- Notifications dropdown ----------
  document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('notifBtn');
    var menu = document.getElementById('notifMenu');
    var items = document.getElementById('notifItems');
    if (!btn || !menu) { return; }

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var isOpen = menu.classList.contains('open');
      closeAllDropdowns();
      if (!isOpen) {
        menu.classList.add('open');
        if (items && items.getAttribute('data-loaded') !== '1') {
          items.innerHTML = '<div class="dropdown-empty"><span class="spinner"></span></div>';
          http(TP.baseUrl + '/notifications', { headers: { 'Accept': 'application/json' } })
            .then(function (res) {
              if (res.data && res.data.html) {
                items.innerHTML = res.data.html;
              } else {
                items.innerHTML = '<div class="dropdown-empty">No notifications</div>';
              }
              items.setAttribute('data-loaded', '1');
            });
        }
      }
    });
    document.addEventListener('click', closeAllDropdowns);
    menu.addEventListener('click', function (e) { e.stopPropagation(); });
  });

  function closeAllDropdowns() {
    document.querySelectorAll('.dropdown-menu.open').forEach(function (m) { m.classList.remove('open'); });
  }

  // ---------- Modals ----------
  window.tpOpenModal = function (id) {
    var modal = document.getElementById(id);
    if (modal) { modal.classList.add('open'); }
  };
  window.tpCloseModal = function (id) {
    var modal = document.getElementById(id);
    if (modal) { modal.classList.remove('open'); }
  };
  document.addEventListener('click', function (e) {
    if (e.target.classList && e.target.classList.contains('modal-overlay')) {
      e.target.classList.remove('open');
    }
    if (e.target.closest && e.target.closest('[data-close-modal]')) {
      var overlay = e.target.closest('.modal-overlay');
      if (overlay) { overlay.classList.remove('open'); }
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      document.querySelectorAll('.modal-overlay.open').forEach(function (m) { m.classList.remove('open'); });
      closeAllDropdowns();
    }
  });

  // ---------- Confirm dialogs ----------
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.hasAttribute && form.hasAttribute('data-confirm')) {
      var message = form.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(message)) {
        e.preventDefault();
        e.stopPropagation();
      }
    }
  });

  // ---------- Table quick filter ----------
  window.tpBindTableFilter = function (inputId, tableId) {
    var input = document.getElementById(inputId);
    var table = document.getElementById(tableId);
    if (!input || !table) { return; }
    input.addEventListener('input', function () {
      var term = input.value.toLowerCase();
      table.querySelectorAll('tbody tr').forEach(function (row) {
        row.style.display = row.textContent.toLowerCase().indexOf(term) !== -1 ? '' : 'none';
      });
    });
  };

  window.TPHttp = http;
  window.tpToast = toast;
})();
