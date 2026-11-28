<?php $tz = \App\Core\TenantContext::timezone(); ?>
<?php
$summary = ['present' => 0, 'late' => 0, 'absent' => 0, 'onLeave' => 0, 'worked' => 0, 'lateMinutes' => 0, 'underMinutes' => 0];
foreach ($rows as $r) {
    $summary['worked'] += (int)($r['worked_minutes'] ?? 0);
    $summary['lateMinutes'] += (int)($r['late_minutes'] ?? 0);
    $summary['underMinutes'] += (int)($r['undertime_minutes'] ?? 0);
    switch ($r['status'] ?? '') {
        case 'PRESENT': $summary['present']++; break;
        case 'LATE': $summary['present']++; $summary['late']++; break;
        case 'ABSENT': $summary['absent']++; break;
        case 'ON_LEAVE': $summary['onLeave']++; break;
    }
}
?>

<div class="card">
  <div class="card-body">
    <div class="flex flex-wrap" style="justify-content:space-between; align-items:center">
      <div class="flex">
        <span class="avatar-circle"><?= e(strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1))) ?></span>
        <div>
          <strong style="font-size:15px"><?= e(trim($employee['first_name'] . ' ' . $employee['last_name'])) ?></strong>
          <div class="text-muted text-sm mono"><?= e($employee['employee_number']) ?></div>
        </div>
      </div>
      <div class="flex flex-wrap">
        <form method="get" action="<?= e(url('/organization/attendance/employee/' . $employee['id'])) ?>" class="flex flex-wrap">
          <input class="form-control" type="month" name="month" value="<?= e($month) ?>" style="width:160px">
          <button class="btn btn-secondary btn-sm">Filter</button>
        </form>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/employees/' . $employee['id'])) ?>">Employee profile</a>
      </div>
    </div>
  </div>
</div>

<div class="grid-stats mt-2">
  <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-value"><?= number_format($summary['present']) ?></div><div class="stat-label">Days present</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏰</div><div><div class="stat-value"><?= number_format($summary['late']) ?></div><div class="stat-label">Late days</div></div></div>
  <div class="stat-card"><div class="stat-icon red">🚫</div><div><div class="stat-value"><?= number_format($summary['absent']) ?></div><div class="stat-label">Absent days</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">🌴</div><div><div class="stat-value"><?= number_format($summary['onLeave']) ?></div><div class="stat-label">Days on leave</div></div></div>
  <div class="stat-card"><div class="stat-icon indigo">🕗</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes($summary['worked'])) ?></div><div class="stat-label">Total worked</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏱️</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes($summary['lateMinutes'])) ?></div><div class="stat-label">Total late</div></div></div>
  <div class="stat-card"><div class="stat-icon red">⬇️</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes($summary['underMinutes'])) ?></div><div class="stat-label">Total undertime</div></div></div>
</div>

<div class="card mt-2">
  <div class="card-header">
    <h2>Daily attendance <span class="badge badge-indigo"><?= e(\App\Helpers\fmt_date($month . '-01', 'F Y')) ?></span></h2>
  </div>
  <div class="card-body flush">
    <?php if (empty($rows)): ?>
      <div class="empty-state">
        <div class="icon">📅</div>
        <h3>No attendance for this month</h3>
        <p>No daily attendance was computed for <?= e($employee['first_name']) ?> in <?= e(\App\Helpers\fmt_date($month . '-01', 'F Y')) ?>. Try another month.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Date</th><th>Time in</th><th>Time out</th><th class="num">Worked</th><th class="num">Late</th><th class="num">Undertime</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td class="nowrap"><strong><?= e(\App\Helpers\fmt_date($row['work_date'], 'D, M j, Y')) ?></strong></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_dt($row['actual_time_in'] ?? null, $tz, 'g:i A')) ?></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_dt($row['actual_time_out'] ?? null, $tz, 'g:i A')) ?></td>
              <td class="num nowrap"><?= e(\App\Helpers\fmt_minutes(isset($row['worked_minutes']) ? (int)$row['worked_minutes'] : null)) ?></td>
              <td class="num nowrap"><?= (int)($row['late_minutes'] ?? 0) > 0 ? e(\App\Helpers\fmt_minutes((int)$row['late_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num nowrap"><?= (int)($row['undertime_minutes'] ?? 0) > 0 ? e(\App\Helpers\fmt_minutes((int)$row['undertime_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td><?= \App\Helpers\attendance_status_badge((string)($row['status'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-2">
  <div class="card-header">
    <h2>Scan events <span class="badge badge-slate"><?= number_format(count($events)) ?></span></h2>
    <div class="spacer"></div>
    <span class="text-muted text-sm">Most recent first · latest <?= (int)count($events) === 200 ? '200 shown' : 'all shown' ?></span>
  </div>
  <div class="card-body flush">
    <?php if (empty($events)): ?>
      <div class="empty-state">
        <div class="icon">🔳</div>
        <h3>No scan events this month</h3>
        <p>Individual time in, break and time out scans recorded for this employee in the selected month will appear here.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Date</th><th>Time</th><th>Event</th><th>Source</th><th>Kiosk</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($events as $ev): ?>
            <?php $evColors = ['TIME_IN' => 'green', 'BREAK_OUT' => 'amber', 'BREAK_IN' => 'blue', 'TIME_OUT' => 'indigo']; ?>
            <tr>
              <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_date($ev['work_date'], 'M j, Y')) ?></td>
              <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_dt($ev['event_at_local'] ?? null, $tz, 'g:i A')) ?></td>
              <td><span class="badge badge-<?= $evColors[$ev['event_type']] ?? 'slate' ?>"><?= e(str_replace('_', ' ', (string)$ev['event_type'])) ?></span></td>
              <td class="text-sm text-muted"><?= e(ucfirst((string)($ev['source'] ?? '—'))) ?></td>
              <td class="text-sm"><?= e($ev['kiosk_name'] ?? (($ev['source'] ?? '') === 'manual' ? 'Manual entry' : '—')) ?></td>
              <td><?= \App\Helpers\workflow_status_badge((string)($ev['status'] ?? 'valid')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
