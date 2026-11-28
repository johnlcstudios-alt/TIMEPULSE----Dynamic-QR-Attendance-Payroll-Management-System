<form method="post" action="<?= e(url('/forgot-password')) ?>">
  <?= csrf_field() ?>
  <div class="form-group">
    <label for="email">Email address</label>
    <input class="form-control" type="email" id="email" name="email" value="<?= e(old('email')) ?>" required autofocus>
  </div>
  <button type="submit" class="btn btn-primary btn-block">Send reset link</button>
  <div class="auth-links">
    <a href="<?= e(url('/login')) ?>">← Back to sign in</a>
  </div>
</form>
