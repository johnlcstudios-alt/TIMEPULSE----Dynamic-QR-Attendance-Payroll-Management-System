<div class="two-col">
  <div class="card">
    <div class="card-header"><h2>Positions</h2><div class="spacer"></div><span class="badge badge-indigo"><?= count($positions) ?></span></div>
    <div class="card-body flush">
      <?php if (empty($positions)): ?>
        <div class="empty-state"><div class="icon">🏷️</div><h3>No positions</h3><p>Create positions (job titles) for your organization.</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Position</th><th>Code</th><th>Level</th><th class="num">Headcount</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($positions as $p): ?>
              <tr>
                <td><strong><?= e($p['name']) ?></strong></td>
                <td class="mono text-sm"><?= e($p['code'] ?? '—') ?></td>
                <td class="text-muted"><?= $p['level'] ? e((string)$p['level']) : '—' ?></td>
                <td class="num"><?= (int)$p['headcount'] ?></td>
                <td><?= \App\Helpers\workflow_status_badge($p['status']) ?></td>
                <td class="actions">
                  <?php if ($canManage): ?>
                    <button class="btn btn-secondary btn-sm" onclick="openPosEdit(<?= (int)$p['id'] ?>, <?= e(json_encode($p['name'])) ?>, <?= e(json_encode($p['code'])) ?>)">Edit</button>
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

  <?php if ($canManage): ?>
  <div class="card">
    <div class="card-header"><h3 id="posFormTitle">New position</h3></div>
    <div class="card-body">
      <form method="post" action="<?= e(url('/organization/positions')) ?>" id="posForm">
        <?= csrf_field() ?>
        <div class="form-group"><label>Name *</label><input class="form-control" name="name" id="posName" required maxlength="150"></div>
        <div class="form-group"><label>Code</label><input class="form-control" name="code" id="posCode" maxlength="50"></div>
        <div class="form-group" id="posStatusGroup" style="display:none"><label>Status</label>
          <select class="form-control" name="status" id="posStatus">
            <option value="active">Active</option><option value="archived">Archived</option>
          </select>
        </div>
        <button class="btn btn-primary btn-block" id="posSubmit">Create position</button>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
function openPosEdit(id, name, code) {
  var form = document.getElementById('posForm');
  form.action = TP.baseUrl + '/organization/positions/' + id;
  document.getElementById('posName').value = name || '';
  document.getElementById('posCode').value = code || '';
  document.getElementById('posStatusGroup').style.display = 'block';
  document.getElementById('posFormTitle').textContent = 'Edit position #' + id;
  document.getElementById('posSubmit').textContent = 'Save position';
  document.getElementById('posName').focus();
}
</script>
