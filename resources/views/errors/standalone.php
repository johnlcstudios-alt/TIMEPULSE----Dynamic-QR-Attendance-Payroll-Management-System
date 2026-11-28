<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($code) ?> · TIMEPULSE</title>
<link rel="stylesheet" href="/assets/css/app.css?v=2">
</head>
<body>
<div class="auth-shell">
  <div class="auth-card" style="text-align:center">
    <div class="auth-body" style="padding:44px 34px">
      <div style="font-size:52px; margin-bottom:10px;"><?= $code === 404 ? '🔍' : ($code === 403 ? '⛔' : '⚠️') ?></div>
      <h1 style="font-size:30px; background:linear-gradient(120deg,#4c1d95,#ec4899); -webkit-background-clip:text; background-clip:text; color:transparent;"><?= (int)$code ?></h1>
      <h2 style="font-size:16px; margin-bottom:8px"><?= e($title) ?></h2>
      <p class="text-muted" style="font-size:13.5px"><?= e($message) ?></p>
      <a class="btn btn-primary mt-2" href="javascript:history.back()">Go back</a>
    </div>
  </div>
</div>
</body>
</html>
