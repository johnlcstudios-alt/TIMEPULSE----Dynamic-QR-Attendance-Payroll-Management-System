<div class="two-col">
  <div class="card">
    <div class="card-header">
      <h2>Holidays <?= (int)$year ?></h2>
      <div class="spacer"></div>
      <div class="flex">
        <a class="btn btn-sm <?= $year === (int)gmdate('Y') - 1 ? 'btn-secondary' : 'btn-ghost' ?>" href="?year=<?= $year - 1 ?>">‹ <?= $year - 1 ?></a>
        <a class="btn btn-sm <?= $year === (int)gmdate('Y') ? 'btn-secondary' : 'btn-ghost' ?>" href="?year=<?= (int)gmdate('Y') ?>">This year</a>
        <a class="btn btn-sm <?= $year === (int)gmdate('Y') + 1 ? 'btn-secondary' : 'btn-ghost' ?>" href="?year=<?= $year + 1 ?>"><?= $year + 1 ?> ›</a>
      </div>
    </div>
    <div class="card-body flush">
      <?php if (empty($holidays)): ?>
        <div class="empty-state"><div class="icon">⭐</div><h3>No holidays registered</h3><p>Holiday dates are used by attendance (HOLIDAY status) and payroll (holiday pay).</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Date</th><th>Holiday</th><th>Type</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($holidays as $h): ?>
              <tr>
                <td class="nowrap"><strong><?= e(\App\Helpers\fmt_date($h['holiday_date'], 'D, M j, Y')) ?></strong></td>
                <td><?= e($h['name']) ?></td>
                <td>
                  <?php $typeLabels = ['regular' => ['Regular holiday', 'red'], 'special_non_working' => ['Special non-working', 'amber'], 'special_working' => ['Special working', 'blue']]; ?>
                  <span class="badge badge-<?= $typeLabels[$h['holiday_type']][1] ?>"><?= e($typeLabels[$h['holiday_type']][0]) ?></span>
                </td>
                <td class="actions">
                  <?php if ($canManage): ?>
                    <form method="post" action="<?= e(url('/organization/holidays/' . $h['id'] . '/delete')) ?>" data-confirm="Remove this holiday?"><?= csrf_field() ?><button class="btn btn-secondary btn-sm">Remove</button></form>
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

  <?php if ($canManage): ?>
    <div class="card">
      <div class="card-header"><h3>Add holiday</h3></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/organization/holidays')) ?>">
          <?= csrf_field() ?>
          <div class="form-group"><label>Date *</label><input class="form-control" type="date" name="holiday_date" value="<?= e($year . '-12-25') ?>" required></div>
          <div class="form-group"><label>Name *</label><input class="form-control" name="name" required maxlength="190" placeholder="e.g. Christmas Day"></div>
          <div class="form-group"><label>Type</label>
            <select class="form-control" name="holiday_type">
              <option value="regular">Regular holiday (200% for work)</option>
              <option value="special_non_working">Special non-working (130% for work)</option>
              <option value="special_working">Special working (110% for work)</option>
            </select>
          </div>
          <button class="btn btn-primary btn-block">Add holiday</button>
        </form>
        <div class="alert alert-info mt-2" style="margin-bottom:0">Pay multipliers for holiday work are configured in <a href="<?= e(url('/organization/payroll/rules')) ?>">Payroll Rules</a>. Verify against official proclamations each year.</div>
      </div>
    </div>
  <?php endif; ?>
</div>
