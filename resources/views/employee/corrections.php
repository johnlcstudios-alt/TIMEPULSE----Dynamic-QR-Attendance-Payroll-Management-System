<?php
$tz = \App\Core\TenantContext::timezone();
$recentDayValues = [];
foreach ($recentDays as $rd) {
    $recentDayValues[] = is_array($rd) ? (string)$rd['work_date'] : (string)$rd;
}
$typeLabels = [
    'missing_time_out' => 'Missing time out',
    'wrong_time' => 'Wrong time',
    'add_event' => 'Add missing event',
    'void_event' => 'Void an event',
    'other' => 'Other',
];
$eventLabels = ['TIME_IN' => 'Time in', 'BREAK_OUT' => 'Break out', 'BREAK_IN' => 'Break in', 'TIME_OUT' => 'Time out'];
?>
<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header"><h2>Request a correction</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/employee/corrections')) ?>">
          <?= csrf_field() ?>
          <div class="form-group">
            <label>Work date *</label>
            <?php if (!empty($recentDayValues)): ?>
              <select class="form-control" name="work_date" required>
                <?php foreach ($recentDayValues as $wd): ?>
                  <option value="<?= e($wd) ?>"><?= e(\App\Helpers\fmt_date($wd, 'D, M j, Y')) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="hint">Your 14 most recent attendance days are listed. Use a correction request for older dates via HR.</div>
            <?php else: ?>
              <input class="form-control" type="date" name="work_date" required max="<?= e(\App\Helpers\org_today($tz)) ?>">
              <div class="hint">Corrections cannot target future dates.</div>
            <?php endif; ?>
          </div>
          <div class="form-group">
            <label>Correction type *</label>
            <select class="form-control" name="request_type" required>
              <option value="missing_time_out">Missing time out</option>
              <option value="wrong_time">Wrong time</option>
              <option value="add_event">Add missing event</option>
              <option value="void_event">Void an event</option>
              <option value="overtime">Overtime authorization (recorded extra minutes)</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>Proposed time</label>
              <input class="form-control" type="time" name="proposed_time">
              <div class="hint">Leave blank if not applicable.</div>
            </div>
            <div class="form-group">
              <label>Event affected</label>
              <select class="form-control" name="proposed_event_type">
                <option value="">— Not applicable —</option>
                <option value="TIME_IN">Time in</option>
                <option value="BREAK_OUT">Break out</option>
                <option value="BREAK_IN">Break in</option>
                <option value="TIME_OUT">Time out</option>
              </select>
            </div>
          </div>
          <div class="form-group">
            <label>Reason *</label>
            <textarea class="form-control" name="reason" required maxlength="500" placeholder="Explain what happened and what should be corrected (max 500 chars)"><?= e(old('reason')) ?></textarea>
          </div>
          <div class="form-actions">
            <button class="btn btn-primary" type="submit">Submit for review</button>
          </div>
          <div class="hint text-muted text-sm mt-1">Correction requests are reviewed by HR or the organization owner before any attendance record is changed.</div>
        </form>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header">
        <h2>My requests <span class="badge badge-indigo"><?= number_format(count($requests)) ?></span></h2>
      </div>
      <div class="card-body flush">
        <?php if (empty($requests)): ?>
          <div class="empty-state">
            <div class="icon">📝</div>
            <h3>No correction requests</h3>
            <p>If a QR scan was missed or recorded incorrectly, submit a correction request using the form.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Work date</th><th>Request</th><th>Status</th><th>Review</th></tr></thead>
              <tbody>
              <?php foreach ($requests as $req): ?>
                <tr>
                  <td class="nowrap"><strong><?= e(\App\Helpers\fmt_date($req['work_date'], 'M j, Y')) ?></strong></td>
                  <td>
                    <strong><?= e($typeLabels[$req['request_type']] ?? str_replace('_', ' ', $req['request_type'])) ?></strong>
                    <?php if (!empty($req['orig_event_type'])): ?>
                      <div class="text-muted text-sm">Original: <?= e($eventLabels[$req['orig_event_type']] ?? $req['orig_event_type']) ?><?= $req['orig_time'] ? ' at ' . e(\App\Helpers\fmt_dt($req['orig_time'], $tz, 'g:i A')) : '' ?></div>
                    <?php endif; ?>
                    <?php if ($req['proposed_time'] !== null || !empty($req['proposed_event_type'])): ?>
                      <div class="text-muted text-sm">Proposed: <?= !empty($req['proposed_event_type']) ? e($eventLabels[$req['proposed_event_type']] ?? $req['proposed_event_type']) : '' ?><?= $req['proposed_time'] !== null ? ' at ' . e(\App\Helpers\fmt_dt($req['proposed_time'], $tz, 'g:i A')) : '' ?></div>
                    <?php endif; ?>
                    <div class="text-muted text-sm"><?= e(mb_substr($req['reason'], 0, 120)) ?><?= mb_strlen($req['reason']) > 120 ? '…' : '' ?></div>
                  </td>
                  <td><?= \App\Helpers\workflow_status_badge($req['status']) ?></td>
                  <td class="text-sm text-muted">
                    <?php if (!empty($req['review_notes'])): ?>
                      <?= e(mb_substr($req['review_notes'], 0, 160)) ?><?= mb_strlen($req['review_notes']) > 160 ? '…' : '' ?>
                    <?php else: ?>
                      —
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
</div>
