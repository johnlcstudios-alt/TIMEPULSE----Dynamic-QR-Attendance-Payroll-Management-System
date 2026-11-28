<div class="card">
  <div class="card-header">
    <h2>User management</h2>
    <div class="spacer"></div>
    <button class="btn btn-primary btn-sm" onclick="tpOpenModal('inviteUserModal')">+ Invite user</button>
  </div>
  <div class="card-body flush">
    <div class="table-wrap">
      <table class="tp-table">
        <thead><tr><th>User</th><th>Linked employee</th><th>Roles</th><th>Membership</th><th>Last login</th><th style="width:230px"></th></tr></thead>
        <tbody>
        <?php foreach ($members as $m): ?>
          <?php $roles = $m['role_slugs'] ? explode(',', (string)$m['role_slugs']) : []; ?>
          <tr>
            <td><strong><?= e($m['user_name'] ?? '(unnamed)') ?></strong><div class="text-muted text-sm"><?= e($m['email']) ?></div></td>
            <td class="text-sm"><?= $m['employee_number'] ? e($m['first_name'] . ' ' . $m['last_name'] . ' (' . $m['employee_number'] . ')') : '<span class="text-muted">—</span>' ?></td>
            <td>
              <?php if ($roles === []): ?><span class="badge badge-amber">No roles</span><?php endif; ?>
              <?php foreach ($roles as $r): ?><span class="badge badge-indigo" style="margin-right:4px"><?= e(str_replace('_', ' ', $r)) ?></span><?php endforeach; ?>
            </td>
            <td><?= \App\Helpers\workflow_status_badge($m['status']) ?></td>
            <td class="text-muted text-sm"><?= $m['last_login_at'] ? e(\App\Helpers\relative_time($m['last_login_at'])) : 'never' ?></td>
            <td>
              <div class="actions">
                <details class="roles-edit">
                  <summary class="btn btn-secondary btn-sm" style="list-style:none; cursor:pointer">Roles</summary>
                  <form method="post" action="<?= e(url('/organization/users/' . $m['id'] . '/roles')) ?>" class="mt-1" style="min-width:230px; background:var(--tp-slate-50); padding:10px; border-radius:8px; border:1px solid var(--tp-border)">
                    <?= csrf_field() ?>
                    <?php foreach ($assignableRoles as $role): ?>
                      <label class="form-check" style="margin-bottom:4px">
                        <input type="checkbox" name="roles" value="<?= e($role) ?>" form="nope" data-role-check="<?= (int)$m['id'] ?>" <?= in_array($role, $roles, true) ? 'checked' : '' ?>> <?= e(str_replace('_', ' ', $role)) ?>
                      </label>
                    <?php endforeach; ?>
                    <input type="hidden" name="roles_csv" id="roles_csv_<?= (int)$m['id'] ?>" value="<?= e(implode(',', $roles)) ?>">
                    <button class="btn btn-primary btn-sm btn-block" onclick="return submitRoles(<?= (int)$m['id'] ?>)">Save roles</button>
                  </form>
                </details>
                <?php if ($m['status'] === 'active'): ?>
                  <form method="post" action="<?= e(url('/organization/users/' . $m['id'] . '/suspend')) ?>" data-confirm="Suspend this member? Their sessions will be terminated.">
                    <?= csrf_field() ?><button class="btn btn-warning btn-sm">Suspend</button>
                  </form>
                <?php else: ?>
                  <form method="post" action="<?= e(url('/organization/users/' . $m['id'] . '/activate')) ?>">
                    <?= csrf_field() ?><button class="btn btn-success btn-sm">Activate</button>
                  </form>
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

<div class="modal-overlay" id="inviteUserModal">
  <div class="modal">
    <div class="modal-header"><h3>Invite organization user</h3><button class="close" data-close-modal>&times;</button></div>
    <form method="post" action="<?= e(url('/organization/users/invite')) ?>">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-group"><label>Full name *</label><input class="form-control" name="name" required maxlength="190"></div>
        <div class="form-group"><label>Email (login) *</label><input class="form-control" type="email" name="email" required maxlength="190"></div>
        <div class="form-group"><label>Temporary password *</label><input class="form-control" name="password" required minlength="8"><div class="hint">User must change it at first sign-in.</div></div>
        <div class="form-group"><label>Roles *</label>
          <?php foreach ($assignableRoles as $i => $role): ?>
            <label class="form-check" style="margin-bottom:4px">
              <input type="checkbox" name="roles_pick_<?= $i ?>" value="<?= e($role) ?>" class="invite-role" <?= $role === 'employee' ? '' : '' ?>> <?= e(str_replace('_', ' ', $role)) ?>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="alert alert-info" style="margin-bottom:0">Payroll officers cannot approve their own payroll submissions — the organization owner is the final approver.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button class="btn btn-primary">Invite user</button>
      </div>
    </form>
  </div>
</div>

<script>
// Compose the roles CSV from checkboxes before submit.
function submitRoles(id) {
  var boxes = document.querySelectorAll('[data-role-check="' + id + '"]');
  var picked = [];
  boxes.forEach(function (b) { if (b.checked) { picked.push(b.value); } });
  if (picked.length === 0) { alert('Select at least one role.'); return false; }
  document.getElementById('roles_csv_' + id).name = 'roles';
  document.getElementById('roles_csv_' + id).value = picked.join(',');
  boxes.forEach(function (b) { b.disabled = true; });
  return true;
}
document.addEventListener('submit', function (e) {
  var form = e.target;
  if (form && form.action && form.action.indexOf('/users/invite') !== -1) {
    var picked = [];
    form.querySelectorAll('.invite-role').forEach(function (b) { if (b.checked) { picked.push(b.value); } });
    if (picked.length === 0) { e.preventDefault(); alert('Select at least one role.'); return; }
    var input = document.createElement('input');
    input.type = 'hidden'; input.name = 'roles'; input.value = picked.join(',');
    form.appendChild(input);
  }
});
</script>
