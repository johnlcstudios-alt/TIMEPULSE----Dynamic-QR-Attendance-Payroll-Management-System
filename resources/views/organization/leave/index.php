<?php /** Leave requests — Vars: $requests, $status, $counts, $canApprove, $canReview */ ?>

<div class="card">
  <div class="card-header">
    <h2>Leave requests</h2>
    <div class="spacer"></div>
    <div class="flex flex-wrap">
      <?php foreach (['pending', 'approved', 'rejected', 'cancelled'] as $tab): ?>
        <a class="btn <?= $status === $tab ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="<?= e(url('/organization/leave')) ?>?status=<?= e($tab) ?>">
          <?= e(ucfirst($tab)) ?> <span class="badge badge-<?= $status === $tab ? 'slate' : 'indigo' ?>"><?= number_format((int)($counts[$tab] ?? 0)) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card-body flush">
    <?php if (empty($requests)): ?>
      <div class="empty-state">
        <div class="icon">🌴</div>
        <h3>No <?= e($status) ?> leave requests</h3>
        <p><?= $status === 'pending' ? 'Employee leave requests awaiting a decision will appear here.' : 'No requests match this status filter — try another tab.' ?></p>
        <?php if ($status !== 'pending'): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/leave')) ?>">View pending requests</a><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th class="num">Days</th><th>Paid</th><th>Reason</th><th>Status</th><th>Decided by</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($requests as $r): ?>
            <?php $days = rtrim(rtrim((string)$r['days'], '0'), '.'); ?>
            <tr>
              <td>
                <strong><?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?></strong>
                <div class="text-muted text-sm mono"><?= e($r['employee_number']) ?></div>
              </td>
              <td><?= e($r['type_name']) ?></td>
              <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_date($r['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($r['end_date'])) ?></td>
              <td class="num"><?= e($days) ?></td>
              <td><?php if ((int)$r['is_paid'] === 1): ?><span class="badge badge-green">Paid</span><?php else: ?><span class="badge badge-slate">Unpaid</span><?php endif; ?></td>
              <td class="text-sm text-muted"><?= e($r['reason'] ?? '—') ?></td>
              <td><?= \App\Helpers\workflow_status_badge((string)$r['status']) ?></td>
              <td class="text-sm">
                <?php if (!empty($r['decided_by_name'])): ?>
                  <?= e($r['decided_by_name']) ?>
                  <div class="text-muted text-sm"><?= e(\App\Helpers\relative_time($r['decided_at'] ?? null)) ?></div>
                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
              </td>
              <td class="actions">
                <?php if ($r['status'] === 'pending' && $canApprove): ?>
                  <form method="post" action="<?= e(url('/organization/leave/requests/' . $r['id'] . '/approve')) ?>" class="flex">
                    <?= csrf_field() ?>
                    <input class="form-control" name="notes" maxlength="300" placeholder="Notes (optional)" style="width:130px">
                    <button class="btn btn-success btn-sm">Approve</button>
                  </form>
                  <form method="post" action="<?= e(url('/organization/leave/requests/' . $r['id'] . '/reject')) ?>" data-confirm="Reject this leave request? The employee will be notified with your note.">
                    <?= csrf_field() ?>
                    <input class="form-control" name="notes" maxlength="300" placeholder="Reason (optional)" style="width:130px">
                    <button class="btn btn-danger btn-sm">Reject</button>
                  </form>
                <?php endif; ?>
                <?php if (in_array($r['status'], ['pending', 'approved'], true) && $canReview): ?>
                  <form method="post" action="<?= e(url('/organization/leave/requests/' . $r['id'] . '/cancel')) ?>" data-confirm="Cancel this leave request? Any held or deducted balance days are released back to the employee.">
                    <?= csrf_field() ?>
                    <button class="btn btn-warning btn-sm">Cancel</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
