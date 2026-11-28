<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>Organization profile</h2>
        <div class="spacer"></div>
        <?= \App\Helpers\workflow_status_badge($org['status']) ?>
      </div>
      <div class="card-body">
        <dl class="kv-list">
          <dt>Name</dt><dd><strong><?= e($org['name']) ?></strong></dd>
          <dt>Slug</dt><dd class="mono"><?= e($org['slug']) ?></dd>
          <dt>Business info</dt><dd><?= e($org['business_info'] ?? '—') ?></dd>
          <dt>Contact</dt><dd><?= e($org['contact_email'] ?? '—') ?> · <?= e($org['contact_phone'] ?? '—') ?></dd>
          <dt>Address</dt><dd><?= e(trim(($org['address'] ?? '') . ' ' . ($org['city'] ?? '')) ?: '—') ?></dd>
          <dt>Country</dt><dd><?= e($org['country']) ?></dd>
          <dt>Timezone / currency</dt><dd><?= e($org['timezone']) ?> · <?= e($org['currency']) ?></dd>
          <dt>Registered</dt><dd><?= e(\App\Helpers\fmt_dt($org['created_at'])) ?></dd>
          <?php if (!empty($org['approved_at'])): ?>
            <dt>Approved</dt><dd><?= e(\App\Helpers\fmt_dt($org['approved_at'])) ?></dd>
          <?php endif; ?>
          <?php if (!empty($org['rejection_reason'])): ?>
            <dt>Rejection reason</dt><dd><?= e($org['rejection_reason']) ?></dd>
          <?php endif; ?>
        </dl>

        <div class="form-actions">
          <?php if ($org['status'] === 'pending'): ?>
            <form method="post" action="<?= e(url('/platform/organizations/' . $org['id'] . '/approve')) ?>"><?= csrf_field() ?><button class="btn btn-success">Approve organization</button></form>
            <form method="post" action="<?= e(url('/platform/organizations/' . $org['id'] . '/reject')) ?>" data-confirm="Reject this registration?"><?= csrf_field() ?>
              <input type="hidden" name="reason" value="Registration did not meet platform requirements.">
              <button class="btn btn-danger">Reject</button>
            </form>
          <?php elseif ($org['status'] === 'active'): ?>
            <form method="post" action="<?= e(url('/platform/organizations/' . $org['id'] . '/suspend')) ?>" data-confirm="Suspend this organization? All member sessions will be terminated."><?= csrf_field() ?><button class="btn btn-warning">Suspend</button></form>
          <?php elseif ($org['status'] === 'suspended'): ?>
            <form method="post" action="<?= e(url('/platform/organizations/' . $org['id'] . '/reactivate')) ?>"><?= csrf_field() ?><button class="btn btn-success">Reactivate</button></form>
          <?php endif; ?>
          <?php if (in_array($org['status'], ['rejected', 'suspended', 'archived'], true) === false): ?>
            <form method="post" action="<?= e(url('/platform/organizations/' . $org['id'] . '/archive')) ?>" data-confirm="Archive this organization? It will be removed from active lists."><?= csrf_field() ?><button class="btn btn-secondary">Archive</button></form>
          <?php endif; ?>
        </div>
        <div class="alert alert-info mt-2" style="margin-bottom:0">
          Platform administrators can view organizational metadata but never private payroll data.
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Users &amp; members</h2></div>
      <div class="card-body flush">
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>User</th><th>Roles</th><th>Membership</th><th>Account</th></tr></thead>
            <tbody>
            <?php foreach ($members as $m): ?>
              <tr>
                <td><strong><?= e($m['user_name'] ?? '—') ?></strong><div class="text-muted text-sm"><?= e($m['email']) ?></div></td>
                <td><?= e($m['roles'] ?? 'No roles') ?></td>
                <td><?= \App\Helpers\workflow_status_badge($m['status']) ?></td>
                <td><?= \App\Helpers\workflow_status_badge($m['user_status']) ?></td>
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
      <div class="card-header"><h2>Activity snapshot</h2></div>
      <div class="card-body">
        <div class="grid-stats" style="margin-bottom:0">
          <div class="stat-card"><div class="stat-icon indigo">👥</div><div><div class="stat-value"><?= number_format($stats['employees']) ?></div><div class="stat-label">Active employees</div></div></div>
          <div class="stat-card"><div class="stat-icon violet">🏢</div><div><div class="stat-value"><?= number_format($stats['departments']) ?></div><div class="stat-label">Departments</div></div></div>
          <div class="stat-card"><div class="stat-icon blue">🔳</div><div><div class="stat-value"><?= number_format($stats['kiosks']) ?></div><div class="stat-label">Active kiosks</div></div></div>
          <div class="stat-card"><div class="stat-icon green">📅</div><div><div class="stat-value"><?= number_format($stats['events_last_7d']) ?></div><div class="stat-label">Scans (7 days)</div></div></div>
        </div>
      </div>
    </div>
  </div>
</div>
