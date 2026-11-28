<?php /** Single timesheet entry — Vars: $period, $entry, $details */ ?>
<?php $tz = \App\Core\TenantContext::timezone(); ?>

<div class="card">
  <div class="card-header">
    <h2>
      <?= e(trim($entry['first_name'] . ' ' . $entry['last_name'])) ?>
      <span class="badge badge-indigo mono"><?= e($entry['employee_number']) ?></span>
      <?= \App\Helpers\workflow_status_badge((string)$entry['status']) ?>
    </h2>
    <div class="spacer"></div>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/timesheets/periods/' . $period['id'])) ?>">← <?= e($period['name']) ?></a>
  </div>
  <div class="card-body">
    <dl class="kv-list">
      <dt>Period</dt><dd><?= e($period['name']) ?> · <?= e(\App\Helpers\fmt_date($period['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($period['end_date'])) ?> · version v<?= (int)$entry['version'] ?></dd>
      <dt>Days present</dt><dd><?= number_format((int)$entry['days_present']) ?></dd>
      <dt>Days absent</dt><dd><?= number_format((int)$entry['days_absent']) ?></dd>
      <dt>Paid leave days</dt><dd><?= number_format((int)$entry['days_on_leave_paid']) ?></dd>
      <dt>Unpaid leave days</dt><dd><?= number_format((int)$entry['days_on_leave_unpaid']) ?></dd>
      <dt>Total worked</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['total_work_minutes'])) ?></dd>
      <dt>Regular</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['regular_minutes'])) ?></dd>
      <dt>Overtime (approved)</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['overtime_minutes'])) ?></dd>
      <dt>Overtime (pending)</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['overtime_minutes_pending'])) ?></dd>
      <dt>Late</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['late_minutes'])) ?></dd>
      <dt>Undertime</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['undertime_minutes'])) ?></dd>
      <dt>Night differential</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['night_diff_minutes'])) ?></dd>
      <dt>Regular holiday</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['holiday_regular_minutes'])) ?></dd>
      <dt>Special holiday</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['holiday_special_minutes'])) ?></dd>
      <dt>Rest day</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['rest_day_minutes'])) ?></dd>
      <dt>Break (unpaid)</dt><dd class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$entry['break_minutes'])) ?></dd>
      <dt>Exceptions</dt><dd><?php if ((int)$entry['exception_count'] > 0): ?><span class="badge badge-amber"><?= number_format((int)$entry['exception_count']) ?></span><?php else: ?><span class="text-muted">0</span><?php endif; ?></dd>
      <?php if (!empty($entry['rejection_reason'])): ?><dt>Rejection reason</dt><dd><?= e($entry['rejection_reason']) ?></dd><?php endif; ?>
    </dl>
  </div>
</div>

<div class="card mt-2">
  <div class="card-header"><h2>Daily details <span class="badge badge-indigo"><?= number_format(count($details)) ?> days</span></h2></div>
  <div class="card-body flush">
    <?php if (empty($details)): ?>
      <div class="empty-state">
        <div class="icon">📅</div>
        <h3>No day-level details</h3>
        <p>Day breakdowns are stored when timesheets are generated from attendance. Regenerate the period to populate them.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Work date</th><th>Status</th><th class="num">Worked</th><th class="num">OT</th><th class="num">Late</th><th class="num">Night diff</th><th class="num">Holiday</th><th>Actual time in</th><th>Actual time out</th><th>Remark</th></tr></thead>
          <tbody>
          <?php foreach ($details as $d): ?>
            <tr>
              <td class="nowrap"><?= e(\App\Helpers\fmt_date($d['work_date'], 'D, M j, Y')) ?></td>
              <td><?= \App\Helpers\attendance_status_badge((string)$d['day_status']) ?></td>
              <td class="num nowrap"><?= (int)$d['worked_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$d['worked_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num nowrap"><?= (int)$d['overtime_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$d['overtime_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num nowrap"><?= (int)$d['late_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$d['late_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num nowrap"><?= (int)$d['night_diff_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$d['night_diff_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num nowrap"><?= (int)$d['holiday_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$d['holiday_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_dt($d['actual_time_in'] ?? null, $tz, 'M j, g:i A')) ?></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_dt($d['actual_time_out'] ?? null, $tz, 'M j, g:i A')) ?></td>
              <td class="text-sm text-muted"><?= e($d['remark'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
