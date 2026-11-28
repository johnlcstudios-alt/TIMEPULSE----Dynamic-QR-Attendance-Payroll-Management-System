<?php if (!empty($newSecret)): ?>
  <div class="alert alert-success">
    <strong>✅ Kiosk registered: <?= e((string)$newKioskName) ?></strong>
    <div class="mt-1">Device secret: <code class="mono"><?= e((string)$newSecret) ?></code></div>
    <div class="mt-1 text-sm">⚠️ This secret is shown <strong>only once</strong>. Copy it now and store it securely — it cannot be retrieved again, only regenerated.</div>
  </div>
<?php endif; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>Registered kiosks <span class="badge badge-indigo"><?= number_format(count($kiosks)) ?></span></h2>
      </div>
      <div class="card-body flush">
        <?php if (empty($kiosks)): ?>
          <div class="empty-state">
            <div class="icon">🔳</div>
            <h3>No kiosks registered yet</h3>
            <p>Register a kiosk device to let employees clock in and out by scanning their QR credentials on site.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Name</th><th>Device ID</th><th>Location</th><th>Status</th><th>Last seen</th><th class="num">30-day scans</th><th style="width:240px"></th></tr></thead>
              <tbody>
              <?php foreach ($kiosks as $k): ?>
                <tr>
                  <td><strong><?= e($k['name']) ?></strong></td>
                  <td class="mono text-sm"><?= e($k['device_identifier']) ?></td>
                  <td class="text-sm"><?= e($k['location_name'] ?? '—') ?></td>
                  <td><?= \App\Helpers\workflow_status_badge((string)$k['status']) ?></td>
                  <td class="text-muted text-sm nowrap">
                    <?= e(\App\Helpers\relative_time($k['last_seen_at'] ?? null)) ?>
                    <?php if (!empty($k['last_ip'])): ?><div class="mono"><?= e((string)$k['last_ip']) ?></div><?php endif; ?>
                  </td>
                  <td class="num"><?= number_format((int)($k['scans_30d'] ?? 0)) ?></td>
                  <td>
                    <div class="actions">
                      <?php if (($k['status'] ?? '') === 'active'): ?>
                        <form method="post" action="<?= e(url('/organization/kiosks/' . $k['id'] . '/revoke')) ?>" data-confirm="Revoke this kiosk? It will immediately lose access and can no longer authenticate.">
                          <?= csrf_field() ?>
                          <button class="btn btn-warning btn-sm">Revoke</button>
                        </form>
                      <?php else: ?>
                        <form method="post" action="<?= e(url('/organization/kiosks/' . $k['id'] . '/reactivate')) ?>">
                          <?= csrf_field() ?>
                          <button class="btn btn-success btn-sm">Reactivate</button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="<?= e(url('/organization/kiosks/' . $k['id'] . '/regenerate-secret')) ?>" data-confirm="Regenerate the device secret? The current secret stops working immediately and you must reconfigure the kiosk.">
                        <?= csrf_field() ?>
                        <button class="btn btn-secondary btn-sm">Regenerate secret</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Register kiosk</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/organization/kiosks')) ?>">
          <?= csrf_field() ?>
          <div class="form-group">
            <label>Kiosk name</label>
            <input class="form-control" name="name" required maxlength="150" placeholder="e.g. Lobby entrance">
          </div>
          <div class="form-group">
            <label>Device ID</label>
            <input class="form-control" name="device_identifier" required maxlength="100" pattern="[a-z0-9][a-z0-9\-_]{2,99}" placeholder="lobby-entrance-01">
            <div class="hint">Lowercase letters, numbers, dashes or underscores (3–100 characters), e.g. lobby-entrance-01. Must be unique in your organization.</div>
          </div>
          <div class="form-group">
            <label>Location</label>
            <select class="form-control" name="location_id">
              <option value="">No fixed location</option>
              <?php foreach ($locations as $loc): ?>
                <option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Restrict to location (optional)</label>
            <select class="form-control" name="allowed_location_id">
              <option value="">All locations</option>
              <?php foreach ($locations as $loc): ?>
                <option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="hint">When set, this kiosk can only record scans at the chosen location.</div>
          </div>
          <button class="btn btn-primary btn-block">Register kiosk</button>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="alert alert-info mt-2">
  Kiosk devices sign in at <code class="mono"><?= e(url('/kiosk/login')) ?></code> using their device ID and secret. Once signed in, the kiosk displays the QR scan screen and records attendance events for its organization.
</div>
