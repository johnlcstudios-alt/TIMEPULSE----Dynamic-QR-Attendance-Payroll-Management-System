<div class="grid-stats">
  <div class="stat-card"><div class="stat-icon indigo">🏢</div><div><div class="stat-value"><?= number_format($stats['total_orgs']) ?></div><div class="stat-label">Total organizations</div></div></div>
  <div class="stat-card"><div class="stat-icon green">✅</div><div><div class="stat-value"><?= number_format($stats['active_orgs']) ?></div><div class="stat-label">Active</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏳</div><div><div class="stat-value"><?= number_format($stats['pending_orgs']) ?></div><div class="stat-label">Pending approval</div></div></div>
  <div class="stat-card"><div class="stat-icon red">🚫</div><div><div class="stat-value"><?= number_format($stats['suspended_orgs']) ?></div><div class="stat-label">Suspended</div></div></div>
  <div class="stat-card"><div class="stat-icon violet">👥</div><div><div class="stat-value"><?= number_format($stats['total_employees']) ?></div><div class="stat-label">Employees (active orgs)</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">🔳</div><div><div class="stat-value"><?= number_format($stats['registered_kiosks']) ?></div><div class="stat-label">Registered kiosks</div></div></div>
  <div class="stat-card"><div class="stat-icon green">🟢</div><div><div class="stat-value"><?= number_format($stats['active_users']) ?></div><div class="stat-label">Active users (24h)</div></div></div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-header"><h2>Organization registrations</h2><div class="spacer"></div><span class="text-muted text-sm">Last 14 days</span></div>
    <div class="card-body">
      <?php if (empty($signups)): ?>
        <div class="empty-state"><div class="icon">📉</div><h3>No registrations yet</h3><p>New organization sign-ups will appear here.</p></div>
      <?php else: ?>
        <div class="charts-box"><canvas id="signupsChart"></canvas></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><h2>Recent security events</h2></div>
    <div class="card-body flush">
      <?php if (empty($recentSecurity)): ?>
        <div class="empty-state"><div class="icon">🛡️</div><h3>No security events</h3><p>Lockouts and suspicious activity will be listed here.</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="tp-table">
            <tbody>
            <?php foreach ($recentSecurity as $ev): ?>
              <tr>
                <td>
                  <div style="font-weight:600"><?= e($ev['message']) ?></div>
                  <div class="text-muted text-sm"><?= e($ev['ip_address'] ?? '') ?> · <?= e(\App\Helpers\relative_time($ev['created_at'])) ?></div>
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

<div class="card mt-2">
  <div class="card-header"><h2>Recently registered organizations</h2><div class="spacer"></div><a class="btn btn-secondary btn-sm" href="<?= e(url('/platform/organizations')) ?>">View all</a></div>
  <div class="card-body flush">
    <div class="table-wrap">
      <table class="tp-table">
        <thead><tr><th>Organization</th><th>Status</th><th>Timezone</th><th>Registered</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($recentOrgs as $org): ?>
          <tr>
            <td><strong><?= e($org['name']) ?></strong><div class="text-muted text-sm mono"><?= e($org['slug']) ?></div></td>
            <td><?= \App\Helpers\workflow_status_badge($org['status']) ?></td>
            <td class="text-muted"><?= e($org['timezone']) ?></td>
            <td class="text-muted nowrap"><?= e(\App\Helpers\relative_time($org['created_at'])) ?></td>
            <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/platform/organizations/' . $org['id'])) ?>">Details</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if (!empty($signups)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  TPCharts.signups('signupsChart', <?= json_encode($signups) ?>);
});
</script>
<script src="<?= e(asset('js/charts.js')) ?>"></script>
<?php endif; ?>
