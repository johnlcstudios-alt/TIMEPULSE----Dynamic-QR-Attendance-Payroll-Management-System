<?php
/** @var array|null $employee */
$isEdit = $employee !== null;
$action = $isEdit ? url('/organization/employees/' . $employee['id']) : url('/organization/employees');
$val = fn(string $key, $default = '') => e(old($key, $isEdit ? ($employee[$key] ?? $default) : $default));
$empVal = fn(string $key, $default = '') => e(old($key, $isEdit ? ($employment[$key] ?? $default) : $default));
?>
<form method="post" action="<?= e($action) ?>">
  <?= csrf_field() ?>
  <div class="two-col" style="grid-template-columns: 1fr 340px">
    <div>
      <div class="card">
        <div class="card-header"><h2>Personal information</h2></div>
        <div class="card-body">
          <div class="form-row">
            <div class="form-group"><label>Employee number *</label>
              <input class="form-control" name="employee_number" value="<?= $val('employee_number', $nextEmployeeNumber ?? '') ?>" required maxlength="50">
            </div>
            <div class="form-group"><label>Start date *</label>
              <input class="form-control" type="date" name="start_date" value="<?= $empVal('start_date', gmdate('Y-m-d')) ?>" <?= $isEdit ? 'readonly' : 'required' ?>>
              <?php if ($isEdit): ?><div class="hint">Employment start date is managed via employment records to preserve history.</div><?php endif; ?>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>First name *</label><input class="form-control" name="first_name" value="<?= $val('first_name') ?>" required maxlength="100"></div>
            <div class="form-group"><label>Middle name</label><input class="form-control" name="middle_name" value="<?= $val('middle_name') ?>" maxlength="100"></div>
            <div class="form-group"><label>Last name *</label><input class="form-control" name="last_name" value="<?= $val('last_name') ?>" required maxlength="100"></div>
            <div class="form-group"><label>Suffix</label><input class="form-control" name="suffix" value="<?= $val('suffix') ?>" maxlength="20" placeholder="Jr, III…"></div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Email</label><input class="form-control" type="email" name="email" value="<?= $val('email') ?>" maxlength="190"></div>
            <div class="form-group"><label>Contact number</label><input class="form-control" name="contact_number" value="<?= $val('contact_number') ?>" maxlength="50"></div>
          </div>
          <div class="form-group"><label>Address</label><input class="form-control" name="address" value="<?= $val('address') ?>" maxlength="255"></div>
          <div class="form-row">
            <div class="form-group"><label>Date of birth</label><input class="form-control" type="date" name="date_of_birth" value="<?= $val('date_of_birth') ?>"></div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Emergency contact name</label><input class="form-control" name="emergency_contact_name" value="<?= $val('emergency_contact_name') ?>" maxlength="150"></div>
            <div class="form-group"><label>Emergency contact number</label><input class="form-control" name="emergency_contact_number" value="<?= $val('emergency_contact_number') ?>" maxlength="50"></div>
          </div>
        </div>
      </div>

      <?php if (!$isEdit): ?>
      <div class="card">
        <div class="card-header"><h2>Employment & compensation</h2></div>
        <div class="card-body">
          <div class="form-row">
            <div class="form-group"><label>Department *</label>
              <select class="form-control" name="department_id" required>
                <option value="">Select department…</option>
                <?php foreach ($departments as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group"><label>Position *</label>
              <select class="form-control" name="position_id" required>
                <option value="">Select position…</option>
                <?php foreach ($positions as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Work location</label>
              <select class="form-control" name="location_id">
                <option value="">Not specified</option>
                <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"><?= e($l['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group"><label>Employment type *</label>
              <select class="form-control" name="employment_type" required>
                <?php foreach (['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'probationary' => 'Probationary', 'casual' => 'Casual', 'project_based' => 'Project-based', 'seasonal' => 'Seasonal'] as $k => $label): ?>
                  <option value="<?= e($k) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-group"><label>Work schedule *</label>
            <select class="form-control" name="schedule_id" required>
              <option value="">Select schedule…</option>
              <?php foreach ($schedules as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <hr style="border:none;border-top:1px solid var(--tp-slate-200);margin:18px 0">
          <div class="form-row">
            <div class="form-group"><label>Salary type *</label>
              <select class="form-control" name="salary_type" id="salaryType" required>
                <option value="monthly">Monthly</option>
                <option value="daily">Daily</option>
                <option value="hourly">Hourly</option>
              </select>
            </div>
            <div class="form-group"><label>Monthly rate</label><input class="form-control" type="number" step="0.01" min="0" name="monthly_rate" value="<?= e(old('monthly_rate', '0')) ?>"></div>
            <div class="form-group"><label>Daily rate</label><input class="form-control" type="number" step="0.01" min="0" name="daily_rate" value="<?= e(old('daily_rate', '0')) ?>"></div>
          </div>
          <div class="form-row">
            <div class="form-group"><label>Hourly rate</label><input class="form-control" type="number" step="0.0001" min="0" name="hourly_rate" value="<?= e(old('hourly_rate', '0')) ?>"></div>
            <div class="form-group"><label>Daily hours</label><input class="form-control" type="number" step="0.5" min="1" name="daily_hours" value="<?= e(old('daily_hours', '8')) ?>"></div>
            <div class="form-group"><label>Rate effective from</label><input class="form-control" type="date" name="effective_from" value="<?= e(old('effective_from', gmdate('Y-m-d'))) ?>"></div>
          </div>
          <div class="hint">Only the field matching the salary type is used; the others are kept for reference. Hourly rate should be daily rate ÷ daily hours.</div>
        </div>
      </div>
      <?php endif; ?>

      <div class="form-actions">
        <button class="btn btn-primary btn-lg"><?= $isEdit ? 'Save changes' : 'Register employee' ?></button>
        <a class="btn btn-secondary" href="<?= e(url($isEdit ? '/organization/employees/' . $employee['id'] : '/organization/employees')) ?>">Cancel</a>
      </div>
    </div>

    <div>
      <div class="card">
        <div class="card-header"><h3>Guidance</h3></div>
        <div class="card-body text-sm text-muted">
          <p><strong>Employee numbers</strong> must be unique within your organization and cannot be reused after archiving.</p>
          <p><strong>Compensation</strong> uses effective-dated profiles — updating a rate later preserves the value used for historical payroll.</p>
          <p><strong>Portal access</strong> is granted separately after registration from the employee profile page.</p>
        </div>
      </div>
    </div>
  </div>
</form>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var sel = document.getElementById('salaryType');
  if (!sel) return;
  function sync() {
    var v = sel.value;
    document.querySelectorAll('input[name=monthly_rate]').forEach(function (i) { i.disabled = v !== 'monthly'; });
    document.querySelectorAll('input[name=daily_rate]').forEach(function (i) { i.disabled = v !== 'daily'; });
    document.querySelectorAll('input[name=hourly_rate]').forEach(function (i) { i.disabled = v !== 'hourly'; });
  }
  sel.addEventListener('change', sync); sync();
});
</script>
