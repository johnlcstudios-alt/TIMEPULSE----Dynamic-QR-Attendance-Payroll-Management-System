<div class="card">
  <div class="card-header">
    <h2><?= e($reportTitle) ?></h2>
    <div class="spacer"></div>
    <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/reports/' . $report . '/export/csv')) ?>?<?= e(http_build_query(array_merge($_GET, []))) ?>">⬇ CSV</a>
    <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/reports/' . $report . '/export/pdf')) ?>?<?= e(http_build_query(array_merge($_GET, []))) ?>" target="_blank">⬇ PDF</a>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/reports')) ?>">← All reports</a>
  </div>
  <div class="table-toolbar">
    <form method="get" class="flex flex-wrap">
      <div class="form-group" style="margin:0"><label class="text-sm">From</label><input class="form-control" type="date" name="from" value="<?= e($filters['from']) ?>"></div>
      <div class="form-group" style="margin:0"><label class="text-sm">To</label><input class="form-control" type="date" name="to" value="<?= e($filters['to']) ?>"></div>
      <?php if (in_array($report, ['attendance-daily', 'attendance-monthly', 'late-absence', 'department-attendance'], true)): ?>
        <div class="form-group" style="margin:0"><label class="text-sm">Department</label>
          <select class="form-control" name="department">
            <option value="0">All</option>
            <?php foreach ($departments as $d): ?><option value="<?= (int)$d['id'] ?>" <?= $filters['department'] === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <?php if (in_array($report, ['attendance-daily', 'attendance-employee'], true)): ?>
        <div class="form-group" style="margin:0"><label class="text-sm">Employee</label>
          <select class="form-control" name="employee">
            <option value="0">All</option>
            <?php foreach ($employees as $emp): ?><option value="<?= (int)$emp['id'] ?>" <?= $filters['employee'] === (int)$emp['id'] ? 'selected' : '' ?>><?= e($emp['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <?php if ($report === 'attendance-daily'): ?>
        <div class="form-group" style="margin:0"><label class="text-sm">Status</label>
          <select class="form-control" name="status">
            <option value="">All</option>
            <?php foreach (['PRESENT', 'LATE', 'ABSENT', 'ON_LEAVE', 'REST_DAY', 'HOLIDAY', 'INCOMPLETE', 'FOR_REVIEW'] as $s): ?>
              <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $s)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <?php if ($report === 'employee-directory'): ?>
        <div class="form-group" style="margin:0"><label class="text-sm">Employment</label>
          <select class="form-control" name="employment_status">
            <option value="active" <?= $filters['employment_status'] === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="archived" <?= $filters['employment_status'] === 'archived' ? 'selected' : '' ?>>Archived</option>
            <option value="" <?= $filters['employment_status'] === '' ? 'selected' : '' ?>>All</option>
          </select>
        </div>
      <?php endif; ?>
      <?php if (in_array($report, ['payroll-register'], true)): ?>
        <div class="form-group" style="margin:0"><label class="text-sm">Period</label>
          <select class="form-control" name="period">
            <option value="0">All</option>
            <?php foreach ($periods as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $filters['period'] === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <button class="btn btn-primary btn-sm" style="margin-top:18px">Apply filters</button>
    </form>
  </div>
  <div class="card-body flush">
    <?php if (empty($rows)): ?>
      <div class="empty-state"><div class="icon">📊</div><h3>No data for this report</h3><p>Adjust the filters or generate more activity first.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><?php foreach ($columns as $col): ?><th><?= e($col) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
          <?php foreach (array_slice($rows, 0, 500) as $row): ?>
            <tr><?php foreach ($columns as $col): ?><td class="<?= str_contains($col, '(min)') || str_contains($col, 'Gross') || str_contains($col, 'Net') || str_contains($col, 'Cost') || str_contains($col, 'Deductions') || str_contains($col, 'SSS') || str_contains($col, 'Phil') || str_contains($col, 'Pag') ? 'num' : '' ?>"><?= e($row[$col] ?? '') ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (count($rows) > 500): ?>
        <div class="alert alert-info" style="margin:14px">Showing the first 500 rows — use CSV/PDF export for the complete result set (<?= count($rows) ?> rows).</div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
