<div class="two-col" style="grid-template-columns: 1fr 380px">
  <div>
    <div class="card">
      <div class="card-header"><h2>Organization profile</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/organization/settings')) ?>">
          <?= csrf_field() ?>
          <div class="form-row">
            <div class="form-group"><label>Organization name</label><input class="form-control" value="<?= e($org['name']) ?>" readonly></div>
            <div class="form-group"><label>Slug</label><input class="form-control mono" value="<?= e($org['slug']) ?>" readonly></div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Contact email *</label><input class="form-control" type="email" name="contact_email" value="<?= e($org['contact_email'] ?? '') ?>" required></div>
            <div class="form-group"><label>Contact phone</label><input class="form-control" name="contact_phone" value="<?= e($org['contact_phone'] ?? '') ?>"></div>
          </div>
          <div class="form-group"><label>Address</label><input class="form-control" name="address" value="<?= e($org['address'] ?? '') ?>"></div>
          <div class="form-row">
            <div class="form-group"><label>City</label><input class="form-control" name="city" value="<?= e($org['city'] ?? '') ?>"></div>
            <div class="form-group"><label>Country</label><input class="form-control" name="country" value="<?= e($org['country'] ?? 'Philippines') ?>"></div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Timezone *</label>
              <select class="form-control" name="timezone">
                <?php foreach (['Asia/Manila', 'Asia/Singapore', 'Asia/Tokyo', 'UTC', 'America/New_York', 'America/Los_Angeles', 'Europe/London'] as $tz): ?>
                  <option value="<?= e($tz) ?>" <?= ($org['timezone'] ?? '') === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="hint">Used to interpret attendance dates and cutoffs for this organization.</div>
            </div>
            <div class="form-group"><label>Currency *</label>
              <select class="form-control" name="currency">
                <?php foreach (['PHP', 'USD', 'SGD', 'EUR', 'JPY'] as $cur): ?>
                  <option value="<?= e($cur) ?>" <?= ($org['currency'] ?? '') === $cur ? 'selected' : '' ?>><?= e($cur) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <h3 class="mt-2" style="font-size:14px">Attendance & QR policy</h3>
          <div class="form-row">
            <div class="form-group"><label>QR refresh interval (seconds) *</label>
              <input class="form-control" type="number" name="qr_refresh_seconds" min="10" max="60" value="<?= (int)($settings['qr_refresh_seconds'] ?? 15) ?>">
            </div>
            <div class="form-group"><label>QR validity / TTL (seconds) *</label>
              <input class="form-control" type="number" name="qr_ttl_seconds" min="15" max="120" value="<?= (int)($settings['qr_ttl_seconds'] ?? 30) ?>">
              <div class="hint">Server-enforced expiry (15–120s).</div>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Late grace (minutes)</label><input class="form-control" type="number" name="late_grace_minutes" min="0" max="60" value="<?= (int)($settings['late_grace_minutes'] ?? 5) ?>"></div>
            <div class="form-group"><label>Undertime grace (minutes)</label><input class="form-control" type="number" name="undertime_grace_minutes" min="0" max="60" value="<?= (int)($settings['undertime_grace_minutes'] ?? 5) ?>"></div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Night differential start</label><input class="form-control" type="time" name="night_diff_start_time" value="<?= e(substr((string)($settings['night_diff_start_time'] ?? '22:00:00'), 0, 5)) ?>"></div>
            <div class="form-group"><label>Night differential end</label><input class="form-control" type="time" name="night_diff_end_time" value="<?= e(substr((string)($settings['night_diff_end_time'] ?? '06:00:00'), 0, 5)) ?>"></div>
          </div>
          <div class="form-group">
            <label class="form-check"><input type="checkbox" name="ot_requires_approval" value="1" <?= (int)($settings['ot_requires_approval'] ?? 1) === 1 ? 'checked' : '' ?>> Overtime requires approval before payroll (always enforced by the timesheet engine)</label>
          </div>
          <div class="form-actions">
            <button class="btn btn-primary">Save settings</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Locations</h2></div>
      <div class="card-body flush">
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Location</th><th>Code</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($locations as $loc): ?>
              <tr>
                <td><strong><?= e($loc['name']) ?></strong></td>
                <td class="mono text-sm"><?= e($loc['branch_code'] ?? '—') ?></td>
                <td><?= \App\Helpers\workflow_status_badge($loc['is_active'] ? 'active' : 'archived') ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($locations)): ?><tr><td colspan="3" class="text-muted" style="text-align:center">No locations registered.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><h3>About multi-tenancy</h3></div>
      <div class="card-body text-sm text-muted">
        <p>All records in this workspace are isolated to your organization. Every query is scoped server-side by your verified membership — IDs in URLs cannot expose another organization's data.</p>
        <p>Timezone and currency changes affect future calculations only; historical attendance and payroll keep their original context.</p>
      </div>
    </div>
  </div>
</div>
