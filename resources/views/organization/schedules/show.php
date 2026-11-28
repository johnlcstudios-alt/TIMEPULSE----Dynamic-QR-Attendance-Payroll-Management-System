<div class="two-col" style="grid-template-columns: 1fr 380px">
  <div>
    <div class="card">
      <div class="card-header">
        <h2><?= e($schedule['name']) ?></h2>
        <div class="spacer"></div>
        <?= \App\Helpers\workflow_status_badge($schedule['status']) ?>
        <?php if ($canManage): ?>
          <form method="post" action="<?= e(url('/organization/schedules/' . $schedule['id'] . '/archive')) ?>" data-confirm="<?= $schedule['status'] === 'active' ? 'Archive this schedule? Current assignments will be detached.' : 'Re-activate this schedule?' ?>">
            <?= csrf_field() ?><button class="btn btn-secondary btn-sm"><?= $schedule['status'] === 'active' ? 'Archive' : 'Re-activate' ?></button>
          </form>
        <?php endif; ?>
      </div>
      <div class="card-body flush">
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Day</th><th>Shift window</th><th class="num">Break</th><th>Overnight</th></tr></thead>
            <tbody>
            <?php foreach ($days as $d): ?>
              <tr>
                <td><strong><?= e($dayNames[(int)$d['day_of_week']]) ?></strong></td>
                <td><?= $d['is_working_day'] ? e(substr($d['shift_start'], 0, 5) . ' – ' . substr($d['shift_end'], 0, 5)) : '<span class="text-muted">Rest day</span>' ?></td>
                <td class="num"><?= (int)$d['break_minutes'] ?> min</td>
                <td><?= $d['is_working_day'] && strtotime($d['shift_end']) <= strtotime($d['shift_start']) ? '<span class="badge badge-violet">Yes</span>' : '—' ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Assigned employees <span class="badge badge-indigo"><?= count($assignments) ?></span></h2></div>
      <div class="card-body flush">
        <?php if (empty($assignments)): ?>
          <div class="empty-state"><div class="icon">👥</div><h3>No employees assigned</h3><p>Assign this schedule to employees from the panel on the right.</p></div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Employee</th><th>Department</th><th>Effective</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($assignments as $a): ?>
                <tr>
                  <td><strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong><div class="text-muted text-sm mono"><?= e($a['employee_number']) ?></div></td>
                  <td class="text-sm text-muted"><?= e($a['department_name'] ?? '—') ?></td>
                  <td class="text-sm"><?= e(\App\Helpers\fmt_date($a['effective_from'])) ?></td>
                  <td class="actions">
                    <?php if ($canManage): ?>
                      <form method="post" action="<?= e(url('/organization/schedules/' . $schedule['id'] . '/unassign')) ?>" data-confirm="Remove this assignment?">
                        <?= csrf_field() ?><input type="hidden" name="assignment_id" value="<?= (int)$a['id'] ?>">
                        <button class="btn btn-secondary btn-sm">Remove</button>
                      </form>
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
  </div>

  <?php if ($canManage && $schedule['status'] === 'active'): ?>
    <div class="card">
      <div class="card-header"><h3>Assign employee</h3></div>
      <div class="card-body">
        <?php if (empty($eligibleEmployees)): ?>
          <p class="text-muted text-sm">All active employees already have a current schedule assignment.</p>
        <?php else: ?>
          <form method="post" action="<?= e(url('/organization/schedules/' . $schedule['id'] . '/assign')) ?>">
            <?= csrf_field() ?>
            <div class="form-group"><label>Employee</label>
              <select class="form-control" name="employee_id" required>
                <option value="">Select employee…</option>
                <?php foreach ($eligibleEmployees as $e2): ?>
                  <option value="<?= (int)$e2['id'] ?>"><?= e($e2['last_name'] . ', ' . $e2['first_name'] . ' (' . $e2['employee_number'] . ')') ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group"><label>Effective from</label><input class="form-control" type="date" name="effective_from" value="<?= e(gmdate('Y-m-d')) ?>" required></div>
            <button class="btn btn-primary btn-block">Assign schedule</button>
          </form>
        <?php endif; ?>
        <div class="alert alert-info mt-2" style="margin-bottom:0">
          Schedule changes are effective-dated: previously computed attendance and finalized timesheets are never altered.
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
