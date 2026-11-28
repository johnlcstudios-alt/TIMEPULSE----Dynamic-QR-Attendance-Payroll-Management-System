<div class="card">
  <div class="card-header">
    <h2>Platform audit logs</h2>
    <div class="spacer"></div>
    <form method="get" class="flex flex-wrap">
      <input class="form-control" type="search" name="action" placeholder="Action contains…" value="<?= e($filters['action']) ?>" style="width:180px">
      <select class="form-control" name="module" style="width:160px">
        <option value="">All modules</option>
        <?php foreach ($modules as $m): ?>
          <option value="<?= e($m) ?>" <?= $filters['module'] === $m ? 'selected' : '' ?>><?= e($m) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary btn-sm">Filter</button>
    </form>
  </div>
  <div class="card-body flush">
    <div class="table-wrap">
      <table class="tp-table">
        <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Module</th><th>Entity</th><th>Organization</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
          <tr>
            <td class="nowrap text-muted text-sm"><?= e(\App\Helpers\fmt_dt($log['created_at'])) ?></td>
            <td class="text-sm">
              <?php if ($log['actor_type'] === 'kiosk'): ?>
                <span class="badge badge-blue">Kiosk #<?= (int)$log['kiosk_id'] ?></span>
              <?php elseif ($log['user_id']): ?>
                <?= e($log['user_name'] ?? ('user #' . $log['user_id'])) ?>
              <?php else: ?>
                <span class="badge badge-slate"><?= e($log['actor_type']) ?></span>
              <?php endif; ?>
            </td>
            <td><span class="mono text-sm"><?= e($log['action']) ?></span></td>
            <td><span class="badge badge-slate"><?= e($log['module']) ?></span></td>
            <td class="text-sm text-muted"><?= $log['entity_type'] ? e($log['entity_type'] . ($log['entity_id'] ? ' #' . $log['entity_id'] : '')) : '—' ?></td>
            <td class="text-sm text-muted"><?= e($log['org_name'] ?? '—') ?></td>
            <td class="mono text-sm"><?= e($log['ip_address'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($logs)): ?><tr><td colspan="7"><div class="empty-state"><div class="icon">📋</div><h3>No audit entries</h3><p>Sensitive actions across the platform are recorded here.</p></div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php $pages = (int)ceil($total / $perPage); if ($pages > 1): ?>
    <div class="pagination">
      <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
        <?php $qs = http_build_query(array_filter(array_merge($_GET, ['page' => $p]), fn($v) => $v !== '' && $v !== null)); ?>
        <?php if ($p === $page): ?><span class="current"><?= $p ?></span>
        <?php else: ?><a href="?<?= e($qs) ?>"><?= $p ?></a><?php endif; ?>
      <?php endfor; ?>
      <span class="text-muted text-sm" style="margin-left:8px"><?= number_format($total) ?> entries</span>
    </div>
  <?php endif; ?>
</div>
