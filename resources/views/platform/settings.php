<div class="card" style="max-width:640px">
  <div class="card-header"><h2>Platform settings</h2></div>
  <div class="card-body">
    <form method="post" action="<?= e(url('/platform/settings')) ?>">
      <?= csrf_field() ?>
      <div class="form-group">
        <label>Platform name</label>
        <input class="form-control" name="platform_name" value="<?= e($settings['platform_name'] ?? 'TIMEPULSE') ?>" maxlength="100">
      </div>
      <div class="form-group">
        <label>Support email</label>
        <input class="form-control" type="email" name="support_email" value="<?= e($settings['support_email'] ?? 'support@timepulse.local') ?>">
      </div>
      <div class="form-group">
        <label class="form-check"><input type="checkbox" name="allow_registration" value="1" <?= ($settings['allow_registration'] ?? '1') === '1' ? 'checked' : '' ?>> Allow new organization registration</label>
      </div>
      <div class="form-group">
        <label class="form-check"><input type="checkbox" name="maintenance_mode" value="1" <?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>> Maintenance banner (display only in this version)</label>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary">Save settings</button>
      </div>
    </form>
  </div>
</div>
