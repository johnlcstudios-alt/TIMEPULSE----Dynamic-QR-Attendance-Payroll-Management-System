<?php
$tz = \App\Core\TenantContext::timezone();
$summary = ['present' => 0, 'late' => 0, 'absent' => 0, 'on_leave' => 0, 'worked' => 0];
foreach ($rows as $r) {
    switch ($r['status']) {
        case 'PRESENT': $summary['present']++; break;
        case 'LATE': $summary['late']++; break;
        case 'ABSENT': $summary['absent']++; break;
        case 'ON_LEAVE': $summary['on_leave']++; break;
    }
    $summary['worked'] += (int)$r['worked_minutes'];
}
$evColors = ['TIME_IN' => 'green', 'BREAK_OUT' => 'amber', 'BREAK_IN' => 'blue', 'TIME_OUT' => 'indigo'];
?>
<div class="grid-stats">
  <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-value"><?= number_format($summary['present']) ?></div><div class="stat-label">Present</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏰</div><div><div class="stat-value"><?= number_format($summary['late']) ?></div><div class="stat-label">Late</div></div></div>
  <div class="stat-card"><div class="stat-icon red">🚫</div><div><div class="stat-value"><?= number_format($summary['absent']) ?></div><div class="stat-label">Absent</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">🌴</div><div><div class="stat-value"><?= number_format($summary['on_leave']) ?></div><div class="stat-label">On leave</div></div></div>
  <div class="stat-card"><div class="stat-icon indigo">⏱️</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes($summary['worked'])) ?></div><div class="stat-label">Total worked</div></div></div>
</div>

<div class="card">
  <div class="card-header">
    <h2>Daily attendance <span class="badge badge-indigo"><?= number_format(count($rows)) ?></span></h2>
    <div class="spacer"></div>
    <form method="get" action="<?= e(url('/employee/attendance')) ?>" class="flex flex-wrap">
      <input class="form-control" type="month" name="month" value="<?= e($month) ?>">
      <button class="btn btn-secondary btn-sm">Apply</button>
    </form>
  </div>
  <div class="card-body flush">
    <?php if (empty($rows)): ?>
      <div class="empty-state">
        <div class="icon">🗓️</div>
        <h3>No attendance for this month</h3>
        <p>No daily attendance records were found for <?= e(\App\Helpers\fmt_date($month . '-01', 'F Y')) ?>. Try another month.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Date</th><th>Time in</th><th>Time out</th><th>Worked</th><th>Late</th><th>Undertime</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td class="nowrap"><?= e(\App\Helpers\fmt_date($row['work_date'], 'D, M j, Y')) ?></td>
              <td class="nowrap"><?= $row['actual_time_in'] ? e(\App\Helpers\fmt_dt($row['actual_time_in'], $tz, 'g:i A')) : '—' ?></td>
              <td class="nowrap"><?= $row['actual_time_out'] ? e(\App\Helpers\fmt_dt($row['actual_time_out'], $tz, 'g:i A')) : '—' ?></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_minutes((int)$row['worked_minutes'])) ?></td>
              <td class="nowrap"><?= (int)$row['late_minutes'] > 0 ? e((string)(int)$row['late_minutes']) . ' min' : '—' ?></td>
              <td class="nowrap"><?= (int)$row['undertime_minutes'] > 0 ? e((string)(int)$row['undertime_minutes']) . ' min' : '—' ?></td>
              <td><?= \App\Helpers\attendance_status_badge($row['status']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header"><h2>Recent events <span class="badge badge-slate"><?= number_format(count($events)) ?></span></h2></div>
  <div class="card-body flush">
    <?php if (empty($events)): ?>
      <div class="empty-state"><div class="icon">🔳</div><h3>No events this month</h3><p>QR scans recorded at kiosks for the selected month will appear here.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Event</th><th>Local time</th><th>Source</th></tr></thead>
          <tbody>
          <?php foreach ($events as $ev): ?>
            <tr>
              <td>
                <span class="badge badge-<?= $evColors[$ev['event_type']] ?? 'slate' ?>"><?= e(str_replace('_', ' ', $ev['event_type'])) ?></span>
                <?php if ($ev['status'] !== 'valid'): ?><?= \App\Helpers\workflow_status_badge($ev['status']) ?><?php endif; ?>
              </td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_dt($ev['event_at_local'], $tz)) ?></td>
              <td class="text-muted text-sm"><?= e($ev['source'] === 'qr' ? 'QR scan' : $ev['source']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
