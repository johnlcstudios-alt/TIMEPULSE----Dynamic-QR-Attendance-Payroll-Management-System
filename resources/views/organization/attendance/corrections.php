<?php $tz = \App\Core\TenantContext::timezone(); ?>
<div class="card">
  <div class="card-header">
    <h2>Correction requests <span class="badge badge-indigo"><?= number_format(count($corrections)) ?></span></h2>
    <div class="spacer"></div>
    <div class="flex flex-wrap">
      <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'applied' => 'Applied'] as $tab => $label): ?>
        <a class="btn btn-sm <?= $status === $tab ? 'btn-primary' : 'btn-secondary' ?>" href="<?= e(url('/organization/attendance/corrections?status=' . $tab)) ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card-body">
    <?php if (empty($corrections)): ?>
      <div class="empty-state">
        <div class="icon">🧾</div>
        <h3>No <?= e($status) ?> correction requests</h3>
        <p><?= $status === 'pending' ? 'When employees or supervisors ask to fix a missed scan or wrong time, the request will appear here for review.' : 'Nothing with this status yet.' ?></p>
      </div>
    <?php else: ?>
      <?php foreach ($corrections as $c): ?>
        <?php $before = !empty($c['before_snapshot']) ? json_decode((string)$c['before_snapshot'], true) : null; ?>
        <div style="padding:14px 0; border-bottom:1px dashed var(--tp-slate-200)">
          <div class="flex flex-wrap" style="justify-content:space-between; align-items:center">
            <div>
              <strong><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></strong>
              <span class="text-muted text-sm mono"><?= e($c['employee_number']) ?></span>
              <div class="text-muted text-sm mt-1">
                <?= e(ucfirst(str_replace('_', ' ', (string)$c['request_type']))) ?> ·
                Work date <strong><?= e(\App\Helpers\fmt_date($c['work_date'], 'D, M j, Y')) ?></strong>
                <?php if (!empty($c['proposed_event_type']) || !empty($c['proposed_time'])): ?>
                  · Proposed <strong><?= e(str_replace('_', ' ', (string)($c['proposed_event_type'] ?? ''))) ?></strong>
                  <?= !empty($c['proposed_time']) ? 'at ' . e(\App\Helpers\fmt_dt($c['proposed_time'], $tz, 'M j, Y g:i A')) : '' ?>
                <?php endif; ?>
              </div>
            </div>
            <?= \App\Helpers\workflow_status_badge((string)$c['status']) ?>
          </div>

          <div class="text-sm mt-1">
            <span class="text-muted">Reason:</span> <?= e((string)$c['reason']) ?>
          </div>

          <div class="text-muted text-sm mt-1">
            Requested by <?= e($c['requester_name'] ?? 'unknown user') ?> · <?= e(\App\Helpers\relative_time($c['created_at'] ?? null)) ?>
          </div>

          <?php if (!empty($c['reviewer_name']) || !empty($c['review_notes'])): ?>
            <div class="text-muted text-sm mt-1">
              <?php if (!empty($c['reviewer_name'])): ?>Reviewed by <?= e((string)$c['reviewer_name']) ?><?php endif; ?>
              <?php if (!empty($c['review_notes'])): ?><?= !empty($c['reviewer_name']) ? ' · ' : '' ?>Notes: <?= e((string)$c['review_notes']) ?><?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if (is_array($before) && $before !== []): ?>
            <div class="text-muted text-sm mono mt-1" style="max-width:560px; overflow-wrap:anywhere">Original: <?= e(json_encode($before, JSON_UNESCAPED_SLASHES)) ?></div>
          <?php endif; ?>

          <?php if ($c['status'] === 'pending'): ?>
            <div class="flex flex-wrap mt-2" style="gap:8px">
              <form method="post" action="<?= e(url('/organization/attendance/corrections/' . $c['id'] . '/approve')) ?>" class="flex flex-wrap" style="gap:6px">
                <?= csrf_field() ?>
                <?php if (($c['request_type'] ?? '') === 'overtime'): ?>
                  <input class="form-control" type="number" name="approved_minutes" min="1" max="480" placeholder="Approved OT minutes" required style="width:170px">
                <?php endif; ?>
                <input class="form-control" type="text" name="notes" maxlength="500" placeholder="Review notes (optional)" style="width:200px">
                <button class="btn btn-success btn-sm">Approve</button>
              </form>
              <form method="post" action="<?= e(url('/organization/attendance/corrections/' . $c['id'] . '/reject')) ?>" class="flex flex-wrap" style="gap:6px">
                <?= csrf_field() ?>
                <input class="form-control" type="text" name="notes" maxlength="500" placeholder="Reason for rejection (optional)" style="width:200px">
                <button class="btn btn-danger btn-sm">Reject</button>
              </form>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
