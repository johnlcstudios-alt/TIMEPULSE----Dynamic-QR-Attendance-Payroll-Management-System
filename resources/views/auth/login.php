<form method="post" action="<?= e(url('/login')) ?>">
  <?= csrf_field() ?>
  <div class="form-group">
    <label for="email">Email address</label>
    <input class="form-control" type="email" id="email" name="email" value="<?= e(old('email')) ?>" required autofocus autocomplete="username">
  </div>
  <div class="form-group">
    <label for="password">Password</label>
    <input class="form-control" type="password" id="password" name="password" required autocomplete="current-password">
  </div>
  <button type="submit" class="btn btn-primary btn-block btn-lg">Sign in</button>
  <div class="auth-links">
    <a href="<?= e(url('/forgot-password')) ?>">Forgot password?</a>
    <a href="<?= e(url('/register-organization')) ?>">Register your organization</a>
  </div>
  <div class="demo-creds">
    <strong>Demo accounts</strong>
    <table>
      <tr><td>Platform admin</td><td class="mono">admin@timepulse.local</td><td class="mono">Admin@12345</td></tr>
      <tr><td>Org A owner</td><td class="mono">owner@northgate.test</td><td class="mono">Owner@12345</td></tr>
      <tr><td>Org A HR</td><td class="mono">hr@northgate.test</td><td class="mono">Hr@12345</td></tr>
      <tr><td>Org A payroll</td><td class="mono">payroll@northgate.test</td><td class="mono">Payroll@12345</td></tr>
      <tr><td>Org A supervisor</td><td class="mono">supervisor@northgate.test</td><td class="mono">Supervisor@12345</td></tr>
      <tr><td>Org A employee</td><td class="mono">juan.delacruz@northgate.test</td><td class="mono">Employee@12345</td></tr>
    </table>
  </div>
</form>
