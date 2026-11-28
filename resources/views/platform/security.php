<div class="two-col">
  <div class="card">
    <div class="card-header"><h2>Security events</h2></div>
    <div class="card-body flush">
      <?php if (empty($events)): ?>
        <div class="empty-state"><div class="icon">🛡️</div><h3>No security events</h3><p>Account lockouts and suspicious activity will appear here.</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Event</th><th>IP</th><th>When</th></tr></thead>
            <tbody>
            <?php foreach ($events as $ev): ?>
              <tr>
                <td style="font-weight:600"><?= e($ev['message']) ?>
                  <?php $ctx = json_decode($ev['context'] ?? '', true); ?>
                  <?php if (!empty($ctx['user_id'])): ?><div class="text-muted text-sm">user #<?= (int)$ctx['user_id'] ?></div><?php endif; ?>
                </td>
                <td class="mono text-sm"><?= e($ev['ip_address'] ?? '—') ?></td>
                <td class="text-muted text-sm nowrap"><?= e(\App\Helpers\fmt_dt($ev['created_at'])) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><h2>Recent login attempts</h2></div>
    <div class="card-body flush">
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Email</th><th>IP</th><th>Result</th><th>When</th></tr></thead>
          <tbody>
          <?php foreach ($loginAttempts as $la): ?>
            <tr>
              <td class="text-sm"><?= e($la['email']) ?><?= $la['user_name'] ? ' <span class="text-muted">(' . e($la['user_name']) . ')</span>' : '' ?></td>
              <td class="mono text-sm"><?= e($la['ip_address']) ?></td>
              <td><?= (int)$la['success'] === 1 ? '<span class="badge badge-green">Success</span>' : '<span class="badge badge-red">Failed' . ($la['reason'] ? ' · ' . e($la['reason']) : '') . '</span>' ?></td>
              <td class="text-muted text-sm nowrap"><?= e(\App\Helpers\fmt_dt($la['attempted_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
