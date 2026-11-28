<?php
$balanceRows = [];
foreach ($balances as $b) {
    $carried = (float)($b['carried_over_days'] ?? $b['carried_over'] ?? 0);
    $balanceRows[] = [
        'row' => $b,
        'available' => (float)$b['entitled_days'] + $carried + (float)$b['granted_days'] + (float)$b['adjusted_days']
            - (float)$b['used_days'] - (float)$b['pending_days'],
    ];
}
?>
<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header"><h2>Request leave</h2></div>
      <div class="card-body">
        <?php if (empty($leaveTypes)): ?>
          <div class="empty-state"><div class="icon">🌴</div><h3>No leave types available</h3><p>Your organization has not configured any active leave types yet.</p></div>
        <?php else: ?>
          <form method="post" action="<?= e(url('/employee/leave/request')) ?>">
            <?= csrf_field() ?>
            <div class="form-group">
              <label>Leave type *</label>
              <select class="form-control" name="leave_type_id" required>
                <option value="">Select leave type…</option>
                <?php foreach ($leaveTypes as $lt): ?>
                  <option value="<?= (int)$lt['id'] ?>"><?= e($lt['name']) ?><?= (int)$lt['is_paid'] !== 1 ? ' (unpaid)' : '' ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Start date *</label>
                <input class="form-control" type="date" name="start_date" required value="<?= e(old('start_date', \App\Helpers\org_today(\App\Core\TenantContext::timezone()))) ?>">
              </div>
              <div class="form-group">
                <label>End date *</label>
                <input class="form-control" type="date" name="end_date" required value="<?= e(old('end_date')) ?>">
              </div>
            </div>
            <div class="form-group">
              <label>Reason</label>
              <textarea class="form-control" name="reason" maxlength="500" placeholder="Briefly explain the reason for your leave (optional, max 500 chars)"><?= e(old('reason')) ?></textarea>
            </div>
            <div class="form-actions">
              <button class="btn btn-primary" type="submit">Submit request</button>
            </div>
            <div class="hint text-muted text-sm mt-1">Requests are filed for future working days only and are sent to HR for approval.</div>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2>My leave requests <span class="badge badge-indigo"><?= number_format(count($requests)) ?></span></h2>
      </div>
      <div class="card-body flush">
        <?php if (empty($requests)): ?>
          <div class="empty-state">
            <div class="icon">🌴</div>
            <h3>No leave requests yet</h3>
            <p>Submit a request using the form above and it will appear here with its approval status.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Status</th><th>Decision</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($requests as $req): ?>
                <tr>
                  <td>
                    <strong><?= e($req['type_name']) ?></strong>
                    <?php if ((int)$req['is_paid'] !== 1): ?><div class="text-muted text-sm">Unpaid</div><?php endif; ?>
                  </td>
                  <td class="nowrap"><?= e(\App\Helpers\fmt_date($req['start_date'])) ?> – <?= e(\App\Helpers\fmt_date($req['end_date'])) ?></td>
                  <td class="num"><?= e(number_format((float)$req['days'], 1)) ?></td>
                  <td><?= \App\Helpers\workflow_status_badge($req['status']) ?></td>
                  <td class="text-sm text-muted">
                    <?php if (!empty($req['decision_notes'])): ?>
                      <?= e($req['decision_notes']) ?>
                      <?php if ($req['decided_at']): ?><div><?= e(\App\Helpers\fmt_dt($req['decided_at'], \App\Core\TenantContext::timezone(), 'M j, Y')) ?></div><?php endif; ?>
                    <?php else: ?>
                      —
                    <?php endif; ?>
                  </td>
                  <td class="actions">
                    <?php if (in_array($req['status'], ['pending', 'approved'], true)): ?>
                      <form method="post" action="<?= e(url('/employee/leave/' . $req['id'] . '/cancel')) ?>" data-confirm="Cancel this leave request? This cannot be undone.">
                        <?= csrf_field() ?>
                        <button class="btn btn-danger btn-sm" type="submit">Cancel</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Leave balances</h2><div class="spacer"></div><span class="text-muted text-sm"><?= e((string)date('Y')) ?></span></div>
      <div class="card-body">
        <?php if (empty($balanceRows)): ?>
          <div class="empty-state">
            <div class="icon">🌴</div>
            <h3>No leave balances</h3>
            <p>Leave entitlements for the current year will appear here once configured by HR.</p>
          </div>
        <?php else: ?>
          <?php foreach ($balanceRows as $br): ?>
            <?php $b = $br['row']; ?>
            <div style="padding:10px 0; border-bottom:1px dashed var(--tp-slate-200)">
              <div class="flex" style="justify-content:space-between">
                <strong><?= e($b['type_name']) ?></strong>
                <span class="badge badge-<?= $br['available'] > 0 ? 'green' : 'red' ?>"><?= number_format($br['available'], 1) ?> days left</span>
              </div>
              <div class="text-muted text-sm mt-1">
                Entitled <?= number_format((float)$b['entitled_days'], 1) ?> · Carried <?= number_format((float)($b['carried_over_days'] ?? $b['carried_over'] ?? 0), 1) ?> · Granted <?= number_format((float)$b['granted_days'], 1) ?> · Adjusted <?= number_format((float)$b['adjusted_days'], 1) ?>
              </div>
              <div class="text-muted text-sm">Used <?= number_format((float)$b['used_days'], 1) ?> · Pending <?= number_format((float)$b['pending_days'], 1) ?></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
