<div class="card">
  <div class="card-header">
    <h2>Platform users</h2>
    <div class="spacer"></div>
    <form method="get" class="flex">
      <input class="form-control" type="search" name="q" placeholder="Search email or name" value="<?= e($search) ?>" style="width:220px">
      <button class="btn btn-secondary btn-sm">Search</button>
    </form>
    <button class="btn btn-primary btn-sm" onclick="tpOpenModal('newUserModal')">+ New platform user</button>
  </div>
  <div class="card-body flush">
    <div class="table-wrap">
      <table class="tp-table">
        <thead><tr><th>User</th><th>Type</th><th>Status</th><th>Organizations</th><th>Last login</th><th class="num">Sessions</th><th style="width:220px"></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong><?= e($u['name'] ?? '(unnamed)') ?></strong><div class="text-muted text-sm"><?= e($u['email']) ?></div></td>
            <td><?= (int)$u['is_platform_admin'] === 1 ? '<span class="badge badge-violet">Platform admin</span>' : '<span class="badge badge-slate">Org user</span>' ?></td>
            <td><?= \App\Helpers\workflow_status_badge($u['status']) ?>
              <?php if ($u['locked_until'] !== null && strtotime($u['locked_until']) > time()): ?><span class="badge badge-red">Locked</span><?php endif; ?>
            </td>
            <td class="text-sm text-muted" style="max-width:220px"><?= e($u['orgs'] ?? '—') ?></td>
            <td class="text-muted text-sm"><?= e($u['last_login_at'] ? \App\Helpers\relative_time($u['last_login_at']) : 'never') ?></td>
            <td class="num"><?= (int)$u['active_sessions'] ?></td>
            <td>
              <div class="actions">
                <?php if ((int)$u['is_platform_admin'] === 1): ?>
                  <?php if ($u['status'] === 'active'): ?>
                    <form method="post" action="<?= e(url('/platform/users/' . $u['id'] . '/disable')) ?>" data-confirm="Disable this platform user?"><?= csrf_field() ?><button class="btn btn-warning btn-sm">Disable</button></form>
                  <?php else: ?>
                    <form method="post" action="<?= e(url('/platform/users/' . $u['id'] . '/enable')) ?>"><?= csrf_field() ?><button class="btn btn-success btn-sm">Enable</button></form>
                  <?php endif; ?>
                <?php endif; ?>
                <?php if ($u['locked_until'] !== null): ?>
                  <form method="post" action="<?= e(url('/platform/users/' . $u['id'] . '/unlock')) ?>"><?= csrf_field() ?><button class="btn btn-secondary btn-sm">Unlock</button></form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-overlay" id="newUserModal">
  <div class="modal">
    <div class="modal-header"><h3>New platform user</h3><button class="close" data-close-modal>&times;</button></div>
    <form method="post" action="<?= e(url('/platform/users')) ?>">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-group"><label>Full name</label><input class="form-control" name="name" required maxlength="190"></div>
        <div class="form-group"><label>Email</label><input class="form-control" type="email" name="email" required maxlength="190"></div>
        <div class="form-group"><label>Temporary password</label><input class="form-control" name="password" required minlength="8"><div class="hint">At least 8 characters. The user must change it at first sign-in.</div></div>
        <label class="form-check"><input type="checkbox" name="is_platform_admin" value="1" checked> Grant platform administrator access</label>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button class="btn btn-primary">Create user</button>
      </div>
    </form>
  </div>
</div>
