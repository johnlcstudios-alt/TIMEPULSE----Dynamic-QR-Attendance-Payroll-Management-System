<?php /** Leave calendar (approved leaves per month) — Vars: $leaves, $month */ ?>
<?php
$monthTs = strtotime($month . '-01');
$prevMonth = gmdate('Y-m', strtotime('-1 month', $monthTs));
$nextMonth = gmdate('Y-m', strtotime('+1 month', $monthTs));
$monthLabel = gmdate('F Y', $monthTs);

$totalDays = 0.0;
$employees = [];
foreach ($leaves as $l) {
    $totalDays += (float)$l['days'];
    $employees[(int)$l['employee_id']] = true;
}

$grouped = [];
foreach ($leaves as $l) {
    $grouped[(int)$l['employee_id']][] = $l;
}
?>

<div class="card">
  <div class="card-header">
    <h2>Leave calendar <span class="badge badge-indigo"><?= e($monthLabel) ?></span></h2>
    <div class="spacer"></div>
    <div class="flex">
      <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/leave/calendar')) ?>?month=<?= e($prevMonth) ?>">‹ <?= e(gmdate('M Y', strtotime($prevMonth . '-01'))) ?></a>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/leave/calendar')) ?>?month=<?= e($nextMonth) ?>"><?= e(gmdate('M Y', strtotime($nextMonth . '-01'))) ?> ›</a>
    </div>
  </div>
  <div class="card-body">
    <?php if (empty($grouped)): ?>
      <div class="empty-state">
        <div class="icon">🗓️</div>
        <h3>No approved leave in <?= e($monthLabel) ?></h3>
        <p>Approved leave requests overlapping this month appear here. Pending requests show up once approved.</p>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/leave')) ?>">Review pending requests</a>
      </div>
    <?php else: ?>
      <?php $groupIndex = 0; ?>
      <?php foreach ($grouped as $empId => $empLeaves): ?>
        <?php $first = $empLeaves[0]; ?>
        <div class="<?= $groupIndex++ > 0 ? 'mt-2' : '' ?>">
          <h3 class="mb-1"><?= e(trim($first['first_name'] . ' ' . $first['last_name'])) ?> <span class="mono text-muted text-sm"><?= e($first['employee_number']) ?></span></h3>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Dates</th><th>Type</th><th class="num">Days</th><th>Paid</th></tr></thead>
              <tbody>
              <?php foreach ($empLeaves as $l): ?>
                <tr>
                  <td class="nowrap"><?= e(\App\Helpers\fmt_date($l['start_date'], 'D, M j')) ?> – <?= e(\App\Helpers\fmt_date($l['end_date'], 'D, M j')) ?></td>
                  <td><?= e($l['type_name']) ?></td>
                  <td class="num"><?= e(rtrim(rtrim((string)$l['days'], '0'), '.')) ?></td>
                  <td><?php if ((int)$l['is_paid'] === 1): ?><span class="badge badge-green">Paid</span><?php else: ?><span class="badge badge-slate">Unpaid</span><?php endif; ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<div class="grid-stats mt-2">
  <div class="stat-card"><div class="stat-icon blue">🌴</div><div><div class="stat-value"><?= number_format(count($leaves)) ?></div><div class="stat-label">Approved leave<?= count($leaves) === 1 ? '' : 's' ?> this month</div></div></div>
  <div class="stat-card"><div class="stat-icon indigo">📆</div><div><div class="stat-value"><?= e(rtrim(rtrim(number_format($totalDays, 2, '.', ''), '0'), '.')) ?></div><div class="stat-label">Total leave days in month</div></div></div>
  <div class="stat-card"><div class="stat-icon violet">👥</div><div><div class="stat-value"><?= number_format(count($employees)) ?></div><div class="stat-label">Employee<?= count($employees) === 1 ? '' : 's' ?> on leave</div></div></div>
</div>
