/* ============================================================
   Employee dynamic QR page
   - requests a fresh server-issued credential
   - renders the SVG returned by the backend (server-side QR)
   - auto-refreshes before expiration; server enforces real expiry
   ============================================================ */
(function () {
  'use strict';

  var TP = window.TP;
  var expiresAt = null;   // ms epoch
  var refreshAfter = 15;  // seconds
  var countdownTimer = null;
  var issuing = false;

  function el(id) { return document.getElementById(id); }

  function setStage(stage) {
    var frame = el('qrFrame');
    var placeholder = el('qrPlaceholder');
    var actions = el('qrActions');
    if (!frame) { return; }
    frame.classList.toggle('expired', stage === 'expired');
    if (placeholder) { placeholder.style.display = stage === 'live' ? 'none' : 'block'; }
    var svgHost = el('qrSvgHost');
    if (svgHost) { svgHost.style.display = stage === 'live' ? 'block' : 'none'; }
    if (actions) { actions.style.display = stage === 'expired' || stage === 'idle' ? 'block' : 'none'; }
  }

  function issue() {
    if (issuing) { return; }
    issuing = true;
    var status = el('qrStatusText');
    if (status) { status.textContent = 'Generating secure credential…'; }

    var body = new URLSearchParams();
    fetch(TP.baseUrl + '/api/employee/qr-token', {
      method: 'POST',
      headers: { 'X-CSRF-Token': TP.csrfToken },
      body: body.toString(),
      credentials: 'same-origin',
    })
      .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
      .then(function (res) {
        issuing = false;
        if (!res.ok || !res.data || !res.data.success) {
          var message = (res.data && res.data.message) || 'Could not generate QR code.';
          if (status) { status.textContent = message; }
          setStage('expired');
          // retry after a short wait
          setTimeout(issue, 4000);
          return;
        }
        var d = res.data.data;
        render(d);
      })
      .catch(function () {
        issuing = false;
        if (status) { status.textContent = 'Network problem — retrying…'; }
        setTimeout(issue, 4000);
      });
  }

  function render(d) {
    var host = el('qrSvgHost');
    if (host) { host.innerHTML = d.svg; }
    var nowUtcMs = Date.now();
    var serverNow = d.server_time_utc ? new Date(d.server_time_utc + 'Z').getTime() : nowUtcMs;
    var serverExpires = new Date(d.expires_at_utc + 'Z').getTime();
    // Align local countdown with server clock.
    expiresAt = Date.now() + (serverExpires - serverNow);
    refreshAfter = d.refresh_after || 15;
    setStage('live');
    if (el('qrStatusText')) { el('qrStatusText').textContent = 'Scan at the kiosk — this code refreshes automatically.'; }
    startCountdown();
  }

  function startCountdown() {
    if (countdownTimer) { clearInterval(countdownTimer); }
    countdownTimer = setInterval(function () {
      if (expiresAt === null) { return; }
      var remainingMs = expiresAt - Date.now();
      var remaining = Math.max(0, Math.floor(remainingMs / 1000));
      var counter = el('qrCountdown');
      var bar = el('qrProgressBar');
      if (counter) {
        counter.textContent = remaining + 's';
        counter.className = 'qr-countdown' + (remaining <= 5 ? (remaining === 0 ? ' expired' : ' warning') : '');
      }
      if (bar && window.__qrTtl) {
        bar.style.width = Math.max(0, Math.min(100, (remaining / window.__qrTtl) * 100)) + '%';
      }
      if (remaining <= 0) {
        clearInterval(countdownTimer);
        countdownTimer = null;
        setStage('expired');
        if (el('qrStatusText')) { el('qrStatusText').textContent = 'Credential expired — generating a new one…'; }
        setTimeout(issue, 600);
        return;
      }
      // Refresh slightly before expiry for a seamless experience.
      if (remaining <= Math.max(2, refreshAfter - 2) && !issuing) {
        issue();
      }
    }, 250);
  }

  document.addEventListener('DOMContentLoaded', function () {
    window.__qrTtl = parseInt(el('qrMeta') ? (el('qrMeta').getAttribute('data-ttl') || '30') : '30', 10);
    issue();
    window.addEventListener('tp-qr-reissue', function () { issue(); });
  });
})();
