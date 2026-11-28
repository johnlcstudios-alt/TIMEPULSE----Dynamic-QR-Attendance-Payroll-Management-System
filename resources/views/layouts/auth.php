<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'TIMEPULSE') ?> · TIMEPULSE</title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=2">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='22' fill='%234f46e5'/><text x='50' y='68' font-size='52' text-anchor='middle' fill='white' font-family='sans-serif' font-weight='bold'>T</text></svg>">
</head>
<body>
<div class="auth-shell">
  <div class="auth-card<?= !empty($wide) ? ' wide' : '' ?>">
    <div class="auth-head">
      <div class="brand-mark">T</div>
      <h1>TIMEPULSE</h1>
      <p>Dynamic QR Attendance &amp; Payroll — with a pulse 💜</p>
    </div>
    <div class="auth-body">
      <?php $flashes = \App\Core\Session::flush(); ?>
      <?php if (!empty($flashes['success'])): ?><div class="alert alert-success"><?= e($flashes['success']) ?></div><?php endif; ?>
      <?php if (!empty($flashes['error'])): ?><div class="alert alert-error"><?= e($flashes['error']) ?></div><?php endif; ?>
      <?php if (!empty($flashes['info'])): ?><div class="alert alert-info"><?= e($flashes['info']) ?></div><?php endif; ?>
      <?php $errors = $flashes['errors'] ?? []; ?>
      <?= $content ?>
    </div>
    <div class="auth-foot">
      <?= e($authFoot ?? 'Your Workforce. One Connected System.') ?>
    </div>
  </div>
</div>
<script>window.TP = { baseUrl: <?= json_encode(base_url()) ?>, csrfToken: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/app.js')) ?>?v=2"></script>
</body>
</html>
