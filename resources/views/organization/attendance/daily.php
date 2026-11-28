<?php $tz = \App\Core\TenantContext::timezone(); ?>
<?php $statusSpec = [
    'PRESENT'    => ['✅', 'green', 'Present'],
    'LATE'       => ['⏰', 'amber', 'Late'],
    'ABSENT'     => ['🚫', 'red', 'Absent'],
    'ON_LEAVE'   => ['🌴', 'blue', 'On leave'],
    'INCOMPLETE' => ['⚠️', 'amber', 'Incomplete'],
    'FOR_REVIEW' => ['📝', 'indigo', 'For review'],
    'HOLIDAY'    => ['🎉', 'violet', 'Holiday'],
    'REST_DAY'   => ['🛌', 'slate', 'Rest day'],
]; ?>

<div class="grid-stats">
  <?php foreach ($statusSpec as $key => [$icon, $color, $label]): ?>
    <div class="stat-card"><div class="stat-icon <?= $color ?>"><?= $icon ?></div><div><div class="stat-value"><?= number_format((int)($counts[$key] ?? 0)) ?></div><div class="stat-label"><?= $label ?></div></div></div>
  <?php endforeach; ?>
</div>

<div class="card mt-2">
  <div class="card-header">
    <h2>Daily attendance <span class="badge badge-indigo"><?= e(\App\Helpers\fmt_date($date, 'D, M j, Y')) ?></span></h2>
    <div class="spacer"></div>
    <form method="get" class="flex flex-wrap">
      <input class="form-control" type="date" name="date" value="<?= e($date) ?>" style="width:150px">
      <select class="form-control" name="department" style="width:170px">
        <option value="0">All departments</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= $deptId === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="form-control" name="status" style="width:140px">
        <option value="">All statuses</option>
        <?php foreach (array_keys($statusSpec) as $s): ?>
          <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $s)) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary btn-sm">Filter</button>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/attendance')) ?>">Reset</a>
    </form>
    <?php if ($canManage): ?>
      <button class="btn btn-primary btn-sm" onclick="tpOpenModal('manualEventModal')">+ Manual entry</button>
    <?php endif; ?>
  </div>
  <div class="card-body flush">
    <?php if (empty($rows)): ?>
      <div class="empty-state">
        <div class="icon">📅</div>
        <h3>No attendance records for this date</h3>
        <p><?= $deptId > 0 || $status !== '' ? 'No records match the current filters. Try a different date, department or status.' : 'Attendance is computed once employees scan their QR codes or records are processed for this work date.' ?></p>
        <?php if ($deptId > 0 || $status !== ''): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/attendance')) ?>">Clear filters</a><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Employee</th><th>Department / position</th><th>Schedule</th><th>Time in</th><th>Time out</th><th class="num">Worked</th><th class="num">Late</th><th class="num">Undertime</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $row): ?>
            <?php
              $sched = null;
              if (!empty($row['scheduled_start']) && !empty($row['scheduled_end'])) {
                  $sched = substr((string)$row['scheduled_start'], 0, 5) . ' – ' . substr((string)$row['scheduled_end'], 0, 5);
              }
            ?>
            <tr>
              <td>
                <a href="<?= e(url('/organization/attendance/employee/' . $row['employee_id'])) ?>"><strong><?= e(trim($row['first_name'] . ' ' . $row['last_name'])) ?></strong></a>
                <div class="text-muted text-sm mono"><?= e($row['employee_number']) ?></div>
              </td>
              <td><?= e($row['department_name'] ?? '—') ?><div class="text-muted text-sm"><?= e($row['position_name'] ?? '—') ?></div></td>
              <td class="nowrap text-sm"><?= $sched !== null ? e($sched) : '<span class="text-muted">—</span>' ?></td>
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

<?php if ($canManage): ?>
<div class="modal-overlay" id="manualEventModal">
  <div class="modal">
    <div class="modal-header"><h3>Manual attendance event</h3><button class="close" data-close-modal>&times;</button></div>
    <form method="post" action="<?= e(url('/organization/attendance/manual-event')) ?>">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-group">
          <label>Employee</label>
          <select class="form-control" name="employee_id" required>
            <?php if (empty($rows)): ?>
              <option value="">No employees have attendance rows for this date</option>
            <?php else: ?>
              <?php $seenEmployees = []; ?>
              <?php foreach ($rows as $row): ?>
                <?php if (isset($seenEmployees[$row['employee_id']])) { continue; } $seenEmployees[$row['employee_id']] = true; ?>
                <option value="<?= (int)$row['employee_id'] ?>"><?= e(trim($row['first_name'] . ' ' . $row['last_name'])) ?> (<?= e($row['employee_number']) ?>)</option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </div>
        <input type="hidden" name="work_date" value="<?= e($date) ?>">
        <div class="form-row">
          <div class="form-group">
            <label>Event type</label>
            <select class="form-control" name="event_type" required>
              <option value="TIME_IN">Time in</option>
              <option value="BREAK_OUT">Break out</option>
              <option value="BREAK_IN">Break in</option>
              <option value="TIME_OUT">Time out</option>
            </select>
          </div>
          <div class="form-group">
            <label>Event time</label>
            <input class="form-control" type="time" name="event_time" required>
          </div>
        </div>
        <div class="form-group">
          <label>Reason</label>
          <input class="form-control" name="reason" required maxlength="300" placeholder="Why is this manual entry needed?">
          <div class="hint">Entries are validated against the attendance state machine; invalid transitions are rejected and the work day is recomputed afterwards.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button class="btn btn-primary">Record event</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
