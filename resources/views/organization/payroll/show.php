<?php /** Payroll period detail — Vars: $period, $batch, $items, $totals, $currency, $canProcess, $canApprove, $canPublish */ ?>
<?php $status = (string)$period['status']; ?>
<?php $basePeriod = url('/organization/payroll/periods/' . $period['id']); ?>

<div class="card">
  <div class="card-header">
    <h2><?= e($period['name']) ?> <?= \App\Helpers\workflow_status_badge($status) ?></h2>
    <div class="spacer"></div>
    <?php if ($status === 'draft' && $canProcess): ?>
      <form method="post" action="<?= e($basePeriod . '/process') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-primary btn-sm">Process payroll</button>
      </form>
    <?php elseif ($status === 'for_review' && $canProcess): ?>
      <form method="post" action="<?= e($basePeriod . '/submit') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-primary btn-sm">Submit for approval</button>
      </form>
      <form method="post" action="<?= e($basePeriod . '/process') ?>" data-confirm="Reprocess this payroll? Draft items are recomputed from the latest data and any manual review so far is discarded.">
        <?= csrf_field() ?>
        <button class="btn btn-secondary btn-sm">Reprocess</button>
      </form>
    <?php elseif ($status === 'for_approval' && $canApprove): ?>
      <form method="post" action="<?= e($basePeriod . '/approve') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-success btn-sm">Approve</button>
      </form>
    <?php elseif ($status === 'approved' && $canApprove): ?>
      <form method="post" action="<?= e($basePeriod . '/lock') ?>" data-confirm="Locking makes this payroll immutable and applies loan installments.">
        <?= csrf_field() ?>
        <button class="btn btn-warning btn-sm">Lock</button>
      </form>
    <?php elseif ($status === 'locked' && $canPublish): ?>
      <form method="post" action="<?= e($basePeriod . '/publish') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-success btn-sm">Publish payslips</button>
      </form>
    <?php endif; ?>
    <?php if (in_array($status, ['draft', 'processing', 'for_review', 'for_approval'], true) && $canProcess): ?>
      <form method="post" action="<?= e($basePeriod . '/cancel') ?>" class="flex" data-confirm="Cancel this payroll period? This cannot be undone.">
        <?= csrf_field() ?>
        <input class="form-control" name="reason" maxlength="255" placeholder="Reason (optional)" style="width:170px">
        <button class="btn btn-danger btn-sm">Cancel payroll</button>
      </form>
    <?php endif; ?>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/payroll/periods')) ?>">← All periods</a>
  </div>
  <div class="card-body">
    <dl class="kv-list">
      <dt>Range</dt><dd><?= e(\App\Helpers\fmt_date($period['start_date'], 'D, M j, Y')) ?> – <?= e(\App\Helpers\fmt_date($period['end_date'], 'D, M j, Y')) ?></dd>
      <dt>Pay date</dt><dd><?= e(\App\Helpers\fmt_date($period['pay_date'] ?? null)) ?></dd>
      <dt>Cutoff type</dt><dd><?= e(str_replace('_', ' ', (string)$period['cutoff_type'])) ?></dd>
      <?php if ($batch !== null): ?><dt>Batch</dt><dd class="mono"><?= e($batch['batch_number']) ?> · <?= \App\Helpers\workflow_status_badge((string)$batch['status']) ?></dd><?php endif; ?>
      <?php if ($status === 'published' && $batch !== null): ?><dt>Published</dt><dd><?= e(\App\Helpers\fmt_dt($batch['published_at'] ?? null)) ?></dd><?php endif; ?>
      <?php if (!empty($period['notes'])): ?><dt>Notes</dt><dd><?= e($period['notes']) ?></dd><?php endif; ?>
    </dl>
  </div>
</div>

<?php if ($batch !== null): ?>
<div class="grid-stats mt-2">
  <div class="stat-card"><div class="stat-icon indigo">👥</div><div><div class="stat-value"><?= number_format((int)$batch['employees_count']) ?></div><div class="stat-label">Employees</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">↗</div><div><div class="stat-value"><?= e(money((string)$totals['gross'], $currency)) ?></div><div class="stat-label">Gross</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">↧</div><div><div class="stat-value"><?= e(money((string)$totals['deductions'], $currency)) ?></div><div class="stat-label">Deductions</div></div></div>
  <div class="stat-card"><div class="stat-icon green">₱</div><div><div class="stat-value"><?= e(money((string)$totals['net'], $currency)) ?></div><div class="stat-label">Net pay</div></div></div>
  <div class="stat-card"><div class="stat-icon violet">⌂</div><div><div class="stat-value"><?= e(money((string)$totals['employer'], $currency)) ?></div><div class="stat-label">Employer cost</div></div></div>
</div>
<?php endif; ?>

<div class="card mt-2">
  <div class="card-header">
    <h2>Payroll items <span class="badge badge-indigo"><?= number_format(count($items)) ?></span></h2>
    <?php if ($batch !== null && (int)$batch['anomaly_count'] > 0): ?><span class="badge badge-red"><?= number_format((int)$batch['anomaly_count']) ?> flagged</span><?php endif; ?>
  </div>
  <div class="card-body flush">
    <?php if (empty($items)): ?>
      <div class="empty-state">
        <div class="icon">🧾</div>
        <h3>No payroll items yet</h3>
        <p><?= $status === 'draft' ? 'Process this period to compute pay for every active employee.' : 'Items appear here once the payroll batch is processed.' ?></p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Employee</th><th>Department</th><th class="num">Gross</th><th class="num">Deductions</th><th class="num">Net</th><th>Anomalies</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td>
                <strong><?= e(trim($it['first_name'] . ' ' . $it['last_name'])) ?></strong>
                <div class="text-muted text-sm mono"><?= e($it['employee_number']) ?></div>
              </td>
              <td class="text-sm"><?= e($it['department_name'] ?? '—') ?></td>
              <td class="num nowrap"><?= e(money((string)$it['gross_pay'], $currency)) ?></td>
              <td class="num nowrap"><?= e(money((string)$it['total_deductions'], $currency)) ?></td>
              <td class="num nowrap"><strong><?= e(money((string)$it['net_pay'], $currency)) ?></strong></td>
              <td>
                <?php if (!empty($it['anomaly_flags'])): ?>
                  <span class="badge badge-red" title="<?= e($it['anomaly_flags']) ?>"><?= e(str_replace([',', '_'], [', ', ' '], (string)$it['anomaly_flags'])) ?></span>
                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
              </td>
              <td><?= \App\Helpers\workflow_status_badge((string)$it['status']) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/payroll/items/' . $it['id'])) ?>">Detail</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
