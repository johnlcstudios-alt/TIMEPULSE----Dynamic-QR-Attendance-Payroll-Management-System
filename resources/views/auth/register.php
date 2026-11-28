<?php $wide = true; ?>
<form method="post" action="<?= e(url('/register-organization')) ?>">
  <?= csrf_field() ?>
  <h3 style="margin-bottom:14px">Organization details</h3>
  <div class="form-group">
    <label>Organization name *</label>
    <input class="form-control" name="organization_name" value="<?= e(old('organization_name')) ?>" required maxlength="190">
  </div>
  <div class="form-row">
    <div class="form-group">
      <label>Business / institution info</label>
      <input class="form-control" name="business_info" value="<?= e(old('business_info')) ?>" maxlength="255">
    </div>
    <div class="form-group">
      <label>City</label>
      <input class="form-control" name="city" value="<?= e(old('city')) ?>" maxlength="120">
    </div>
  </div>
  <div class="form-row">
    <div class="form-group">
      <label>Organization contact email *</label>
      <input class="form-control" type="email" name="contact_email" value="<?= e(old('contact_email')) ?>" required maxlength="190">
    </div>
    <div class="form-group">
      <label>Contact phone</label>
      <input class="form-control" name="contact_phone" value="<?= e(old('contact_phone')) ?>" maxlength="50">
    </div>
  </div>
  <div class="form-group">
    <label>Address</label>
    <input class="form-control" name="address" value="<?= e(old('address')) ?>" maxlength="255">
  </div>
  <div class="form-row">
    <div class="form-group">
      <label>Country</label>
      <input class="form-control" name="country" value="<?= e(old('country', 'Philippines')) ?>" maxlength="100">
    </div>
    <div class="form-group">
      <label>Timezone</label>
      <select class="form-control" name="timezone">
        <?php foreach (['Asia/Manila', 'Asia/Singapore', 'Asia/Tokyo', 'UTC', 'America/New_York', 'America/Los_Angeles', 'Europe/London'] as $tz): ?>
          <option value="<?= e($tz) ?>" <?= old('timezone', 'Asia/Manila') === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Currency</label>
      <select class="form-control" name="currency">
        <?php foreach (['PHP', 'USD', 'SGD', 'EUR', 'JPY'] as $cur): ?>
          <option value="<?= e($cur) ?>" <?= old('currency', 'PHP') === $cur ? 'selected' : '' ?>><?= e($cur) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <h3 style="margin:18px 0 14px">Organization owner account</h3>
  <div class="form-group">
    <label>Owner full name *</label>
    <input class="form-control" name="owner_name" value="<?= e(old('owner_name')) ?>" required maxlength="190">
  </div>
  <div class="form-group">
    <label>Owner email (login) *</label>
    <input class="form-control" type="email" name="email" value="<?= e(old('email')) ?>" required maxlength="190" autocomplete="username">
    <div class="hint">This becomes the organization owner login. If the email already has a TIMEPULSE account it will be linked as owner.</div>
  </div>
  <div class="form-row">
    <div class="form-group">
      <label>Password *</label>
      <input class="form-control" type="password" name="password" required minlength="8" autocomplete="new-password">
      <div class="hint">At least 8 characters with a letter and a number.</div>
    </div>
    <div class="form-group">
      <label>Confirm password *</label>
      <input class="form-control" type="password" name="password_confirmation" required autocomplete="new-password">
    </div>
  </div>
  <button type="submit" class="btn btn-primary btn-block btn-lg">Register organization</button>
  <div class="auth-links" style="justify-content:center">
    <span class="text-muted">Already have an account? <a href="<?= e(url('/login')) ?>">Sign in</a></span>
  </div>
</form>
