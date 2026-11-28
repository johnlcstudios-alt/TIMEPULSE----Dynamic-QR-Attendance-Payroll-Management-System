<div class="card">
  <div class="card-header">
    <h2>Organizations</h2>
    <div class="spacer"></div>
    <div class="flex flex-wrap">
      <?php foreach (['all' => 'All', 'pending' => 'Pending', 'active' => 'Active', 'suspended' => 'Suspended'] as $key => $label): ?>
        <a class="btn btn-sm <?= ($status === $key || ($status === '' && $key === 'all')) ? 'btn-primary' : 'btn-secondary' ?>"
           href="<?= e(url('/platform/organizations' . ($key !== 'all' ? '?status=' . $key : ''))) ?>">
          <?= e($label) ?> (<?= (int)($counts[$key] ?? 0) ?>)
        </a>
      <?php endforeach; ?>
    </div>
    <form method="get" class="flex" style="margin-left:6px">
      <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
      <input class="form-control" type="search" name="q" placeholder="Search name / slug / email" value="<?= e($search) ?>" style="width:220px">
      <button class="btn btn-secondary btn-sm">Search</button>
    </form>
  </div>
  <div class="card-body flush">
    <?php if (empty($orgs)): ?>
      <div class="empty-state"><div class="icon">🏢</div><h3>No organizations found</h3><p>Organizations that register on the platform will appear here.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table" id="orgsTable">
          <thead><tr><th>Organization</th><th>Status</th><th class="num">Employees</th><th class="num">Members</th><th class="num">Kiosks</th><th>Timezone</th><th>Registered</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($orgs as $org): ?>
            <tr>
              <td><strong><?= e($org['name']) ?></strong><div class="text-muted text-sm mono"><?= e($org['slug']) ?></div></td>
              <td><?= \App\Helpers\workflow_status_badge($org['status']) ?></td>
              <td class="num"><?= (int)$org['employees_count'] ?></td>
              <td class="num"><?= (int)$org['members_count'] ?></td>
              <td class="num"><?= (int)$org['kiosks_count'] ?></td>
              <td class="text-muted"><?= e($org['timezone']) ?></td>
              <td class="text-muted nowrap"><?= e(\App\Helpers\fmt_date(substr($org['created_at'], 0, 10))) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/platform/organizations/' . $org['id'])) ?>">Manage</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
