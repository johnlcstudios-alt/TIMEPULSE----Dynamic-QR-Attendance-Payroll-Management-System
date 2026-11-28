<form method="post" action="<?= e(url('/organization/schedules')) ?>">
  <?= csrf_field() ?>
  <div class="card" style="max-width:820px">
    <div class="card-header"><h2>Schedule details</h2></div>
    <div class="card-body">
      <div class="form-row">
        <div class="form-group"><label>Name *</label><input class="form-control" name="name" required maxlength="150" placeholder="e.g. Standard Day Shift"></div>
        <div class="form-group"><label>Type *</label>
          <select class="form-control" name="schedule_type">
            <option value="regular">Regular day</option>
            <option value="night">Night (overnight)</option>
            <option value="rotating">Rotating</option>
            <option value="flexible">Flexible</option>
            <option value="split">Split shift</option>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group"><label>Late grace (minutes)</label><input class="form-control" type="number" name="grace_minutes" value="5" min="0" max="120"></div>
        <div class="form-group"><label>Undertime grace (minutes)</label><input class="form-control" type="number" name="undertime_grace_minutes" value="5" min="0" max="120"></div>
        <div class="form-group"><label>Description</label><input class="form-control" name="description" maxlength="255"></div>
      </div>

      <h3 class="mt-2" style="font-size:14px">Weekly pattern</h3>
      <div class="table-wrap">
        <table class="tp-table">
          <thead><tr><th>Day</th><th>Working</th><th>Start</th><th>End</th><th>Break (min)</th></tr></thead>
          <tbody>
          <?php foreach ($dayNames as $i => $name): ?>
            <tr>
              <td><strong><?= e($name) ?></strong></td>
              <td><input type="checkbox" class="day-check" data-day="<?= $i ?>" name="working_<?= $i ?>" <?= ($i >= 1 && $i <= 5) ? 'checked' : '' ?>></td>
              <td><input class="form-control day-input" type="time" name="start_<?= $i ?>" value="08:00" <?= ($i >= 1 && $i <= 5) ? '' : 'disabled' ?> style="width:120px"></td>
              <td><input class="form-control day-input" type="time" name="end_<?= $i ?>" value="17:00" <?= ($i >= 1 && $i <= 5) ? '' : 'disabled' ?> style="width:120px"></td>
              <td><input class="form-control day-input" type="number" name="break_<?= $i ?>" value="60" min="0" <?= ($i >= 1 && $i <= 5) ? '' : 'disabled' ?> style="width:100px"></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="hint mt-1">Overnight shifts (end time before start time, e.g. 22:00 → 06:00) are supported and handled automatically.</div>
    </div>
    <div class="card-footer" style="padding:14px 20px; border-top:1px solid var(--tp-border)">
      <div class="form-actions" style="margin-top:0">
        <button class="btn btn-primary">Create schedule</button>
        <a class="btn btn-secondary" href="<?= e(url('/organization/schedules')) ?>">Cancel</a>
      </div>
    </div>
  </div>
</form>
<script>
document.querySelectorAll('.day-check').forEach(function (cb) {
  cb.addEventListener('change', function () {
    var day = cb.getAttribute('data-day');
    document.querySelectorAll('.day-input[name$="_' + day + '"]').forEach(function (i) { i.disabled = !cb.checked; });
  });
});
</script>
