<div class="card">
  <div class="card-header">
    <h2>Notifications</h2>
    <div class="spacer"></div>
    <form method="post" action="<?= e(url('/notifications/read-all')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-secondary btn-sm">Mark all as read</button>
    </form>
  </div>
  <div class="card-body flush">
    <?php if (empty($notifications)): ?>
      <div class="empty-state">
        <div class="icon">🔔</div>
        <h3>No notifications</h3>
        <p>You will see attendance, leave, timesheet and payroll updates here.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Notification</th><th>When</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($notifications as $n): ?>
            <tr style="<?= empty($n['is_read']) ? 'font-weight:600' : '' ?>">
              <td>
                <?= e($n['title']) ?>
                <?php if (!empty($n['body'])): ?><div class="text-muted text-sm" style="font-weight:400"><?= e($n['body']) ?></div><?php endif; ?>
              </td>
              <td class="nowrap text-muted"><?= e(\App\Helpers\relative_time($n['created_at'])) ?></td>
              <td>
                <?php if (empty($n['is_read'])): ?><span class="badge badge-indigo">Unread</span>
                <?php else: ?><span class="badge badge-slate">Read</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
