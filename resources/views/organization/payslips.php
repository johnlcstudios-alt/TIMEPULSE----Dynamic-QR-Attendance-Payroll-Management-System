<?php /** Published payslips (organization) — Vars: $payslips, $currency */ ?>

<div class="card">
  <div class="card-header">
    <h2>Payslips <span class="badge badge-indigo"><?= number_format(count($payslips)) ?></span></h2>
  </div>
  <div class="card-body flush">
    <?php if (empty($payslips)): ?>
      <div class="empty-state">
        <div class="icon">🧾</div>
        <h3>No payslips published yet</h3>
        <p>Payslips are generated when a payroll batch is locked and published. Employees see them under My Payslips.</p>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/payroll/periods')) ?>">Go to payroll periods</a>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Payslip #</th><th>Employee</th><th>Period</th><th>Pay date</th><th class="num">Gross</th><th class="num">Net</th><th>Published</th><th class="num">Downloads</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($payslips as $ps): ?>
            <tr>
              <td class="mono text-sm"><?= e($ps['payslip_number']) ?></td>
              <td>
                <strong><?= e(trim($ps['first_name'] . ' ' . $ps['last_name'])) ?></strong>
                <div class="text-muted text-sm mono"><?= e($ps['employee_number']) ?></div>
              </td>
              <td>
                <?= e($ps['period_name']) ?>
                <div class="text-muted text-sm"><?= e(\App\Helpers\fmt_date($ps['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($ps['end_date'])) ?></div>
              </td>
              <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_date($ps['pay_date'] ?? null)) ?></td>
              <td class="num nowrap"><?= e(money((string)$ps['gross_pay'], $currency)) ?></td>
              <td class="num nowrap"><strong><?= e(money((string)$ps['net_pay'], $currency)) ?></strong></td>
              <td class="text-muted text-sm nowrap"><?= e(\App\Helpers\relative_time($ps['published_at'] ?? null)) ?></td>
              <td class="num"><?= number_format((int)$ps['downloaded_count']) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/payslips/' . $ps['id'] . '/download')) ?>">⬇ Download</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
