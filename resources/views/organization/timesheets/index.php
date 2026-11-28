<?php /** Timesheet periods — organization portal. Vars: $periods, $canReview, $canApprove */ ?>
<div class="card">
  <div class="card-header">
    <h2>Timesheet periods <span class="badge badge-indigo"><?= number_format(count($periods)) ?></span></h2>
    <div class="spacer"></div>
    <?php if ($canReview): ?>
      <button class="btn btn-primary btn-sm" onclick="tpOpenModal('newPeriodModal')">+ New period</button>
    <?php endif; ?>
  </div>
  <div class="card-body flush">
    <?php if (empty($periods)): ?>
      <div class="empty-state">
        <div class="icon">🗓️</div>
        <h3>No timesheet periods yet</h3>
        <p>Create a period that covers one cutoff range, then generate timesheets for your active employees from its page.</p>
        <?php if ($canReview): ?><button class="btn btn-primary" onclick="tpOpenModal('newPeriodModal')">Create the first period</button><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Period</th><th>Cutoff</th><th>Range</th><th class="num">Entries</th><th class="num">Exceptions</th><th>Status</th><th>Generated</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($periods as $p): ?>
            <tr>
              <td><strong><?= e($p['name']) ?></strong></td>
              <td class="text-sm text-muted"><?= e(str_replace('_', ' ', (string)$p['cutoff_type'])) ?></td>
              <td class="nowrap text-sm"><?= e(\App\Helpers\fmt_date($p['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($p['end_date'])) ?></td>
              <td class="num"><?= number_format((int)$p['entry_count']) ?></td>
              <td class="num"><?php if ((int)$p['exception_count'] > 0): ?><span class="badge badge-amber"><?= number_format((int)$p['exception_count']) ?></span><?php else: ?><span class="text-muted">0</span><?php endif; ?></td>
              <td><?= \App\Helpers\workflow_status_badge((string)$p['status']) ?></td>
              <td class="text-muted text-sm nowrap"><?= e(\App\Helpers\relative_time($p['generated_at'] ?? null)) ?></td>
              <td class="actions"><a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/timesheets/periods/' . $p['id'])) ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canReview): ?>
<div class="modal-overlay" id="newPeriodModal">
  <div class="modal">
    <div class="modal-header"><h3>New timesheet period</h3><button class="close" data-close-modal>&times;</button></div>
    <form method="post" action="<?= e(url('/organization/timesheets/periods')) ?>">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-group">
          <label>Period name *</label>
          <input class="form-control" name="name" required maxlength="150" placeholder="e.g. 1st Half — December 2025">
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
        <div class="form-group">
          <label>Cutoff type *</label>
          <select class="form-control" name="cutoff_type" required>
            <option value="semi_monthly">Semi-monthly</option>
            <option value="monthly">Monthly</option>
            <option value="weekly">Weekly</option>
            <option value="bi_weekly">Bi-weekly</option>
            <option value="custom">Custom</option>
          </select>
          <div class="hint">The date range must not overlap an existing period — overlapping ranges are rejected.</div>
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
