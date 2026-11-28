<?php $currency = \App\Core\TenantContext::currency(); ?>
<div class="card">
  <div class="card-header">
    <h2>My payslips <span class="badge badge-indigo"><?= number_format(count($payslips)) ?></span></h2>
  </div>
  <div class="card-body flush">
    <?php if (empty($payslips)): ?>
      <div class="empty-state">
        <div class="icon">📄</div>
        <h3>No payslips yet</h3>
        <p>Payslips published by your organization will be available here for download.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Payslip #</th><th>Period</th><th>Pay date</th><th>Gross</th><th>Net pay</th><th>Published</th><th>Downloads</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($payslips as $ps): ?>
            <tr>
              <td class="mono"><?= e($ps['payslip_number']) ?></td>
              <td><strong><?= e($ps['period_name']) ?></strong></td>
              <td class="nowrap"><?= e(\App\Helpers\fmt_date($ps['pay_date'])) ?></td>
              <td class="num nowrap"><?= money($ps['gross_pay'], $currency) ?></td>
              <td class="num nowrap"><strong><?= money($ps['net_pay'], $currency) ?></strong></td>
              <td class="nowrap" title="<?= e(\App\Helpers\fmt_dt($ps['published_at'], \App\Core\TenantContext::timezone())) ?>"><?= e(\App\Helpers\relative_time($ps['published_at'])) ?></td>
              <td class="num"><?= (int)$ps['downloaded_count'] ?></td>
              <td class="actions">
                <a class="btn btn-secondary btn-sm" href="<?= e(url('/employee/payslips/' . $ps['id'] . '/download')) ?>">Download</a>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
