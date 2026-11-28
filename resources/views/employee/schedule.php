<?php
$dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$tz = \App\Core\TenantContext::timezone();
$daysByIndex = [];
foreach ($days as $d) {
    $daysByIndex[(int)$d['day_of_week']] = $d;
}
$holidayTypes = ['regular' => 'violet', 'special_non_working' => 'amber', 'special_working' => 'blue'];
?>
<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>My work schedule</h2>
        <div class="spacer"></div>
        <?php if ($assignment !== null): ?><span class="badge badge-indigo"><?= e(str_replace('_', ' ', $assignment['schedule_type'])) ?></span><?php endif; ?>
      </div>
      <div class="card-body flush">
        <?php if ($assignment === null): ?>
          <div class="empty-state">
            <div class="icon">📅</div>
            <h3>No schedule assigned</h3>
            <p>Your HR team has not assigned a work schedule to you yet. Please contact HR for details.</p>
          </div>
        <?php else: ?>
          <div class="card-body">
            <div class="flex mb-1" style="justify-content:space-between">
              <strong><?= e($assignment['name']) ?></strong>
              <span class="text-muted text-sm">Assigned from <?= e(\App\Helpers\fmt_date($assignment['assigned_from'])) ?></span>
            </div>
            <?php if (!empty($assignment['description'])): ?><div class="text-muted text-sm"><?= e($assignment['description']) ?></div><?php endif; ?>
          </div>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Day</th><th>Shift</th><th>Break</th><th>Status</th></tr></thead>
              <tbody>
              <?php for ($i = 0; $i <= 6; $i++): ?>
                <?php $day = $daysByIndex[$i] ?? null; ?>
                <tr>
                  <td><strong><?= e($dayNames[$i]) ?></strong></td>
                  <td class="nowrap">
                    <?php if ($day !== null && (int)$day['is_working_day'] === 1 && $day['shift_start'] !== null): ?>
                      <?= e(substr((string)$day['shift_start'], 0, 5) . ' – ' . substr((string)($day['shift_end'] ?? ''), 0, 5)) ?>
                      <?php if ($day['shift2_start'] !== null): ?>
                        <div class="text-muted text-sm">+ <?= e(substr((string)$day['shift2_start'], 0, 5) . ' – ' . substr((string)($day['shift2_end'] ?? ''), 0, 5)) ?></div>
                      <?php endif; ?>
                    <?php else: ?>
                      —
                    <?php endif; ?>
                  </td>
                  <td class="nowrap"><?= $day !== null ? (int)$day['break_minutes'] . ' min' : '—' ?></td>
                  <td><?php if ($day !== null && (int)$day['is_working_day'] === 1): ?><span class="badge badge-green">Working day</span><?php else: ?><span class="badge badge-slate">Rest day</span><?php endif; ?></td>
                </tr>
              <?php endfor; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Next 14 days</h2></div>
      <div class="card-body flush">
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Date</th><th>Day</th><th>Schedule</th></tr></thead>
            <tbody>
            <?php foreach ($upcoming as $entry): ?>
              <?php $ctx = $entry['ctx']; ?>
              <tr>
                <td class="nowrap">
                  <strong><?= e(\App\Helpers\fmt_date($entry['date'], 'M j, Y')) ?></strong>
                  <?php if ($entry['date'] === \App\Helpers\org_today($tz)): ?><span class="badge badge-indigo">Today</span><?php endif; ?>
                </td>
                <td class="text-muted text-sm"><?= e($dayNames[(int)(new \DateTime($entry['date']))->format('w')]) ?></td>
                <td>
                  <?php if ($ctx['is_holiday']): ?>
                    <span class="badge badge-violet">Holiday — <?= e($ctx['holiday_name']) ?></span>
                  <?php elseif ($ctx['is_rest_day']): ?>
                    <span class="badge badge-slate">Rest day</span>
                  <?php elseif ($ctx['is_scheduled']): ?>
                    <span class="badge badge-green"><?= e(substr((string)$ctx['scheduled_start'], 0, 5) . ' – ' . substr((string)$ctx['scheduled_end'], 0, 5)) ?></span>
                    <?php if ($ctx['is_overnight']): ?><span class="text-muted text-sm">overnight</span><?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted">No schedule</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Upcoming holidays</h2></div>
      <div class="card-body flush">
        <?php if (empty($holidays)): ?>
          <div class="empty-state">
            <div class="icon">⭐</div>
            <h3>No upcoming holidays</h3>
            <p>Holidays registered by your organization will appear here.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Date</th><th>Name</th><th>Type</th></tr></thead>
              <tbody>
              <?php foreach ($holidays as $h): ?>
                <tr>
                  <td class="nowrap"><strong><?= e(\App\Helpers\fmt_date($h['holiday_date'], 'M j, Y')) ?></strong></td>
                  <td><?= e($h['name']) ?></td>
                  <td><span class="badge badge-<?= $holidayTypes[$h['holiday_type']] ?? 'slate' ?>"><?= e(str_replace('_', ' ', $h['holiday_type'])) ?></span></td>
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
