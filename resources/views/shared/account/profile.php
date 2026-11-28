<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header"><h2>Profile</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/account')) ?>">
          <?= csrf_field() ?>
          <div class="form-row">
            <div class="form-group">
              <label>Display name</label>
              <input class="form-control" name="name" value="<?= e($profile['name'] ?? '') ?>" required maxlength="190">
            </div>
            <div class="form-group">
              <label>Phone</label>
              <input class="form-control" name="phone" value="<?= e($profile['phone'] ?? '') ?>" maxlength="50">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>Email (login)</label>
              <input class="form-control" value="<?= e($profile['email']) ?>" readonly>
            </div>
            <div class="form-group">
              <label>Member since</label>
              <input class="form-control" value="<?= e(\App\Helpers\fmt_dt($profile['created_at'])) ?>" readonly>
            </div>
          </div>
          <div class="form-actions">
            <button class="btn btn-primary">Save profile</button>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Change password</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/account/password')) ?>">
          <?= csrf_field() ?>
          <div class="form-row">
            <div class="form-group">
              <label>Current password</label>
              <input class="form-control" type="password" name="current_password" required autocomplete="current-password">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>New password</label>
              <input class="form-control" type="password" name="password" required minlength="8" autocomplete="new-password">
              <div class="hint">At least 8 characters with a letter and a number.</div>
            </div>
            <div class="form-group">
              <label>Confirm new password</label>
              <input class="form-control" type="password" name="password_confirmation" required autocomplete="new-password">
            </div>
          </div>
          <div class="form-actions">
            <button class="btn btn-primary">Update password</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Active sessions</h2></div>
      <div class="card-body flush">
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Device / IP</th><th>Last active</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($sessions as $s): ?>
              <tr>
                <td>
                  <?php if ($s['session_id_hash'] === $currentSessionHash): ?><span class="badge badge-green">This device</span><?php endif; ?>
                  <div class="text-sm mono"><?= e($s['ip_address'] ?? '—') ?></div>
                  <div class="text-muted text-sm" style="max-width:220px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap"><?= e($s['user_agent'] ?? '') ?></div>
                </td>
                <td class="nowrap text-muted text-sm"><?= e(\App\Helpers\relative_time($s['last_activity_at'])) ?></td>
                <td class="actions">
                  <form method="post" action="<?= e(url('/account/sessions/revoke')) ?>" data-confirm="Revoke this session?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>">
                    <button class="btn btn-secondary btn-sm">Revoke</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
