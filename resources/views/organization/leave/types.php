<?php /** Leave types & balance adjustment — Vars: $types, $canManage */ ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>Leave types <span class="badge badge-indigo"><?= count($types) ?></span></h2>
      </div>
      <div class="card-body flush">
        <?php if (empty($types)): ?>
          <div class="empty-state">
            <div class="icon">🌴</div>
            <h3>No leave types configured</h3>
            <p>Create at least one leave type (e.g. Vacation Leave, Sick Leave) so employees can file requests.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Type</th><th>Code</th><th>Paid</th><th class="num">Entitlement</th><th>Accrual</th><th>Status</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($types as $t): ?>
                <tr>
                  <td><strong><?= e($t['name']) ?></strong><?php if ((int)$t['requires_attachment'] === 1): ?><div class="text-muted text-sm">📎 Attachment required</div><?php endif; ?></td>
                  <td class="mono text-sm"><?= e($t['code']) ?></td>
                  <td><?php if ((int)$t['is_paid'] === 1): ?><span class="badge badge-green">Paid</span><?php else: ?><span class="badge badge-slate">Unpaid</span><?php endif; ?></td>
                  <td class="num"><?= e(rtrim(rtrim((string)$t['annual_entitlement_days'], '0'), '.')) ?> d</td>
                  <td class="text-sm text-muted"><?= e(str_replace('_', ' ', (string)$t['accrual_method'])) ?></td>
                  <td><?= \App\Helpers\workflow_status_badge((string)$t['status']) ?></td>
                  <td class="actions">
                    <?php if ($canManage): ?>
                      <button class="btn btn-secondary btn-sm" onclick="openLeaveTypeEdit(<?= (int)$t['id'] ?>, <?= e(json_encode($t['name'])) ?>, <?= e(json_encode($t['code'])) ?>, <?= (int)$t['is_paid'] ?>, <?= e(json_encode((string)$t['annual_entitlement_days'])) ?>, <?= e(json_encode($t['status'])) ?>)">Edit</button>
                    <?php endif; ?>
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

  <?php if ($canManage): ?>
  <div>
    <div class="card">
      <div class="card-header"><h2>New leave type</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/organization/leave/types')) ?>">
          <?= csrf_field() ?>
          <div class="form-group">
            <label>Name *</label>
            <input class="form-control" name="name" required maxlength="150" placeholder="e.g. Vacation Leave">
          </div>
          <div class="form-group">
            <label>Code *</label>
            <input class="form-control" name="code" required maxlength="50" pattern="[A-Z0-9_]+" placeholder="VL" style="text-transform:uppercase">
            <div class="hint">Uppercase letters, numbers and underscores only (e.g. VL, SL, BL). Must be unique.</div>
          </div>
          <div class="form-group">
            <label class="flex" style="align-items:center;gap:8px"><input type="checkbox" name="is_paid" value="1" checked> Paid leave</label>
          </div>
          <div class="form-group">
            <label>Annual entitlement days *</label>
            <input class="form-control" type="number" name="annual_entitlement_days" required min="0" step="0.5" value="0">
          </div>
          <div class="form-group">
            <label class="flex" style="align-items:center;gap:8px"><input type="checkbox" name="requires_attachment" value="1"> Requires supporting attachment</label>
          </div>
          <button class="btn btn-primary btn-block">Create leave type</button>
        </form>
      </div>
    </div>

    <div class="card mt-2">
      <div class="card-header"><h2>Adjust leave balance</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/organization/leave/balances/adjust')) ?>">
          <?= csrf_field() ?>
          <div class="form-group">
            <label>Employee ID *</label>
            <input class="form-control" type="number" name="employee_id" required min="1" placeholder="e.g. 12">
            <div class="hint">Enter the numeric employee ID (visible on the employee's profile page).</div>
          </div>
          <div class="form-group">
            <label>Leave type *</label>
            <select class="form-control" name="leave_type_id" required>
              <option value="">Select type…</option>
              <?php foreach ($types as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?> (<?= e($t['code']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>Year *</label>
              <input class="form-control" type="number" name="year" required min="2000" value="<?= (int)gmdate('Y') ?>">
            </div>
            <div class="form-group">
              <label>Adjustment days *</label>
              <input class="form-control" type="number" name="adjustment_days" required step="0.5" placeholder="e.g. 3 or -1">
            </div>
          </div>
          <div class="form-group">
            <label>Reason *</label>
            <input class="form-control" name="reason" required maxlength="255" placeholder="e.g. Carried over from 2024 / correction">
            <div class="hint">Use a negative adjustment to reduce the balance. The balance row is created if it does not exist yet.</div>
          </div>
          <button class="btn btn-primary btn-block">Apply adjustment</button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if ($canManage): ?>
<div class="modal-overlay" id="leaveTypeEditModal">
  <div class="modal">
    <div class="modal-header"><h3>Edit leave type <span class="mono text-sm" id="lteCodeLabel"></span></h3><button class="close" data-close-modal>&times;</button></div>
    <form method="post" action="" id="leaveTypeEditForm">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-group">
          <label>Name *</label>
          <input class="form-control" name="name" id="lteName" required maxlength="150">
        </div>
        <div class="form-group">
          <label class="flex" style="align-items:center;gap:8px"><input type="checkbox" name="is_paid" value="1" id="ltePaid"> Paid leave</label>
        </div>
        <div class="form-group">
          <label>Annual entitlement days *</label>
          <input class="form-control" type="number" name="annual_entitlement_days" id="lteDays" required min="0" step="0.5">
        </div>
        <div class="form-group">
          <label>Status</label>
          <select class="form-control" name="status" id="lteStatus">
            <option value="active">Active</option>
            <option value="archived">Archived</option>
          </select>
          <div class="hint">Archived types stay visible for history but cannot be selected on new requests.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button class="btn btn-primary">Save leave type</button>
      </div>
    </form>
  </div>
</div>

<script>
function openLeaveTypeEdit(id, name, code, paid, days, status) {
  var form = document.getElementById('leaveTypeEditForm');
  form.action = TP.baseUrl + '/organization/leave/types/' + id;
  document.getElementById('lteCodeLabel').textContent = code || '';
  document.getElementById('lteName').value = name || '';
  document.getElementById('ltePaid').checked = parseInt(paid, 10) === 1;
  document.getElementById('lteDays').value = days || '';
  document.getElementById('lteStatus').value = status || 'active';
  tpOpenModal('leaveTypeEditModal');
  document.getElementById('lteName').focus();
}
</script>
<?php endif; ?>
