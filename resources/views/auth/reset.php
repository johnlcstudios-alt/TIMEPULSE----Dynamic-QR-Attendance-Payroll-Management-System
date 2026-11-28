<form method="post" action="<?= e(url('/reset-password')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <div class="form-group">
    <label for="email">Email address</label>
    <input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" required>
  </div>
  <div class="form-group">
    <label for="password">New password</label>
    <input class="form-control" type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
    <div class="hint">At least 8 characters with a letter and a number.</div>
  </div>
  <div class="form-group">
    <label for="password_confirmation">Confirm new password</label>
    <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
  </div>
  <button type="submit" class="btn btn-primary btn-block">Reset password</button>
  <div class="auth-links">
    <a href="<?= e(url('/login')) ?>">← Back to sign in</a>
  </div>
</form>
