<div style="font-family:Arial,Helvetica,sans-serif; max-width:520px; margin:0 auto; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden">
  <div style="background:#0f172a; color:#fff; padding:22px 28px">
    <div style="font-size:18px; font-weight:bold">TIMEPULSE</div>
    <div style="font-size:12px; color:#94a3b8">Your employee account is ready</div>
  </div>
  <div style="padding:26px 28px; font-size:14px; color:#0f172a; line-height:1.6">
    <p>Hello <?= e($name) ?>,</p>
    <p>An employee portal account has been created for you at <strong><?= e($orgName) ?></strong>.</p>
    <p><strong>Sign in at:</strong> <a href="<?= e($loginUrl) ?>"><?= e($loginUrl) ?></a><br>
    <strong>Email:</strong> <span class="mono"><?= e($email) ?></span><br>
    <strong>Temporary password:</strong> <span class="mono"><?= e($password) ?></span></p>
    <p style="font-size:12px;color:#64748b">You will be asked to change this password after signing in. Please do not share these credentials.</p>
  </div>
</div>
