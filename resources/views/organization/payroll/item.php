<?php /** Payroll item detail — Vars: $item, $earnings, $deductions, $snapshot, $currency */ ?>
<?php
$snapRuleSet = $snapshot['rule_set'] ?? [];
$snapTimesheet = $snapshot['timesheet'] ?? [];
$snapProfile = $snapshot['compensation_profile'] ?? [];
$snapRates = $snapshot['rates_applied'] ?? [];
$employeeDeductions = array_values(array_filter($deductions, fn($d) => ($d['share'] ?? 'employee') === 'employee'));
$employerContributions = array_values(array_filter($deductions, fn($d) => ($d['share'] ?? '') === 'employer'));
?>

<div class="card">
  <div class="card-header">
    <h2>
      <?= e(trim($item['first_name'] . ' ' . $item['last_name'])) ?>
      <span class="badge badge-indigo mono"><?= e($item['employee_number']) ?></span>
      <?= \App\Helpers\workflow_status_badge((string)$item['status']) ?>
    </h2>
    <div class="spacer"></div>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('/organization/payroll/periods/' . $item['period_id'])) ?>">← <?= e($item['period_name']) ?></a>
  </div>
  <div class="card-body">
    <dl class="kv-list">
      <dt>Period</dt><dd><?= e($item['period_name']) ?> · <?= e(\App\Helpers\fmt_date($item['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($item['end_date'])) ?></dd>
      <dt>Pay date</dt><dd><?= e(\App\Helpers\fmt_date($item['pay_date'] ?? null)) ?></dd>
      <dt>Batch</dt><dd class="mono"><?= e($item['batch_number']) ?></dd>
      <dt>Computed at</dt><dd><?= e(\App\Helpers\fmt_dt($item['computed_at'] ?? null)) ?></dd>
      <?php if (!empty($item['anomaly_flags'])): ?>
        <dt>Anomalies</dt><dd><span class="badge badge-red"><?= e(str_replace([',', '_'], [', ', ' '], (string)$item['anomaly_flags'])) ?></span></dd>
      <?php endif; ?>
    </dl>
  </div>
</div>

<div class="grid-stats mt-2">
  <div class="stat-card"><div class="stat-icon blue">↗</div><div><div class="stat-value"><?= e(money((string)$item['gross_pay'], $currency)) ?></div><div class="stat-label">Gross pay</div></div></div>
  <div class="stat-card"><div class="stat-icon amber">↧</div><div><div class="stat-value"><?= e(money((string)$item['total_deductions'], $currency)) ?></div><div class="stat-label">Total deductions</div></div></div>
  <div class="stat-card"><div class="stat-icon green">₱</div><div><div class="stat-value"><?= e(money((string)$item['net_pay'], $currency)) ?></div><div class="stat-label">Net pay</div></div></div>
  <div class="stat-card"><div class="stat-icon violet">⌂</div><div><div class="stat-value"><?= e(money((string)$item['employer_total'], $currency)) ?></div><div class="stat-label">Employer cost</div></div></div>
</div>

<div class="two-col mt-2">
  <div>
    <div class="card">
      <div class="card-header"><h2>Earnings</h2></div>
      <div class="card-body flush">
        <?php if (empty($earnings)): ?>
          <div class="empty-state"><div class="icon">↗</div><h3>No earning lines</h3><p>This item has no stored earning lines.</p></div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Code</th><th>Earning</th><th class="num">Amount</th></tr></thead>
              <tbody>
              <?php foreach ($earnings as $line): ?>
                <tr>
                  <td class="mono text-sm"><?= e($line['code']) ?></td>
                  <td>
                    <?= e($line['name']) ?>
                    <?php if ($line['basis_minutes'] !== null): ?><div class="text-muted text-sm"><?= e(\App\Helpers\fmt_minutes((int)$line['basis_minutes'])) ?></div><?php endif; ?>
                    <?php if ($line['rate'] !== null): ?><div class="text-muted text-sm">rate <?= e(money((string)$line['rate'], $currency)) ?>/hr</div><?php endif; ?>
                  </td>
                  <td class="num nowrap"><strong><?= e(money((string)$line['amount'], $currency)) ?></strong></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
              <tfoot><tr><td colspan="2" class="num"><strong>Total gross</strong></td><td class="num nowrap"><strong><?= e(money((string)$item['gross_pay'], $currency)) ?></strong></td></tr></tfoot>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Employee deductions</h2></div>
      <div class="card-body flush">
        <?php if (empty($employeeDeductions)): ?>
          <div class="empty-state"><div class="icon">↧</div><h3>No employee deductions</h3><p>Nothing was deducted from this employee for the period.</p></div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Code</th><th>Deduction</th><th class="num">Amount</th></tr></thead>
              <tbody>
              <?php foreach ($employeeDeductions as $line): ?>
                <tr>
                  <td class="mono text-sm"><?= e($line['code']) ?></td>
                  <td><?= e($line['name']) ?></td>
                  <td class="num nowrap"><strong><?= e(money((string)$line['amount'], $currency)) ?></strong></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card mt-2">
      <div class="card-header"><h2>Employer contributions</h2></div>
      <div class="card-body flush">
        <?php if (empty($employerContributions)): ?>
          <div class="empty-state"><div class="icon">⌂</div><h3>No employer contributions</h3><p>No employer-share lines were recorded for this item.</p></div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Code</th><th>Contribution</th><th class="num">Cost</th></tr></thead>
              <tbody>
              <?php foreach ($employerContributions as $line): ?>
                <tr>
                  <td class="mono text-sm"><?= e($line['code']) ?></td>
                  <td><?= e($line['name']) ?></td>
                  <td class="num nowrap"><strong><?= e(money((string)$line['amount'], $currency)) ?></strong></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
              <tfoot><tr><td colspan="2" class="num"><strong>Total employer cost</strong></td><td class="num nowrap"><strong><?= e(money((string)$item['employer_total'], $currency)) ?></strong></td></tr></tfoot>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="card mt-2">
  <div class="card-header"><h2>Calculation snapshot</h2><div class="spacer"></div><span class="text-muted text-sm">Immutable — stored at computation time</span></div>
  <div class="card-body">
    <dl class="kv-list">
      <dt>Rule set</dt><dd>v<?= (int)($snapRuleSet['version'] ?? 0) ?> — <?= e($snapRuleSet['name'] ?? '—') ?></dd>
      <dt>Timesheet version</dt><dd>v<?= (int)($snapTimesheet['version'] ?? 0) ?> · <?= e(str_replace('_', ' ', (string)($snapTimesheet['status'] ?? '—'))) ?></dd>
      <dt>Salary type</dt><dd><?= e(str_replace('_', ' ', (string)($snapProfile['salary_type'] ?? '—'))) ?></dd>
      <dt>Monthly rate</dt><dd><?= isset($snapProfile['monthly_rate']) ? e(money((string)$snapProfile['monthly_rate'], $currency)) : '—' ?></dd>
      <dt>Derived rates</dt><dd>
        Daily <?= isset($snapProfile['daily_rate_derived']) ? e(money((string)$snapProfile['daily_rate_derived'], $currency)) : '—' ?>
        · Hourly <?= isset($snapProfile['hourly_rate_derived']) ? e(money((string)$snapProfile['hourly_rate_derived'], $currency)) : '—' ?>
        (<?= e((string)($snapProfile['daily_hours'] ?? '—')) ?> h/day, divisor <?= e((string)($snapProfile['basic_monthly_divisor'] ?? '—')) ?>)
      </dd>
      <dt>Rates applied</dt><dd>
        OT ×<?= e((string)($snapRates['ot_multiplier'] ?? '—')) ?>
        · ND ×<?= e((string)($snapRates['nd_rate'] ?? '—')) ?>
        · Regular holiday +<?= e((string)($snapRates['holiday_regular_extra'] ?? '—')) ?>
        · Special holiday +<?= e((string)($snapRates['holiday_special_extra'] ?? '—')) ?>
        · Rest day +<?= e((string)($snapRates['rest_day_extra'] ?? '—')) ?>
      </dd>
    </dl>
  </div>
</div>
