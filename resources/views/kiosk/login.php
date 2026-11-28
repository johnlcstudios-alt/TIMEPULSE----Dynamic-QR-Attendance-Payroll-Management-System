<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kiosk Sign-in · TIMEPULSE</title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=2">
</head>
<body>
<div class="auth-shell">
  <div class="auth-card">
    <div class="auth-head">
      <div class="brand-mark">🔳</div>
      <h1>Attendance Kiosk</h1>
      <p>Sign in with the device credentials registered by your organization.</p>
    </div>

    <div class="auth-body">
      <?php $flashes = \App\Core\Session::flush(); ?>
      <?php if (!empty($flashes['error'])): ?><div class="alert alert-error"><?= e($flashes['error']) ?></div><?php endif; ?>
      <?php if (!empty($flashes['success'])): ?><div class="alert alert-success"><?= e($flashes['success']) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('/kiosk/login')) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
          <label>Device ID</label>
          <input class="form-control" name="device_identifier" required autofocus autocomplete="off" placeholder="e.g. northgate-main-lobby">
        </div>
        <div class="form-group">
          <label>Device secret</label>
          <input class="form-control" type="password" name="secret" required autocomplete="off">
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg">Start kiosk</button>
      </form>
    </div>
    <div class="auth-foot">TIMEPULSE Attendance Kiosk · restricted device mode</div>
  </div>
</div>
</body>
</html>
