<?php $tz = \App\Core\TenantContext::timezone(); ?>
<meta http-equiv="refresh" content="20">

<div class="grid-stats">
  <div class="stat-card"><div class="stat-icon violet">🟢</div><div><div class="stat-value"><?= number_format((int)($counts['clocked_in'] ?? 0)) ?></div><div class="stat-label">Currently clocked in</div></div></div>
  <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-value"><?= number_format((int)($counts['present'] ?? 0)) ?></div><div class="stat-label">Present today</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏰</div><div><div class="stat-value"><?= number_format((int)($counts['late'] ?? 0)) ?></div><div class="stat-label">Late today</div></div></div>
  <div class="stat-card"><div class="stat-icon red">🚫</div><div><div class="stat-value"><?= number_format((int)($counts['absent'] ?? 0)) ?></div><div class="stat-label">Absent today</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">🌴</div><div><div class="stat-value"><?= number_format((int)($counts['on_leave'] ?? 0)) ?></div><div class="stat-label">On leave</div></div></div>
</div>

<div class="two-col mt-2">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>Currently clocked in <span class="badge badge-green"><?= number_format(count($clockedIn)) ?></span></h2>
        <div class="spacer"></div>
        <span class="text-muted text-sm">Live · refreshes every 20s</span>
      </div>
      <div class="card-body flush">
        <?php if (empty($clockedIn)): ?>
          <div class="empty-state">
            <div class="icon">🟢</div>
            <h3>Nobody is clocked in right now</h3>
            <p>Employees currently on the clock for <?= e(\App\Helpers\fmt_date($today, 'M j, Y')) ?> will appear here in real time.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Employee</th><th>Department</th><th>Time in</th><th class="num">Duration so far</th></tr></thead>
              <tbody>
              <?php foreach ($clockedIn as $row): ?>
                <tr>
                  <td>
                    <a href="<?= e(url('/organization/attendance/employee/' . $row['employee_id'])) ?>"><strong><?= e(trim($row['first_name'] . ' ' . $row['last_name'])) ?></strong></a>
                    <div class="text-muted text-sm mono"><?= e($row['employee_number']) ?></div>
                  </td>
                  <td class="text-sm"><?= e($row['department_name'] ?? '—') ?></td>
                  <td class="nowrap"><?= e(\App\Helpers\fmt_dt($row['actual_time_in'] ?? null, $tz, 'g:i A')) ?></td>
                  <td class="num nowrap"><?= e(\App\Helpers\fmt_minutes(isset($row['worked_minutes']) ? (int)$row['worked_minutes'] : null)) ?></td>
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
      <div class="card-header">
        <h2>Live scan feed</h2>
        <div class="spacer"></div>
        <span class="text-muted text-sm"><?= e(\App\Helpers\fmt_date($today, 'M j, Y')) ?></span>
      </div>
      <div class="card-body flush">
        <?php if (empty($recentEvents)): ?>
          <div class="empty-state">
            <div class="icon">🔳</div>
            <h3>No scans recorded today</h3>
            <p>QR scans from registered kiosks stream into this feed as employees clock in and out.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Time</th><th>Employee</th><th>Event</th><th>Kiosk</th></tr></thead>
              <tbody>
              <?php foreach ($recentEvents as $ev): ?>
                <?php $evColors = ['TIME_IN' => 'green', 'BREAK_OUT' => 'amber', 'BREAK_IN' => 'blue', 'TIME_OUT' => 'indigo']; ?>
                <tr>
                  <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_dt($ev['event_at_local'] ?? null, $tz, 'g:i A')) ?></td>
                  <td>
                    <strong><?= e(trim($ev['first_name'] . ' ' . $ev['last_name'])) ?></strong>
                    <div class="text-muted text-sm mono"><?= e($ev['employee_number']) ?></div>
                  </td>
                  <td>
                    <span class="badge badge-<?= $evColors[$ev['event_type']] ?? 'slate' ?>"><?= e(str_replace('_', ' ', (string)$ev['event_type'])) ?></span>
                    <?php if (($ev['status'] ?? 'valid') !== 'valid'): ?><?= \App\Helpers\workflow_status_badge((string)$ev['status']) ?><?php endif; ?>
                  </td>
                  <td class="text-muted text-sm"><?= e($ev['kiosk_name'] ?? (($ev['source'] ?? '') === 'manual' ? 'Manual entry' : '—')) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
