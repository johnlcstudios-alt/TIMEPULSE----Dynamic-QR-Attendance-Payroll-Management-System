<div class="card">
  <div class="card-header">
    <h2>Employees <span class="badge badge-indigo"><?= number_format($total) ?></span></h2>
    <div class="spacer"></div>
    <form method="get" class="flex flex-wrap">
      <input class="form-control" type="search" name="q" placeholder="Search name / number / email" value="<?= e($search) ?>" style="width:210px">
      <select class="form-control" name="department" style="width:170px">
        <option value="0">All departments</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= $deptFilter === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="form-control" name="status" style="width:130px">
        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="archived" <?= $statusFilter === 'archived' ? 'selected' : '' ?>>Archived</option>
        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All</option>
      </select>
      <button class="btn btn-secondary btn-sm">Filter</button>
    </form>
    <?php if ($canManage): ?>
      <a class="btn btn-primary btn-sm" href="<?= e(url('/organization/employees/create')) ?>">+ Add employee</a>
    <?php endif; ?>
  </div>
  <div class="card-body flush">
    <?php if (empty($employees)): ?>
      <div class="empty-state">
        <div class="icon">👥</div>
        <h3>No employees found</h3>
        <p><?= $search !== '' || $deptFilter > 0 ? 'Try adjusting your search or filters.' : 'Register your first employee to get started.' ?></p>
        <?php if ($canManage && $search === '' && $deptFilter === 0): ?><a class="btn btn-primary" href="<?= e(url('/organization/employees/create')) ?>">Add employee</a><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Employee</th><th>Department / position</th><th>Type</th><th>Compensation</th><th>Portal</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($employees as $emp): ?>
            <?php
              $comp = match ($emp['salary_type'] ?? null) {
                  'monthly' => money($emp['monthly_rate']) . ' /mo',
                  'daily' => money($emp['daily_rate']) . ' /day',
                  'hourly' => money($emp['hourly_rate']) . ' /hr',
                  default => 'Not set',
              };
            ?>
            <tr>
              <td>
                <div class="flex">
                  <span class="avatar-circle sm"><?= e(strtoupper(substr($emp['first_name'], 0, 1) . substr($emp['last_name'], 0, 1))) ?></span>
                  <div>
                    <strong><?= e(trim($emp['first_name'] . ' ' . ($emp['middle_name'] ? $emp['middle_name'][0] . '. ' : '') . $emp['last_name'] . ($emp['suffix'] ? ' ' . $emp['suffix'] : ''))) ?></strong>
                    <div class="text-muted text-sm mono"><?= e($emp['employee_number']) ?></div>
                  </div>
                </div>
              </td>
              <td><?= e($emp['department_name'] ?? '—') ?><div class="text-muted text-sm"><?= e($emp['position_name'] ?? '—') ?></div></td>
              <td class="text-sm text-muted"><?= e(str_replace('_', ' ', $emp['employment_type'] ?? '—')) ?></td>
              <td class="nowrap text-sm"><?= e($comp) ?></td>
              <td>
                <?php if ($emp['login_email']): ?><span class="badge badge-green">Linked</span>
                <?php else: ?><span class="badge badge-slate">No account</span><?php endif; ?>
              </td>
              <td><?= \App\Helpers\workflow_status_badge($emp['status']) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/employees/' . $emp['id'])) ?>">View</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php $pages = (int)ceil($total / $perPage); if ($pages > 1): ?>
        <div class="pagination">
          <?php $qs = fn($p) => http_build_query(array_filter(array_merge($_GET, ['page' => $p]), fn($v) => $v !== '' && $v !== null)); ?>
          <?php if ($page > 1): ?><a href="?<?= e($qs($page - 1)) ?>">‹ Prev</a><?php endif; ?>
          <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
            <?php if ($p === $page): ?><span class="current"><?= $p ?></span><?php else: ?><a href="?<?= e($qs($p)) ?>"><?= $p ?></a><?php endif; ?>
          <?php endfor; ?>
          <?php if ($page < $pages): ?><a href="?<?= e($qs($page + 1)) ?>">Next ›</a><?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
