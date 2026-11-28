<?php $tz = \App\Core\TenantContext::timezone(); ?>
<div class="grid-stats">
  <div class="stat-card"><div class="stat-icon indigo">👥</div><div><div class="stat-value"><?= number_format($headcount['total']) ?></div><div class="stat-label">Total employees</div></div></div>
  <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-value"><?= number_format($attendance['present']) ?></div><div class="stat-label">Present today</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏰</div><div><div class="stat-value"><?= number_format($attendance['late']) ?></div><div class="stat-label">Late today</div></div></div>
  <div class="stat-card"><div class="stat-icon red">🚫</div><div><div class="stat-value"><?= number_format($attendance['absent']) ?></div><div class="stat-label">Absent today</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">🌴</div><div><div class="stat-value"><?= number_format($attendance['on_leave']) ?></div><div class="stat-label">On leave</div></div></div>
  <div class="stat-card"><div class="stat-icon violet">🟢</div><div><div class="stat-value"><?= number_format($attendance['clocked_in']) ?></div><div class="stat-label">Currently clocked in</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⚠️</div><div><div class="stat-value"><?= number_format($attendance['incomplete']) ?></div><div class="stat-label">Incomplete attendance</div></div></div>
  <div class="stat-card"><div class="stat-icon red">📝</div><div><div class="stat-value"><?= number_format($pendingCorrections) ?></div><div class="stat-label">Pending corrections</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">🗒️</div><div><div class="stat-value"><?= number_format($pendingLeave) ?></div><div class="stat-label">Pending leave requests</div></div></div>
</div>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header"><h2>Attendance trend</h2><div class="spacer"></div><span class="text-muted text-sm">Last 14 days</span></div>
      <div class="card-body">
        <?php if (empty($trend)): ?>
          <div class="empty-state"><div class="icon">📉</div><h3>No attendance data yet</h3><p>Once employees start scanning their QR codes, daily attendance trends will appear here.</p></div>
        <?php else: ?>
          <div class="charts-box"><canvas id="attendanceTrend"></canvas></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2>Latest attendance scans</h2>
        <div class="spacer"></div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/attendance/live')) ?>">Live view</a>
      </div>
      <div class="card-body flush">
        <?php if (empty($recentEvents)): ?>
          <div class="empty-state"><div class="icon">🔳</div><h3>No scans recorded yet</h3><p>Register a kiosk and have employees generate their QR credentials to record attendance.</p></div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Employee</th><th>Event</th><th>Time</th><th>Kiosk</th></tr></thead>
              <tbody>
              <?php foreach ($recentEvents as $ev): ?>
                <tr>
                  <td>
                    <strong><?= e($ev['first_name'] . ' ' . $ev['last_name']) ?></strong>
                    <div class="text-muted text-sm mono"><?= e($ev['employee_number']) ?></div>
                  </td>
                  <td>
                    <?php $evColors = ['TIME_IN' => 'green', 'BREAK_OUT' => 'amber', 'BREAK_IN' => 'blue', 'TIME_OUT' => 'indigo']; ?>
                    <span class="badge badge-<?= $evColors[$ev['event_type']] ?? 'slate' ?>"><?= e(str_replace('_', ' ', $ev['event_type'])) ?></span>
                    <?php if ($ev['status'] !== 'valid'): ?><?= \App\Helpers\workflow_status_badge($ev['status']) ?><?php endif; ?>
                  </td>
                  <td class="nowrap"><?= e(\App\Helpers\fmt_dt($ev['event_at_local'], $tz)) ?></td>
                  <td class="text-muted text-sm"><?= e($ev['kiosk_name'] ?? ($ev['source'] === 'manual' ? 'Manual entry' : '—')) ?></td>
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
      <div class="card-header"><h2>Latest payroll</h2></div>
      <div class="card-body">
        <?php if ($latestPayroll === null): ?>
          <div class="empty-state"><div class="icon">💼</div><h3>No payroll periods yet</h3><p>Create your first payroll period to begin processing salaries.</p></div>
        <?php else: ?>
          <div class="flex mb-1" style="justify-content:space-between">
            <strong><?= e($latestPayroll['name']) ?></strong>
            <?= \App\Helpers\workflow_status_badge($latestPayroll['status']) ?>
          </div>
          <div class="text-muted text-sm mb-2">
            <?= e(\App\Helpers\fmt_date($latestPayroll['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($latestPayroll['end_date'])) ?>
          </div>
          <?php if ($payrollTotals && (int)$payrollTotals['items'] > 0): ?>
            <dl class="kv-list">
              <dt>Employees paid</dt><dd><?= number_format((int)$payrollTotals['items']) ?></dd>
              <dt>Total gross</dt><dd><strong><?= money($payrollTotals['gross'], \App\Core\TenantContext::currency()) ?></strong></dd>
              <dt>Total net</dt><dd><strong><?= money($payrollTotals['net'], \App\Core\TenantContext::currency()) ?></strong></dd>
            </dl>
          <?php else: ?>
            <p class="text-muted text-sm">No payroll processed for this period yet.</p>
          <?php endif; ?>
          <a class="btn btn-secondary btn-sm mt-2" href="<?= e(url('/organization/payroll/periods/' . $latestPayroll['id'])) ?>">Open period</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Needs attention</h2></div>
      <div class="card-body">
        <?php $items = [
            ['openExceptions', 'Open attendance exceptions', '/organization/attendance/exceptions', 'alert'],
            ['pendingCorrections', 'Correction requests to review', '/organization/attendance/corrections', 'edit'],
            ['pendingLeave', 'Leave requests to decide', '/organization/leave', 'plane'],
        ]; ?>
        <?php foreach ($items as [$var, $label, $link, $icon]): ?>
          <div class="flex" style="justify-content:space-between; padding:9px 0; border-bottom:1px dashed var(--tp-slate-200)">
            <span><?= \App\Core\Icons::glyph($icon) ?> <?= e($label) ?></span>
            <?php if ($$var > 0): ?>
              <a class="badge badge-amber" href="<?= e(url($link)) ?>"><?= (int)$$var ?> pending →</a>
            <?php else: ?>
              <span class="badge badge-green">0</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if (!empty($announcements)): ?>
      <div class="card">
        <div class="card-header"><h2>Announcements</h2></div>
        <div class="card-body">
          <?php foreach ($announcements as $a): ?>
            <div style="padding:10px 0; border-bottom:1px dashed var(--tp-slate-200)">
              <strong><?= e($a['title']) ?></strong>
              <div class="text-muted text-sm"><?= e(mb_substr($a['body'], 0, 160)) ?><?= mb_strlen($a['body']) > 160 ? '…' : '' ?></div>
              <div class="text-muted text-sm"><?= e(\App\Helpers\relative_time($a['published_at'])) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($trend)): ?>
<script src="<?= e(asset('js/charts.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var rows = <?= json_encode($trend) ?>;
  TPCharts.line('attendanceTrend', rows.map(function (r) { return r.work_date.slice(5); }), [
    { label: 'Present', data: rows.map(function (r) { return Number(r.present); }), borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,.08)', fill: true, tension: .3, pointRadius: 3 },
    { label: 'Late', data: rows.map(function (r) { return Number(r.late); }), borderColor: '#d97706', backgroundColor: 'rgba(217,119,6,.08)', fill: true, tension: .3, pointRadius: 3 },
    { label: 'Absent', data: rows.map(function (r) { return Number(r.absent); }), borderColor: '#dc2626', backgroundColor: 'rgba(220,38,38,.08)', fill: true, tension: .3, pointRadius: 3 },
  ]);
});
</script>
<?php endif; ?>
