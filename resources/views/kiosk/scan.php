<?php $tz = $kiosk['org_timezone'] ?? 'Asia/Manila'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($kiosk['name']) ?> · TIMEPULSE Kiosk</title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=2">
</head>
<body>
<div class="kiosk-shell">
  <div class="kiosk-top">
    <div>
      <div class="kiosk-clock" id="kioskClock">--:--:--</div>
      <div class="kiosk-date" id="kioskDate">—</div>
    </div>
    <div class="kiosk-org">
      <div class="name"><?= e($kiosk['org_name']) ?></div>
      <div class="loc"><?= e($kiosk['location_name'] ?? 'Unassigned location') ?> · <?= e($kiosk['name']) ?></div>
      <div class="flex" style="justify-content:flex-end; margin-top:6px">
        <span class="kiosk-conn" id="connStatus"><span class="dot"></span> Connected</span>
        <form method="post" action="<?= e(url('/kiosk/logout')) ?>" style="margin-left:10px">
          <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
          <button class="btn btn-secondary btn-sm">Exit</button>
        </form>
      </div>
    </div>
  </div>

  <div class="kiosk-main">
    <div class="kiosk-camera-panel">
      <div id="kiosk-reader"></div>
      <div class="kiosk-cam-status">
        <span id="camStatusIcon">📷</span>
        <span id="camStatusText">Starting camera…</span>
      </div>
    </div>

    <div class="kiosk-result-panel">
      <div class="flex" style="gap:8px">
        <button type="button" class="btn btn-lg kiosk-intent active" data-intent="" style="flex:1">✨ Auto</button>
        <button type="button" class="btn btn-lg kiosk-intent" data-intent="TIME_IN" style="flex:1; background:linear-gradient(135deg,#10b981,#059669); color:#fff">🟢 Time In</button>
        <button type="button" class="btn btn-lg kiosk-intent" data-intent="BREAK_OUT" style="flex:1; background:linear-gradient(135deg,#f59e0b,#d97706); color:#fff">☕ Break</button>
        <button type="button" class="btn btn-lg kiosk-intent" data-intent="BREAK_IN" style="flex:1; background:linear-gradient(135deg,#3b82f6,#2563eb); color:#fff">🔵 Back</button>
        <button type="button" class="btn btn-lg kiosk-intent" data-intent="TIME_OUT" style="flex:1; background:linear-gradient(135deg,#a855f7,#7c3aed); color:#fff">👋 Time Out</button>
      </div>
      <div class="kiosk-scan-result" id="scanResult">
        <div>
          <div class="big-icon">🔳</div>
          <h2>Ready to scan!</h2>
          <p class="sub">Hold your personal QR code steady in front of the camera.</p>
        </div>
      </div>
      <div class="text-center" style="text-align:center; color:var(--tp-purple-300); font-size:13px">
        <strong>Auto</strong> records the next expected event in sequence. Tap a specific button first when you need a different action (e.g. Time Out instead of a break).
        Each scan consumes one QR code — generate a fresh one from your employee portal.
      </div>
    </div>
  </div>
</div>

<script>window.TP = { baseUrl: <?= json_encode(base_url()) ?>, csrfToken: <?= json_encode(csrf_token()) ?>, timezone: <?= json_encode($tz) ?>, kioskName: <?= json_encode($kiosk['name']) ?> };</script>
<script src="<?= e(asset('js/vendor/html5-qrcode.min.js')) ?>"></script>
<script src="<?= e(asset('js/kiosk.js')) ?>?v=2"></script>
</body>
</html>
