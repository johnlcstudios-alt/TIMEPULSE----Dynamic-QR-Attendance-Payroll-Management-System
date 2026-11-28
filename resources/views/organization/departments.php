<div class="two-col">
  <div class="card">
    <div class="card-header"><h2>Departments</h2><div class="spacer"></div><span class="badge badge-indigo"><?= count($departments) ?></span></div>
    <div class="card-body flush">
      <?php if (empty($departments)): ?>
        <div class="empty-state"><div class="icon">🏢</div><h3>No departments</h3><p>Create departments to organize your workforce.</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Department</th><th>Code</th><th class="num">Headcount</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d): ?>
              <tr>
                <td>
                  <strong><?= e($d['name']) ?></strong>
                  <?php if ($d['description']): ?><div class="text-muted text-sm"><?= e($d['description']) ?></div><?php endif; ?>
                </td>
                <td class="mono text-sm"><?= e($d['code'] ?? '—') ?></td>
                <td class="num"><?= (int)$d['headcount'] ?></td>
                <td><?= \App\Helpers\workflow_status_badge($d['status']) ?></td>
                <td class="actions">
                  <?php if ($canManage): ?>
                    <button class="btn btn-secondary btn-sm" onclick="openEdit(<?= (int)$d['id'] ?>, <?= e(json_encode($d['name'])) ?>, <?= e(json_encode($d['code'])) ?>)">Edit</button>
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
    <div class="card-header"><h3 id="deptFormTitle">New department</h3></div>
    <div class="card-body">
      <form method="post" action="<?= e(url('/organization/departments')) ?>" id="deptForm">
        <?= csrf_field() ?>
        <input type="hidden" name="_method" value="POST" id="deptMethod">
        <div class="form-group"><label>Name *</label><input class="form-control" name="name" id="deptName" required maxlength="150"></div>
        <div class="form-group"><label>Code</label><input class="form-control" name="code" id="deptCode" maxlength="50"></div>
        <div class="form-group" id="deptStatusGroup" style="display:none"><label>Status</label>
          <select class="form-control" name="status" id="deptStatus">
            <option value="active">Active</option><option value="archived">Archived</option>
          </select>
        </div>
        <button class="btn btn-primary btn-block" id="deptSubmit">Create department</button>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
function openEdit(id, name, code) {
  var form = document.getElementById('deptForm');
  form.action = TP.baseUrl + '/organization/departments/' + id;
  document.getElementById('deptMethod').value = 'POST';
  document.getElementById('deptName').value = name || '';
  document.getElementById('deptCode').value = code || '';
  document.getElementById('deptStatusGroup').style.display = 'block';
  document.getElementById('deptFormTitle').textContent = 'Edit department #' + id;
  document.getElementById('deptSubmit').textContent = 'Save department';
  document.getElementById('deptName').focus();
}
</script>
