/* ============================================================
   TIMEPULSE Kiosk scanner
   - html5-qrcode camera decoding
   - posts the decoded credential to the backend for validation
   - never claims success before the server confirms
   ============================================================ */
(function () {
  'use strict';

  var TP = window.TP;
  var readerElementId = 'kiosk-reader';
  var scanner = null;
  var processing = false;
  var lastResultAt = 0;
  var lastResultText = '';
  var heartbeatTimer = null;
  var clockTimer = null;

  // ---------- Clock (server-synchronized offset) ----------
  var serverOffsetMs = 0;
  var tz = TP.timezone || 'Asia/Manila';

  function fmtTime(d) {
    try {
      return d.toLocaleTimeString('en-US', { hour12: false, timeZone: tz });
    } catch (e) {
      return d.toTimeString().slice(0, 8);
    }
  }
  function fmtDate(d) {
    try {
      return d.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric', timeZone: tz });
    } catch (e) {
      return d.toDateString();
    }
  }
  function tickClock() {
    var now = new Date(Date.now() + serverOffsetMs);
    var clock = document.getElementById('kioskClock');
    var date = document.getElementById('kioskDate');
    if (clock) { clock.textContent = fmtTime(now); }
    if (date) { date.textContent = fmtDate(now); }
  }

  // ---------- Connection status ----------
  function setConnection(ok, label) {
    var el = document.getElementById('connStatus');
    if (!el) { return; }
    el.classList.toggle('off', !ok);
    el.innerHTML = '<span class="dot"></span> ' + (label || (ok ? 'Connected' : 'Offline'));
  }

  function heartbeat() {
    fetch(TP.baseUrl + '/kiosk/api/heartbeat', {
      method: 'POST',
      headers: { 'X-CSRF-Token': TP.csrfToken },
      credentials: 'same-origin',
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        setConnection(true);
        if (data.server_time) {
          serverOffsetMs = new Date(data.server_time + 'Z').getTime() - Date.now();
        }
      })
      .catch(function () { setConnection(false, 'Reconnecting…'); });
  }

  // ---------- Result display ----------
  function showResult(accepted, title, subtitle) {
    var box = document.getElementById('scanResult');
    if (!box) { return; }
    box.className = 'kiosk-scan-result ' + (accepted ? 'accepted' : 'rejected');
    var icon = accepted ? (title.indexOf('Time Out') === 0 ? '👋' : (title.indexOf('Break') !== -1 ? '☕' : '✅')) : '⛔';
    box.innerHTML = '<div><div class="big-icon">' + icon + '</div><h2>' + escapeHtml(title) + '</h2><p class="sub">' + escapeHtml(subtitle || '') + '</p></div>';
  }

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  // ---------- Scan submission ----------
  var selectedIntent = '';

  function bindIntentButtons() {
    document.querySelectorAll('.kiosk-intent').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('.kiosk-intent').forEach(function (b) { b.classList.remove('active'); });
        btn.classList.add('active');
        selectedIntent = btn.getAttribute('data-intent') || '';
        var box = document.getElementById('scanResult');
        if (box) {
          box.className = 'kiosk-scan-result';
          box.innerHTML = '<div><div class="big-icon">🔳</div><h2>' +
            (selectedIntent === '' ? 'Ready to scan (auto)' : 'Ready to scan: ' + selectedIntent.replace(/_/g, ' ')) +
            '</h2><p class="sub">Show your QR code to the camera.</p></div>';
        }
      });
    });
  }

  function submitScan(decodedText) {
    if (processing) { return; }
    // Debounce identical consecutive reads (same QR frame read repeatedly).
    var now = Date.now();
    if (decodedText === lastResultText && now - lastResultAt < 4000) { return; }
    processing = true;
    lastResultText = decodedText;
    lastResultAt = now;

    showResult(false, 'Validating…', 'Checking your QR code with the server.');

    var body = new URLSearchParams();
    body.append('credential', decodedText);
    if (selectedIntent !== '') {
      body.append('event_type', selectedIntent);
    }

    fetch(TP.baseUrl + '/kiosk/api/scan', {
      method: 'POST',
      headers: {
        'X-CSRF-Token': TP.csrfToken,
        'Content-Type': 'application/x-www-form-urlencoded',
      },
      body: body.toString(),
      credentials: 'same-origin',
    })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.accepted) {
          var label = data.employee_label ? ' — ' + data.employee_label : '';
          showResult(true, data.event_type.replace(/_/g, ' ') + label, data.message + ' (' + (data.time_local || '').slice(11) + ')');
        } else if (data && data.message === 'Kiosk authentication required.') {
          window.location.href = TP.baseUrl + '/kiosk/login';
        } else {
          showResult(false, 'Scan rejected', (data && data.message) || 'The QR code could not be validated.');
        }
      })
      .catch(function () {
        setConnection(false, 'Offline');
        showResult(false, 'Network unavailable', 'The kiosk could not reach the server. Try again in a moment.');
      })
      .finally(function () {
        setTimeout(function () { processing = false; }, 1200);
        // Auto-clear the result after 6 seconds back to "ready" without wiping errors instantly.
        setTimeout(function () {
          var box = document.getElementById('scanResult');
          if (box && !box.className.includes('kiosk-scan-result ') === false) { /* keep */ }
        }, 6000);
      });
  }

  // ---------- Camera ----------
  function startCamera() {
    if (typeof Html5Qrcode === 'undefined') {
      setCameraStatus('⚠️', 'Scanner library failed to load.');
      return;
    }
    scanner = new Html5Qrcode(readerElementId, { verbose: false });
    var config = { fps: 10, qrbox: { width: 240, height: 240 }, aspectRatio: 1.4 };

    scanner
      .start({ facingMode: 'environment' }, config, onScanSuccess, function () { /* per-frame decode miss */ })
      .then(function () {
        setCameraStatus('📷', 'Camera active — show your QR code');
      })
      .catch(function (err) {
        var message = (err && err.toString) ? err.toString() : String(err);
        if (message.indexOf('NotAllowedError') !== -1 || message.indexOf('Permission') !== -1) {
          setCameraStatus('🚫', 'Camera permission denied. Allow camera access and reload this page.');
        } else if (message.indexOf('NotFoundError') !== -1 || message.indexOf('DevicesNotFound') !== -1) {
          setCameraStatus('📷', 'No camera found on this device.');
        } else {
          setCameraStatus('⚠️', 'Camera failed to start: ' + message.slice(0, 120));
        }
      });
  }

  function setCameraStatus(icon, text) {
    var iconEl = document.getElementById('camStatusIcon');
    var textEl = document.getElementById('camStatusText');
    if (iconEl) { iconEl.textContent = icon; }
    if (textEl) { textEl.textContent = text; }
  }

  function onScanSuccess(decodedText) {
    if (processing) { return; }
    submitScan(decodedText);
  }

  // ---------- Boot ----------
  document.addEventListener('DOMContentLoaded', function () {
    tickClock();
    clockTimer = setInterval(tickClock, 1000);
    heartbeat();
    heartbeatTimer = setInterval(heartbeat, 30000);
    bindIntentButtons();
    startCamera();
  });

  window.addEventListener('beforeunload', function () {
    if (heartbeatTimer) { clearInterval(heartbeatTimer); }
    if (clockTimer) { clearInterval(clockTimer); }
  });
})();
