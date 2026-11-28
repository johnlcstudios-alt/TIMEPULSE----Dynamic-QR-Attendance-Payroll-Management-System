<div class="card">
  <div class="card-header">
    <h2>Attendance exceptions <span class="badge badge-indigo"><?= number_format(count($exceptions)) ?></span></h2>
    <div class="spacer"></div>
    <div class="flex flex-wrap">
      <?php foreach (['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'] as $tab => $label): ?>
        <a class="btn btn-sm <?= $status === $tab ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('/organization/attendance/exceptions?status=' . $tab)) ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card-body flush">
    <?php if (empty($exceptions)): ?>
      <div class="empty-state">
        <div class="icon">🛡️</div>
        <h3>No <?= e($status) ?> exceptions</h3>
        <p><?= $status === 'open' ? 'Attendance anomalies such as missing time outs or unpaired breaks will be flagged here for review.' : 'Nothing has been marked ' . e($status) . ' yet.' ?></p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Date</th><th>Employee</th><th>Type</th><th>Details</th><th>Created</th><th style="width:200px"></th></tr></thead>
          <tbody>
          <?php foreach ($exceptions as $ax): ?>
            <tr>
              <td class="nowrap"><strong><?= e(\App\Helpers\fmt_date($ax['work_date'], 'D, M j, Y')) ?></strong></td>
              <td>
                <a href="<?= e(url('/organization/attendance/employee/' . $ax['employee_id'])) ?>"><strong><?= e(trim($ax['first_name'] . ' ' . $ax['last_name'])) ?></strong></a>
                <div class="text-muted text-sm mono"><?= e($ax['employee_number']) ?></div>
              </td>
              <td><span class="badge badge-amber"><?= e(str_replace('_', ' ', (string)$ax['exception_type'])) ?></span></td>
              <td class="text-sm" style="max-width:280px"><?= $ax['details'] !== null && $ax['details'] !== '' ? e((string)$ax['details']) : '<span class="text-muted">—</span>' ?></td>
              <td class="text-muted text-sm nowrap"><?= e(\App\Helpers\relative_time($ax['created_at'] ?? null)) ?></td>
              <td>
                <?php if ($canManage && $status === 'open'): ?>
                  <div class="actions">
                    <form method="post" action="<?= e(url('/organization/attendance/exceptions/' . $ax['id'] . '/resolve')) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="resolve">
                      <button class="btn btn-success btn-sm">Resolve</button>
                    </form>
                    <form method="post" action="<?= e(url('/organization/attendance/exceptions/' . $ax['id'] . '/resolve')) ?>" data-confirm="Dismiss this exception without changes?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="dismiss">
                      <button class="btn btn-secondary btn-sm">Dismiss</button>
                    </form>
                  </div>
                <?php else: ?>
                  <span class="text-muted text-sm">—</span>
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
