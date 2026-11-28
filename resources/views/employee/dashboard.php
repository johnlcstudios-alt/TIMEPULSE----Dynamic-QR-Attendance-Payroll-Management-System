<?php
$tz = \App\Core\TenantContext::timezone();
$todayWorked = $todayRow !== null ? (int)$todayRow['worked_minutes'] : 0;
$statusLabel = $todayRow !== null ? (string)$todayRow['status'] : 'NOT CLOCKED IN';
$balanceTotal = 0.0;
foreach ($balances as $b) {
    $carried = (float)($b['carried_over_days'] ?? $b['carried_over'] ?? 0);
    $balanceTotal += max(0.0, (float)$b['entitled_days'] + $carried + (float)$b['granted_days'] + (float)$b['adjusted_days']
        - (float)$b['used_days'] - (float)$b['pending_days']);
}
?>
<div class="grid-stats">
  <div class="stat-card"><div class="stat-icon indigo">🕒</div><div><div class="stat-value"><?= e(str_replace('_', ' ', $statusLabel)) ?></div><div class="stat-label">Current status</div></div></div>
  <div class="stat-card"><div class="stat-icon green">⏱️</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes($todayWorked)) ?></div><div class="stat-label">Worked today</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">📅</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes((int)$monthMinutes)) ?></div><div class="stat-label">Worked this month</div></div></div>
  <div class="stat-card"><div class="stat-icon violet">🌴</div><div><div class="stat-value"><?= number_format($balanceTotal, 1) ?></div><div class="stat-label">Leave days available</div></div></div>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header"><h2>Today's schedule</h2><div class="spacer"></div><span class="text-muted text-sm"><?= e(\App\Helpers\fmt_date($today, 'l, M j, Y')) ?></span></div>
      <div class="card-body">
        <?php if ($todaySchedule['is_holiday']): ?>
          <span class="badge badge-violet">Holiday — <?= e($todaySchedule['holiday_name']) ?></span>
        <?php elseif ($todaySchedule['is_rest_day']): ?>
          <span class="badge badge-slate">Rest day</span>
        <?php elseif ($todaySchedule['is_scheduled']): ?>
          <strong><?= e(substr((string)$todaySchedule['scheduled_start'], 0, 5) . ' – ' . substr((string)$todaySchedule['scheduled_end'], 0, 5)) ?></strong>
          <span class="text-muted text-sm">· <?= (int)$todaySchedule['break_minutes'] ?> min break<?= $todaySchedule['is_overnight'] ? ' · overnight shift' : '' ?></span>
        <?php else: ?>
          <span class="text-muted">No schedule assigned.</span>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Today's events</h2></div>
      <div class="card-body">
        <?php if (empty($todayEvents)): ?>
          <div class="empty-state"><div class="icon">🔳</div><h3>No events today yet</h3><p>Scan your QR at a kiosk to record your attendance events.</p></div>
        <?php else: ?>
          <ul class="timeline">
            <?php foreach ($todayEvents as $ev): ?>
              <li>
                <span class="t-time"><?= e(\App\Helpers\fmt_dt($ev['event_at_local'], $tz, 'g:i A')) ?></span>
                <span><strong><?= e(str_replace('_', ' ', $ev['event_type'])) ?></strong> <span class="text-muted text-sm">· <?= e($ev['source'] === 'qr' ? 'QR scan' : $ev['source']) ?></span></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Recent attendance</h2><div class="spacer"></div><a class="btn btn-secondary btn-sm" href="<?= e(url('/employee/attendance')) ?>">View all</a></div>
      <div class="card-body flush">
        <?php if (empty($recent)): ?>
          <div class="empty-state"><div class="icon">🗓️</div><h3>No attendance history yet</h3><p>Your daily attendance records will appear here after your first QR scan.</p></div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Date</th><th>Time in</th><th>Time out</th><th>Worked</th><th>Status</th></tr></thead>
              <tbody>
              <?php foreach ($recent as $row): ?>
                <tr>
                  <td class="nowrap"><?= e(\App\Helpers\fmt_date($row['work_date'], 'D, M j, Y')) ?></td>
                  <td class="nowrap"><?= $row['actual_time_in'] ? e(\App\Helpers\fmt_dt($row['actual_time_in'], $tz, 'g:i A')) : '—' ?></td>
                  <td class="nowrap"><?= $row['actual_time_out'] ? e(\App\Helpers\fmt_dt($row['actual_time_out'], $tz, 'g:i A')) : '—' ?></td>
                  <td class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$row['worked_minutes'])) ?></td>
                  <td><?= \App\Helpers\attendance_status_badge($row['status']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Leave balances</h2><div class="spacer"></div><a class="btn btn-secondary btn-sm" href="<?= e(url('/employee/leave')) ?>">My leave</a></div>
      <div class="card-body">
        <?php if (empty($balances)): ?>
          <div class="empty-state"><div class="icon">🌴</div><h3>No leave balances</h3><p>Leave entitlements for the current year will appear here once configured by HR.</p></div>
        <?php else: ?>
          <?php foreach ($balances as $b): ?>
            <?php
              $carried = (float)($b['carried_over_days'] ?? $b['carried_over'] ?? 0);
              $available = (float)$b['entitled_days'] + $carried + (float)$b['granted_days'] + (float)$b['adjusted_days']
                  - (float)$b['used_days'] - (float)$b['pending_days'];
            ?>
            <div style="padding:9px 0; border-bottom:1px dashed var(--tp-slate-200)">
              <div class="flex" style="justify-content:space-between">
                <strong><?= e($b['type_name']) ?></strong>
                <span class="badge badge-<?= $available > 0 ? 'green' : 'red' ?>"><?= number_format($available, 1) ?> days</span>
              </div>
              <div class="text-muted text-sm mt-1">Entitled <?= number_format((float)$b['entitled_days'], 1) ?> · Used <?= number_format((float)$b['used_days'], 1) ?> · Pending <?= number_format((float)$b['pending_days'], 1) ?></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Latest payslip</h2></div>
      <div class="card-body">
        <?php if ($latestPayslip === null): ?>
          <div class="empty-state"><div class="icon">💼</div><h3>No payslips yet</h3><p>Published payslips will appear here once payroll is processed.</p></div>
        <?php else: ?>
          <div class="flex mb-1" style="justify-content:space-between">
            <strong><?= e($latestPayslip['period_name']) ?></strong>
            <span class="badge badge-green">Published</span>
          </div>
          <div class="text-muted text-sm mb-2">Payslip #<?= e($latestPayslip['payslip_number']) ?> · Pay date <?= e(\App\Helpers\fmt_date($latestPayslip['pay_date'])) ?></div>
          <dl class="kv-list">
            <dt>Gross pay</dt><dd><strong><?= money($latestPayslip['gross_pay'], \App\Core\TenantContext::currency()) ?></strong></dd>
            <dt>Net pay</dt><dd><strong><?= money($latestPayslip['net_pay'], \App\Core\TenantContext::currency()) ?></strong></dd>
          </dl>
          <a class="btn btn-primary btn-sm mt-2" href="<?= e(url('/employee/payslips/' . $latestPayslip['id'] . '/download')) ?>">Download payslip</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Pending requests</h2></div>
      <div class="card-body">
        <?php $reqItems = [
            ['leave', 'Leave requests awaiting decision', '/employee/leave'],
            ['corrections', 'Attendance corrections under review', '/employee/corrections'],
        ]; ?>
        <?php foreach ($reqItems as [$key, $label, $link]): ?>
          <?php $count = (int)($pendingRequests[$key] ?? 0); ?>
          <div class="flex" style="justify-content:space-between; padding:9px 0; border-bottom:1px dashed var(--tp-slate-200)">
            <span><?= e($label) ?></span>
            <?php if ($count > 0): ?>
              <a class="badge badge-amber" href="<?= e(url($link)) ?>"><?= $count ?> pending →</a>
            <?php else: ?>
              <span class="badge badge-green">0</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
