<?php $tz = \App\Core\TenantContext::timezone(); ?>
<div class="qr-layout">
  <div>
    <div class="card qr-display-card">
      <div class="flex" style="justify-content:center; gap:14px">
        <span class="avatar-circle"><?= e(strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1))) ?></span>
        <div style="text-align:left">
          <strong><?= e($employee['first_name'] . ' ' . $employee['last_name']) ?></strong>
          <div class="text-muted text-sm mono"><?= e($employee['employee_number']) ?></div>
          <div class="text-muted text-sm"><?= e($org['name'] ?? '') ?></div>
        </div>
      </div>

      <div class="qr-frame" id="qrFrame">
        <div id="qrPlaceholder">
          <div class="loading-block"><span class="spinner"></span><div class="mt-1 text-sm">Generating credential…</div></div>
        </div>
        <div id="qrSvgHost" style="display:none"></div>
      </div>

      <div class="qr-countdown" id="qrCountdown">—</div>
      <div class="qr-progress"><div id="qrProgressBar" style="width:100%"></div></div>
      <div class="qr-meta" id="qrMeta" data-ttl="<?= (int)$ttl ?>">
        Credential refreshes every <?= (int)$refresh ?>s · valid <?= (int)$ttl ?>s · single use
      </div>
      <div class="text-sm text-muted" id="qrStatusText" style="margin-top:6px">Preparing…</div>
      <div id="qrActions" style="display:none; margin-top:14px">
        <button class="btn btn-primary" onclick="document.getElementById('qrActions').style.display='none'; window.dispatchEvent(new Event('tp-qr-reissue'))">Generate now</button>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Today's attendance status</h2><div class="spacer"></div><span class="text-muted text-sm"><?= e(\App\Helpers\fmt_date($today, 'l, M j, Y')) ?></span></div>
      <div class="card-body">
        <?php if ($todayRow === null): ?>
          <p class="text-muted">No attendance record for today yet. Scan your QR at a kiosk to time in.</p>
        <?php else: ?>
          <dl class="kv-list">
            <dt>Status</dt><dd><?= \App\Helpers\attendance_status_badge($todayRow['status']) ?></dd>
            <dt>Time in</dt><dd><?= $todayRow['actual_time_in'] ? e(\App\Helpers\fmt_dt($todayRow['actual_time_in'], $tz, 'g:i A')) : '—' ?></dd>
            <dt>Time out</dt><dd><?= $todayRow['actual_time_out'] ? e(\App\Helpers\fmt_dt($todayRow['actual_time_out'], $tz, 'g:i A')) : '—' ?></dd>
            <dt>Worked</dt><dd><?= e(\App\Helpers\fmt_minutes((int)$todayRow['worked_minutes'])) ?></dd>
            <?php if ((int)$todayRow['late_minutes'] > 0): ?><dt>Late</dt><dd><span class="badge badge-amber"><?= (int)$todayRow['late_minutes'] ?> min</span></dd><?php endif; ?>
          </dl>
        <?php endif; ?>

        <h3 class="mt-2" style="font-size:13px">Today's events</h3>
        <?php if (empty($todayEvents)): ?>
          <p class="text-muted text-sm">No events recorded yet.</p>
        <?php else: ?>
          <ul class="timeline">
            <?php foreach ($todayEvents as $ev): ?>
              <li>
                <span class="t-time"><?= e(\App\Helpers\fmt_dt($ev['event_at_local'], $tz, 'g:i A')) ?></span>
                <span><strong><?= e(str_replace('_', ' ', $ev['event_type'])) ?></strong> <span class="text-muted text-sm">· <?= e($ev['source'] === 'qr' ? 'QR scan' : $ev['source']) ?></span></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Schedule today</h2></div>
      <div class="card-body">
        <?php if ($schedule['is_holiday']): ?>
          <span class="badge badge-violet">Holiday — <?= e($schedule['holiday_name']) ?></span>
        <?php elseif ($schedule['is_rest_day']): ?>
          <span class="badge badge-slate">Rest day</span>
        <?php elseif ($schedule['is_scheduled']): ?>
          <strong><?= e(substr($schedule['scheduled_start'], 0, 5) . ' – ' . substr($schedule['scheduled_end'], 0, 5)) ?></strong>
          <span class="text-muted text-sm">· <?= (int)$schedule['break_minutes'] ?> min break<?= $schedule['is_overnight'] ? ' · overnight shift' : '' ?></span>
        <?php else: ?>
          <span class="text-muted">No schedule assigned.</span>
        <?php endif; ?>
        <div class="alert alert-info mt-2" style="margin-bottom:0">
          Scan at your organization's kiosk: generate a fresh code here, show it to the camera, and the kiosk confirms each event on screen.
        </div>
      </div>
    </div>
  </div>
</div>

<script>window.TP = { baseUrl: <?= json_encode(base_url()) ?>, csrfToken: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/qr-employee.js')) ?>?v=1"></script>
