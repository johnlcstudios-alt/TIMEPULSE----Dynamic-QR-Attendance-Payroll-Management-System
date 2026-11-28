<?php /** Payroll periods — Vars: $periods, $timesheetPeriods, $canManage, $canProcess, $canApprove, $canPublish */ ?>
<?php $currency = \App\Core\TenantContext::currency(); ?>

<div class="card">
  <div class="card-header">
    <h2>Payroll periods <span class="badge badge-indigo"><?= number_format(count($periods)) ?></span></h2>
    <div class="spacer"></div>
    <?php if ($canManage): ?>
      <button class="btn btn-primary btn-sm" onclick="tpOpenModal('newPayrollPeriodModal')">+ New payroll period</button>
    <?php endif; ?>
  </div>
  <div class="card-body flush">
    <?php if (empty($periods)): ?>
      <div class="empty-state">
        <div class="icon">💰</div>
        <h3>No payroll periods yet</h3>
        <p>Create a payroll period (optionally linked to an approved timesheet period), then process it to compute pay for every employee.</p>
        <?php if ($canManage): ?><button class="btn btn-primary" onclick="tpOpenModal('newPayrollPeriodModal')">Create the first period</button><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Period</th><th>Range</th><th>Pay date</th><th class="num">Items</th><th class="num">Net total</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($periods as $p): ?>
            <tr>
              <td><strong><?= e($p['name']) ?></strong></td>
              <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_date($p['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($p['end_date'])) ?></td>
              <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_date($p['pay_date'] ?? null)) ?></td>
              <td class="num"><?= number_format((int)$p['items_count']) ?></td>
              <td class="num nowrap"><?= e(money((string)$p['net_total'], $currency)) ?></td>
              <td><?= \App\Helpers\workflow_status_badge((string)$p['status']) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/payroll/periods/' . $p['id'])) ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canManage): ?>
<div class="modal-overlay" id="newPayrollPeriodModal">
  <div class="modal">
    <div class="modal-header"><h3>New payroll period</h3><button class="close" data-close-modal>&times;</button></div>
    <form method="post" action="<?= e(url('/organization/payroll/periods')) ?>">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-group">
          <label>Period name *</label>
          <input class="form-control" name="name" required maxlength="150" placeholder="e.g. Payroll — December 2025, 1st Half">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Start date *</label>
            <input class="form-control" type="date" name="start_date" required>
          </div>
          <div class="form-group">
            <label>End date *</label>
            <input class="form-control" type="date" name="end_date" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Pay date</label>
            <input class="form-control" type="date" name="pay_date">
          </div>
          <div class="form-group">
            <label>Cutoff type *</label>
            <select class="form-control" name="cutoff_type" required>
              <option value="semi_monthly">Semi-monthly</option>
              <option value="monthly">Monthly</option>
              <option value="weekly">Weekly</option>
              <option value="bi_weekly">Bi-weekly</option>
              <option value="custom">Custom</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label>Linked timesheet period (optional)</label>
          <select class="form-control" name="timesheet_period_id">
            <option value="">None — process without timesheets</option>
            <?php foreach ($timesheetPeriods as $tp): ?>
              <option value="<?= (int)$tp['id'] ?>"><?= e($tp['name']) ?> · <?= e(\App\Helpers\fmt_date($tp['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($tp['end_date'])) ?> (<?= e(str_replace('_', ' ', (string)$tp['status'])) ?>)</option>
            <?php endforeach; ?>
          </select>
          <div class="hint">Processing against a linked timesheet period requires it to be approved and to match this payroll range.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button class="btn btn-primary">Create period</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
