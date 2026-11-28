<div class="card">
  <div class="card-header">
    <h2>My timesheets <span class="badge badge-indigo"><?= number_format(count($entries)) ?></span></h2>
  </div>
  <div class="card-body flush">
    <?php if (empty($entries)): ?>
      <div class="empty-state">
        <div class="icon">🧾</div>
        <h3>No timesheets yet</h3>
        <p>Timesheets are generated per payroll cutoff period. They will appear here once your organization generates them.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Period</th><th>Dates</th><th>Days present</th><th>Regular</th><th>Overtime</th><th>Late</th><th>Status</th><th>Approved</th></tr></thead>
          <tbody>
          <?php foreach ($entries as $te): ?>
            <tr>
              <td>
                <strong><?= e($te['period_name']) ?></strong>
                <div class="text-muted text-sm"><?= e(str_replace('_', ' ', $te['period_status'])) ?></div>
              </td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_date($te['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($te['end_date'])) ?></td>
              <td class="num"><?= (int)$te['days_present'] ?></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$te['regular_minutes'])) ?></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$te['overtime_minutes'])) ?></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$te['late_minutes'])) ?></td>
              <td><?= \App\Helpers\workflow_status_badge($te['status']) ?></td>
              <td class="nowrap"><?= $te['approved_at'] ? e(\App\Helpers\fmt_dt($te['approved_at'], \App\Core\TenantContext::timezone(), 'M j, Y g:i A')) : '—' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
