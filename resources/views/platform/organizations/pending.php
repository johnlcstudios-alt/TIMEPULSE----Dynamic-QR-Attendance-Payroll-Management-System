<div class="card">
  <div class="card-header">
    <h2>Pending registrations</h2>
    <div class="spacer"></div>
    <span class="badge badge-amber"><?= count($orgs) ?> awaiting review</span>
  </div>
  <div class="card-body flush">
    <?php if (empty($orgs)): ?>
      <div class="empty-state"><div class="icon">✅</div><h3>No pending registrations</h3><p>All organization registrations have been reviewed.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Organization</th><th>Owner</th><th>Contact</th><th>Requested</th><th style="width:300px">Actions</th></tr></thead>
          <tbody>
          <?php foreach ($orgs as $org): ?>
            <tr>
              <td>
                <strong><?= e($org['name']) ?></strong>
                <div class="text-muted text-sm mono"><?= e($org['slug']) ?></div>
                <div class="text-muted text-sm"><?= e($org['address'] ?? '') ?> <?= $org['city'] ? '· ' . e($org['city']) : '' ?></div>
              </td>
              <td><?= e($org['owner_name'] ?? '—') ?><div class="text-muted text-sm"><?= e($org['owner_email'] ?? '') ?></div></td>
              <td class="text-sm"><?= e($org['contact_email'] ?? '') ?><div class="text-muted"><?= e($org['contact_phone'] ?? '') ?></div></td>
              <td class="text-muted nowrap"><?= e(\App\Helpers\fmt_dt($org['created_at'])) ?></td>
              <td>
                <div class="flex flex-wrap">
                  <form method="post" action="<?= e(url('/platform/organizations/' . $org['id'] . '/approve')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-success btn-sm">Approve</button>
                  </form>
                  <form method="post" action="<?= e(url('/platform/organizations/' . $org['id'] . '/reject')) ?>" data-confirm="Reject this registration?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="reason" value="Registration did not meet platform requirements.">
                    <button class="btn btn-danger btn-sm">Reject</button>
                  </form>
                  <a class="btn btn-secondary btn-sm" href="<?= e(url('/platform/organizations/' . $org['id'])) ?>">Details</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
