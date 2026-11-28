<div class="grid-stats">
  <div class="stat-card"><div class="stat-icon indigo">🗄️</div><div><div class="stat-value"><?= e($stats['db_size']) ?></div><div class="stat-label">Database size</div></div></div>
  <div class="stat-card"><div class="stat-icon green">📅</div><div><div class="stat-value"><?= number_format($stats['total_events_today']) ?></div><div class="stat-label">Attendance scans today</div></div></div>
  <div class="stat-card"><div class="stat-icon violet">🧾</div><div><div class="stat-value"><?= number_format($stats['payslips_generated']) ?></div><div class="stat-label">Payslips generated</div></div></div>
  <div class="stat-card"><div class="stat-icon <?= $stats['outbox_queued'] > 0 ? 'amber' : 'green' ?>">✉️</div><div><div class="stat-value"><?= number_format($stats['outbox_queued']) ?></div><div class="stat-label">Emails queued (SMTP off)</div></div></div>
  <div class="stat-card"><div class="stat-icon red">⚠️</div><div><div class="stat-value"><?= number_format($stats['outbox_failed']) ?></div><div class="stat-label">Emails failed</div></div></div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-header"><h2>Recent system logs</h2></div>
    <div class="card-body flush">
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Level</th><th>Message</th><th>When</th></tr></thead>
          <tbody>
          <?php foreach ($logs as $log): ?>
            <tr>
              <td><?= \App\Helpers\workflow_status_badge($log['level'] === 'security' ? 'valid' : $log['level']) ?></td>
              <td style="max-width:520px"><?= e($log['message']) ?></td>
              <td class="text-muted nowrap text-sm"><?= e(\App\Helpers\fmt_dt($log['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($logs)): ?><tr><td colspan="3" class="text-muted" style="text-align:center">No log entries</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="card">
    <div class="card-header"><h2>Environment</h2></div>
    <div class="card-body">
      <dl class="kv-list">
        <dt>PHP version</dt><dd><?= e($stats['php_version']) ?></dd>
        <dt>Database</dt><dd class="mono"><?= e($stats['db_version']) ?></dd>
        <dt>App environment</dt><dd><?= e(env('APP_ENV', 'local')) ?></dd>
        <dt>Mail queue</dt><dd><?= \App\Services\Mailer::enabled() ? 'SMTP enabled' : 'SMTP disabled — emails queue in database (run <code>php bin/mail.php</code> when configured)' ?></dd>
      </dl>
    </div>
  </div>
</div>
