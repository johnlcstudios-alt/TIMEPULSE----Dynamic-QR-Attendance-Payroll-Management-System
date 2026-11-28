<?php /** Payroll register — Vars: $items, $from, $to, $currency */ ?>
<?php $sumGross = 0.0; $sumDeductions = 0.0; $sumNet = 0.0; ?>

<div class="card">
  <div class="card-header">
    <h2>Payroll register <span class="badge badge-indigo"><?= number_format(count($items)) ?> items</span></h2>
    <div class="spacer"></div>
    <form method="get" class="flex flex-wrap">
      <input class="form-control" type="date" name="from" value="<?= e($from) ?>" style="width:150px" title="Periods starting on or after this date">
      <input class="form-control" type="date" name="to" value="<?= e($to) ?>" style="width:150px" title="Periods ending on or before this date">
      <button class="btn btn-secondary btn-sm">Filter</button>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/payroll/register')) ?>">Reset</a>
    </form>
  </div>
  <div class="card-body flush">
    <?php if (empty($items)): ?>
      <div class="empty-state">
        <div class="icon">📒</div>
        <h3>No payroll items in this range</h3>
        <p><?= !empty($from) || !empty($to) ? 'No processed payroll falls between the selected dates. Adjust the filter and try again.' : 'Process a payroll period to build the register.' ?></p>
        <?php if (!empty($from) || !empty($to)): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/payroll/register')) ?>">Clear filter</a><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Period</th><th>Employee</th><th>Department</th><th class="num">Gross</th><th class="num">Deductions</th><th class="num">Net</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <?php
              $sumGross += (float)$it['gross_pay'];
              $sumDeductions += (float)$it['total_deductions'];
              $sumNet += (float)$it['net_pay'];
            ?>
            <tr>
              <td>
                <strong><?= e($it['period_name']) ?></strong>
                <div class="text-muted text-sm"><?= e(\App\Helpers\fmt_date($it['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($it['end_date'])) ?></div>
              </td>
              <td>
                <?= e(trim($it['first_name'] . ' ' . $it['last_name'])) ?>
                <div class="text-muted text-sm mono"><?= e($it['employee_number']) ?></div>
              </td>
              <td class="text-sm"><?= e($it['department_name'] ?? '—') ?></td>
              <td class="num nowrap"><?= e(money((string)$it['gross_pay'], $currency)) ?></td>
              <td class="num nowrap"><?= e(money((string)$it['total_deductions'], $currency)) ?></td>
              <td class="num nowrap"><strong><?= e(money((string)$it['net_pay'], $currency)) ?></strong></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="3" class="num"><strong>Totals (<?= number_format(count($items)) ?> items)</strong></td>
              <td class="num nowrap"><strong><?= e(money((string)number_format($sumGross, 2, '.', ''), $currency)) ?></strong></td>
              <td class="num nowrap"><strong><?= e(money((string)number_format($sumDeductions, 2, '.', ''), $currency)) ?></strong></td>
              <td class="num nowrap"><strong><?= e(money((string)number_format($sumNet, 2, '.', ''), $currency)) ?></strong></td>
            </tr>
          </tfoot>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
