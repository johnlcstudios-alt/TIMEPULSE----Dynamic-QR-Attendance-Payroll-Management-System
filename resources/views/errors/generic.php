<div style="text-align:center; padding:50px 20px;">
  <div style="font-size:44px; margin-bottom:8px;"><?= $code === 404 ? '🔍' : ($code === 403 ? '⛔' : '⚠️') ?></div>
  <h1 style="font-size:24px"><?= (int)$code ?> — <?= e($title) ?></h1>
  <p class="text-muted" style="max-width:440px; margin: 8px auto 18px"><?= e($message) ?></p>
  <a class="btn btn-primary" href="javascript:history.back()">Go back</a>
</div>
