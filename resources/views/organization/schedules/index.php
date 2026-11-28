<div class="card">
  <div class="card-header">
    <h2>Work schedules</h2>
    <div class="spacer"></div>
    <?php if ($canManage): ?><a class="btn btn-primary btn-sm" href="<?= e(url('/organization/schedules/create')) ?>">+ New schedule</a><?php endif; ?>
  </div>
  <div class="card-body flush">
    <?php if (empty($schedules)): ?>
      <div class="empty-state"><div class="icon">🕘</div><h3>No schedules yet</h3><p>Create shift templates (day, night, split) and assign them to employees.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Schedule</th><th>Type</th><th>Grace</th><th class="num">Assigned</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($schedules as $s): ?>
            <tr>
              <td><strong><?= e($s['name']) ?></strong><?php if ($s['description']): ?><div class="text-muted text-sm"><?= e($s['description']) ?></div><?php endif; ?></td>
              <td><span class="badge badge-<?= ['regular' => 'blue', 'night' => 'violet', 'rotating' => 'indigo', 'flexible' => 'green', 'split' => 'amber'][$s['schedule_type']] ?? 'slate' ?>"><?= e($s['schedule_type']) ?></span></td>
              <td class="text-muted"><?= (int)$s['grace_minutes'] ?> min</td>
              <td class="num"><?= (int)$s['assigned_count'] ?></td>
              <td><?= \App\Helpers\workflow_status_badge($s['status']) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/schedules/' . $s['id'])) ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
