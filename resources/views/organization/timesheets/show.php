<?php /** Timesheet period detail — Vars: $period, $entries, $totals, $history, $latestVersion, $canReview, $canApprove */ ?>
<?php $tz = \App\Core\TenantContext::timezone(); ?>
<?php $periodStatus = (string)$period['status']; ?>
<?php $basePeriod = url('/organization/timesheets/periods/' . $period['id']); ?>

<div class="card">
  <div class="card-header">
    <h2><?= e($period['name']) ?> <?= \App\Helpers\workflow_status_badge($periodStatus) ?></h2>
    <div class="spacer"></div>
    <?php if ($periodStatus === 'open' && $canReview): ?>
      <form method="post" action="<?= e($basePeriod . '/generate') ?>" data-confirm="<?= !empty($period['generated_at']) ? 'Regenerate timesheets? The latest version will be recomputed from attendance; existing entries stay in history.' : 'Generate timesheets for all active employees from their attendance records?' ?>">
        <?= csrf_field() ?>
        <button class="btn btn-secondary btn-sm"><?= !empty($period['generated_at']) ? 'Regenerate' : 'Generate' ?></button>
      </form>
      <form method="post" action="<?= e($basePeriod . '/submit') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-primary btn-sm">Submit for approval</button>
      </form>
    <?php endif; ?>
    <?php if ($periodStatus === 'for_approval' && $canApprove): ?>
      <form method="post" action="<?= e($basePeriod . '/approve') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-success btn-sm">Approve</button>
      </form>
    <?php endif; ?>
    <?php if ($periodStatus === 'approved' && $canApprove): ?>
      <form method="post" action="<?= e($basePeriod . '/lock') ?>" data-confirm="Lock this period? Locked periods can no longer be changed and are ready to feed payroll.">
        <?= csrf_field() ?>
        <button class="btn btn-warning btn-sm">Lock</button>
      </form>
    <?php endif; ?>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/timesheets')) ?>">← All periods</a>
  </div>
  <div class="card-body">
    <dl class="kv-list">
      <dt>Cutoff range</dt><dd><?= e(\App\Helpers\fmt_date($period['start_date'], 'D, M j, Y')) ?> – <?= e(\App\Helpers\fmt_date($period['end_date'], 'D, M j, Y')) ?></dd>
      <dt>Cutoff type</dt><dd><?= e(str_replace('_', ' ', (string)$period['cutoff_type'])) ?></dd>
      <dt>Latest version</dt><dd>v<?= (int)$latestVersion ?></dd>
      <dt>Generated</dt><dd><?= e(\App\Helpers\fmt_dt($period['generated_at'] ?? null, $tz)) ?></dd>
      <dt>Approved</dt><dd><?= e(\App\Helpers\fmt_dt($period['approved_at'] ?? null, $tz)) ?></dd>
      <dt>Locked</dt><dd><?= e(\App\Helpers\fmt_dt($period['locked_at'] ?? null, $tz)) ?></dd>
      <?php if (!empty($period['notes'])): ?><dt>Notes</dt><dd><?= e($period['notes']) ?></dd><?php endif; ?>
    </dl>
    <?php if ($periodStatus === 'for_approval' && $canApprove): ?>
      <form method="post" action="<?= e($basePeriod . '/reject') ?>" class="flex flex-wrap mt-2">
        <?= csrf_field() ?>
        <input class="form-control" name="reason" required maxlength="255" placeholder="Rejection reason (required to return this period to open)" style="width:340px">
        <button class="btn btn-danger btn-sm">Reject &amp; return to open</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="grid-stats mt-2">
  <div class="stat-card"><div class="stat-icon indigo">⏱</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes((int)$totals['work'])) ?></div><div class="stat-label">Total worked</div></div></div>
  <div class="stat-card"><div class="stat-icon blue">⚡</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes((int)$totals['ot'])) ?></div><div class="stat-label">Approved overtime</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">⏰</div><div><div class="stat-value"><?= e(\App\Helpers\fmt_minutes((int)$totals['late'])) ?></div><div class="stat-label">Late minutes</div></div></div>
  <div class="stat-card"><div class="stat-icon <?= (int)$totals['exceptions'] > 0 ? 'red' : 'green' ?>">⚠️</div><div><div class="stat-value"><?= number_format((int)$totals['exceptions']) ?></div><div class="stat-label">Exceptions</div></div></div>
</div>

<div class="card mt-2">
  <div class="card-header"><h2>Employee entries <span class="badge badge-indigo"><?= number_format(count($entries)) ?></span></h2></div>
  <div class="card-body flush">
    <?php if (empty($entries)): ?>
      <div class="empty-state">
        <div class="icon">📋</div>
        <h3>No timesheet entries for this period</h3>
        <p><?= $periodStatus === 'open' && $canReview ? 'Generate timesheets to compute per-employee summaries from the attendance records in this range.' : 'Entries appear here once timesheets are generated for this period.' ?></p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Employee</th><th>Department</th><th class="num">Present</th><th class="num">Absent</th><th class="num">Regular</th><th class="num">OT</th><th class="num">Late</th><th class="num">ND</th><th class="num">Exceptions</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($entries as $en): ?>
            <tr>
              <td>
                <strong><?= e(trim($en['first_name'] . ' ' . $en['last_name'])) ?></strong>
                <div class="text-muted text-sm mono"><?= e($en['employee_number']) ?></div>
              </td>
              <td class="text-sm"><?= e($en['department_name'] ?? '—') ?></td>
              <td class="num"><?= number_format((int)$en['days_present']) ?></td>
              <td class="num"><?= (int)$en['days_absent'] > 0 ? '<span class="badge badge-red">' . number_format((int)$en['days_absent']) . '</span>' : '0' ?></td>
              <td class="num nowrap"><?= e(\App\Helpers\fmt_minutes((int)$en['regular_minutes'])) ?></td>
              <td class="num nowrap"><?= (int)$en['overtime_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$en['overtime_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num nowrap"><?= (int)$en['late_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$en['late_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num nowrap"><?= (int)$en['night_diff_minutes'] > 0 ? e(\App\Helpers\fmt_minutes((int)$en['night_diff_minutes'])) : '<span class="text-muted">—</span>' ?></td>
              <td class="num"><?php if ((int)$en['exception_count'] > 0): ?><span class="badge badge-amber"><?= number_format((int)$en['exception_count']) ?></span><?php else: ?><span class="text-muted">0</span><?php endif; ?></td>
              <td><?= \App\Helpers\workflow_status_badge((string)$en['status']) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/timesheets/periods/' . $period['id'] . '/entries/' . $en['id'])) ?>">View</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-2">
  <div class="card-header"><h2>Approval history</h2></div>
  <div class="card-body">
    <?php if (empty($history)): ?>
      <p class="text-muted">No approval activity yet for this period.</p>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($history as $h): ?>
          <li>
            <span class="t-time"><?= e(\App\Helpers\fmt_dt($h['acted_at'], $tz)) ?></span>
            <div>
              <strong><?= e($h['actor_name'] ?? 'System') ?></strong>
              <?= \App\Helpers\workflow_status_badge((string)$h['action']) ?>
              <?php if (!empty($h['notes'])): ?><div class="text-muted text-sm mt-1"><?= e($h['notes']) ?></div><?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
