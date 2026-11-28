<?php $currency = \App\Core\TenantContext::currency(); ?>
<div class="card">
  <div class="card-header">
    <h2>My payroll <span class="badge badge-indigo"><?= number_format(count($items)) ?></span></h2>
  </div>
  <div class="card-body flush">
    <?php if (empty($items)): ?>
      <div class="empty-state">
        <div class="icon">💼</div>
        <h3>No payroll records yet</h3>
        <p>Once your organization processes payroll, your pay history per cutoff period will appear here.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Period</th><th>Dates</th><th>Gross</th><th>Deductions</th><th>Net pay</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td><strong><?= e($item['period_name']) ?></strong></td>
              <td class="nowrap">
                <?= e(\App\Helpers\fmt_date($item['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($item['end_date'])) ?>
                <div class="text-muted text-sm">Pay date: <?= e(\App\Helpers\fmt_date($item['pay_date'])) ?></div>
              </td>
              <td class="num nowrap"><?= money($item['gross_pay'], $currency) ?></td>
              <td class="num nowrap"><?= money($item['total_deductions'], $currency) ?></td>
              <td class="num nowrap"><strong><?= money($item['net_pay'], $currency) ?></strong></td>
              <td>
                <?= \App\Helpers\workflow_status_badge($item['batch_status']) ?>
                <div class="text-muted text-sm">Period: <?= e(str_replace('_', ' ', $item['period_status'])) ?></div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
