<?php
$tz = \App\Core\TenantContext::timezone();
$fullName = e(trim($employee['first_name'] . ' ' . ($employee['middle_name'] ? $employee['middle_name'][0] . '. ' : '') . $employee['last_name'] . ($employee['suffix'] ? ' ' . $employee['suffix'] : '')));
?>
<div class="two-col" style="grid-template-columns: 1fr 330px">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>Employee profile</h2>
        <div class="spacer"></div>
        <?= \App\Helpers\workflow_status_badge($employee['status']) ?>
        <?php if ($canManage): ?>
          <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/employees/' . $employee['id'] . '/edit')) ?>">Edit</a>
          <?php if ($employee['status'] === 'active'): ?>
            <form method="post" action="<?= e(url('/organization/employees/' . $employee['id'] . '/archive')) ?>" data-confirm="Archive this employee? Employment history and attendance are preserved.">
              <?= csrf_field() ?><button class="btn btn-danger btn-sm">Archive</button>
            </form>
          <?php else: ?>
            <form method="post" action="<?= e(url('/organization/employees/' . $employee['id'] . '/restore')) ?>"><?= csrf_field() ?><button class="btn btn-success btn-sm">Restore</button></form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <div class="flex mb-2">
          <span class="avatar-circle" style="width:54px;height:54px;font-size:20px"><?= e(strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1))) ?></span>
          <div>
            <h2 style="margin:0"><?= $fullName ?></h2>
            <div class="text-muted text-sm mono"><?= e($employee['employee_number']) ?></div>
          </div>
        </div>
        <dl class="kv-list">
          <dt>Email</dt><dd><?= e($employee['email'] ?? '—') ?></dd>
          <dt>Contact number</dt><dd><?= e($employee['contact_number'] ?? '—') ?></dd>
          <dt>Address</dt><dd><?= e($employee['address'] ?? '—') ?></dd>
          <dt>Date of birth</dt><dd><?= $employee['date_of_birth'] ? e(\App\Helpers\fmt_date($employee['date_of_birth'])) : '—' ?></dd>
          <dt>Emergency contact</dt><dd><?= e($employee['emergency_contact_name'] ?? '—') ?> <?= $employee['emergency_contact_number'] ? '· ' . e($employee['emergency_contact_number']) : '' ?></dd>
          <dt>Registered</dt><dd><?= e(\App\Helpers\fmt_dt($employee['created_at'], $tz, 'M j, Y')) ?></dd>
        </dl>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Employment</h2></div>
      <div class="card-body">
        <?php if ($employment === null): ?>
          <p class="text-muted">No employment record.</p>
        <?php else: ?>
          <dl class="kv-list">
            <dt>Department</dt><dd><?= e($employment['department_name'] ?? '—') ?></dd>
            <dt>Position</dt><dd><?= e($employment['position_name'] ?? '—') ?></dd>
            <dt>Work location</dt><dd><?= e($employment['location_name'] ?? '—') ?></dd>
            <dt>Employment type</dt><dd><?= e(str_replace('_', ' ', $employment['employment_type'])) ?></dd>
            <dt>Start date</dt><dd><?= e(\App\Helpers\fmt_date($employment['start_date'])) ?></dd>
          </dl>
          <?php if ($canManage && \App\Core\Auth::can('employment.manage')): ?>
            <details class="mt-2">
              <summary style="cursor:pointer;font-weight:600;font-size:13px">Update employment (preserves history)</summary>
              <form method="post" action="<?= e(url('/organization/employees/' . $employee['id'] . '/employment')) ?>" class="mt-2">
                <?= csrf_field() ?>
                <div class="form-row">
                  <div class="form-group"><label>Department</label>
                    <select class="form-control" name="department_id">
                      <?php foreach ($departments ?? [] as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$employment['department_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </form>
            </details>
          <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($employmentHistory) && count($employmentHistory) > 1): ?>
          <h3 class="mt-2" style="font-size:13px">Assignment history</h3>
          <ul class="timeline">
            <?php foreach ($employmentHistory as $h): ?>
              <li>
                <span class="t-time"><?= e(\App\Helpers\fmt_date($h['start_date'])) ?><?= $h['end_date'] ? ' – ' . e(\App\Helpers\fmt_date($h['end_date'])) : ' – present' ?></span>
                <span><?= e($h['position_name'] ?? '') ?> · <?= e($h['department_name'] ?? '') ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Compensation</h2></div>
      <div class="card-body">
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Effective</th><th>Type</th><th class="num">Monthly</th><th class="num">Daily</th><th class="num">Hourly</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($compensation as $cp): ?>
              <tr>
                <td><?= e(\App\Helpers\fmt_date($cp['effective_from'])) ?><?= $cp['effective_to'] ? ' – ' . e(\App\Helpers\fmt_date($cp['effective_to'])) : '' ?></td>
                <td><?= e(ucfirst($cp['salary_type'])) ?></td>
                <td class="num"><?= money($cp['monthly_rate']) ?></td>
                <td class="num"><?= money($cp['daily_rate']) ?></td>
                <td class="num"><?= money($cp['hourly_rate']) ?></td>
                <td><?= $cp['is_current'] ? '<span class="badge badge-green">Current</span>' : '<span class="badge badge-slate">Historical</span>' ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($compensation)): ?><tr><td colspan="6" class="text-muted" style="text-align:center">No compensation profile configured.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>

        <?php if ($canManage && \App\Core\Auth::can('compensation.manage') && $employee['status'] === 'active'): ?>
          <details class="mt-2">
            <summary style="cursor:pointer;font-weight:600;font-size:13px">Update compensation profile</summary>
            <form method="post" action="<?= e(url('/organization/employees/' . $employee['id'] . '/compensation')) ?>" class="mt-2">
              <?= csrf_field() ?>
              <div class="form-row">
                <div class="form-group"><label>Salary type</label>
                  <select class="form-control" name="salary_type">
                    <option value="monthly">Monthly</option><option value="daily">Daily</option><option value="hourly">Hourly</option>
                  </select>
                </div>
                <div class="form-group"><label>Monthly rate</label><input class="form-control" type="number" step="0.01" min="0" name="monthly_rate" value="0"></div>
                <div class="form-group"><label>Daily rate</label><input class="form-control" type="number" step="0.01" min="0" name="daily_rate" value="0"></div>
              </div>
              <div class="form-row">
                <div class="form-group"><label>Hourly rate</label><input class="form-control" type="number" step="0.0001" min="0" name="hourly_rate" value="0"></div>
                <div class="form-group"><label>Daily hours</label><input class="form-control" type="number" step="0.5" min="1" name="daily_hours" value="8"></div>
                <div class="form-group"><label>Effective from</label><input class="form-control" type="date" name="effective_from" value="<?= e(gmdate('Y-m-d')) ?>"></div>
              </div>
              <div class="form-actions"><button class="btn btn-primary btn-sm">Save compensation</button></div>
            </form>
          </details>
        <?php endif; ?>

        <h3 class="mt-2" style="font-size:13px">Recurring components</h3>
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Component</th><th>Type</th><th class="num">Amount</th><th>Taxable</th></tr></thead>
            <tbody>
            <?php foreach ($components as $c): ?>
              <tr>
                <td><?= e($c['name']) ?></td>
                <td class="text-sm text-muted"><?= e(str_replace('_', ' ', $c['component_type'])) ?></td>
                <td class="num"><?= money($c['amount']) ?></td>
                <td><?= (int)$c['is_taxable'] === 1 ? 'Yes' : 'No' ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($components)): ?><tr><td colspan="4" class="text-muted" style="text-align:center">No recurring components.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>

        <?php if ($canManage && \App\Core\Auth::can('compensation.manage') && $employee['status'] === 'active'): ?>
          <details class="mt-2">
            <summary style="cursor:pointer;font-weight:600;font-size:13px">Add component (allowance / bonus / deduction)</summary>
            <form method="post" action="<?= e(url('/organization/employees/' . $employee['id'] . '/components')) ?>" class="mt-2">
              <?= csrf_field() ?>
              <div class="form-row">
                <div class="form-group"><label>Type</label>
                  <select class="form-control" name="component_type">
                    <option value="allowance">Allowance</option><option value="bonus">Bonus</option>
                    <option value="other_earning">Other earning</option><option value="recurring_deduction">Recurring deduction</option>
                  </select>
                </div>
                <div class="form-group"><label>Name</label><input class="form-control" name="name" required maxlength="150"></div>
                <div class="form-group"><label>Amount</label><input class="form-control" type="number" step="0.01" min="0" name="amount" required></div>
              </div>
              <div class="form-row">
                <div class="form-group"><label>Effective from</label><input class="form-control" type="date" name="effective_from" value="<?= e(gmdate('Y-m-d')) ?>"></div>
                <div class="form-group"><label class="form-check" style="margin-top:26px"><input type="checkbox" name="is_taxable" value="1"> Taxable</label></div>
              </div>
              <div class="form-actions"><button class="btn btn-primary btn-sm">Add component</button></div>
            </form>
          </details>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2>Recent attendance</h2>
        <div class="spacer"></div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/organization/attendance/employee/' . $employee['id'])) ?>">Full history</a>
      </div>
      <div class="card-body flush">
        <div class="table-wrap">
          <table class="tp-table">
            <thead><tr><th>Date</th><th>Time in</th><th>Time out</th><th class="num">Worked</th><th class="num">Late</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($recentAttendance as $da): ?>
              <tr>
                <td><?= e(\App\Helpers\fmt_date($da['work_date'], 'D, M j')) ?></td>
                <td class="nowrap"><?= $da['actual_time_in'] ? e(\App\Helpers\fmt_dt($da['actual_time_in'], $tz, 'g:i A')) : '—' ?></td>
                <td class="nowrap"><?= $da['actual_time_out'] ? e(\App\Helpers\fmt_dt($da['actual_time_out'], $tz, 'g:i A')) : '—' ?></td>
                <td class="num"><?= e(\App\Helpers\fmt_minutes((int)$da['worked_minutes'])) ?></td>
                <td class="num"><?= (int)$da['late_minutes'] > 0 ? e((string)$da['late_minutes']) . 'm' : '—' ?></td>
                <td><?= \App\Helpers\attendance_status_badge($da['status']) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($recentAttendance)): ?><tr><td colspan="6" class="text-muted" style="text-align:center">No attendance recorded yet.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h2>Work schedule</h2></div>
      <div class="card-body">
        <?php if ($schedule === null): ?>
          <p class="text-muted">No schedule assigned.</p>
        <?php else: ?>
          <div class="mb-1"><strong><?= e($schedule['name']) ?></strong> <span class="text-muted text-sm">· since <?= e(\App\Helpers\fmt_date($schedule['effective_from'])) ?></span></div>
          <table class="tp-table">
            <thead><tr><th>Day</th><th>Shift</th><th>Break</th></tr></thead>
            <tbody>
            <?php foreach ($scheduleDays as $d): ?>
              <?php $dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']; ?>
              <tr>
                <td><?= e($dayNames[(int)$d['day_of_week']]) ?></td>
                <td><?= $d['is_working_day'] ? e(substr($d['shift_start'], 0, 5) . ' – ' . substr($d['shift_end'], 0, 5)) : '<span class="text-muted">Rest day</span>' ?></td>
                <td class="num"><?= (int)$d['break_minutes'] ?>m</td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Leave balances (<?= (int)gmdate('Y') ?>)</h2></div>
      <div class="card-body">
        <?php if (empty($leaveBalances)): ?><p class="text-muted">No leave balances configured.</p><?php endif; ?>
        <?php foreach ($leaveBalances as $lb): ?>
          <?php $available = (float)$lb['entitled_days'] + (float)$lb['carried_over'] + (float)$lb['granted_days'] + (float)$lb['adjusted_days'] - (float)$lb['used_days'] - (float)$lb['pending_days']; ?>
          <div class="flex" style="justify-content:space-between; padding:7px 0; border-bottom:1px dashed var(--tp-slate-200)">
            <span><?= e($lb['type_name']) ?></span>
            <strong><?= number_format($available, 1) ?> days</strong>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Loans & advances</h2></div>
      <div class="card-body">
        <?php if (empty($loans)): ?><p class="text-muted">No loans or cash advances.</p><?php endif; ?>
        <?php foreach ($loans as $loan): ?>
          <div style="padding:8px 0; border-bottom:1px dashed var(--tp-slate-200)">
            <div class="flex" style="justify-content:space-between">
              <strong class="text-sm"><?= e($loan['description'] ?? ucfirst($loan['loan_type'])) ?></strong>
              <?= \App\Helpers\workflow_status_badge($loan['status']) ?>
            </div>
            <div class="text-muted text-sm">Balance <?= money($loan['balance']) ?> · installment <?= money($loan['installment_amount']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2>Portal account</h2></div>
      <div class="card-body">
        <?php if ($linkedUser !== null): ?>
          <dl class="kv-list">
            <dt>Email</dt><dd><?= e($linkedUser['email']) ?></dd>
            <dt>Account status</dt><dd><?= \App\Helpers\workflow_status_badge($linkedUser['status']) ?></dd>
          </dl>
        <?php elseif ($canInvite && \App\Core\Auth::can('org.users.manage') && $employee['status'] === 'active'): ?>
          <p class="text-muted text-sm">Create the employee's self-service login (QR generation, attendance, leave, payslips).</p>
          <form method="post" action="<?= e(url('/organization/employees/' . $employee['id'] . '/invite')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="portal" value="employee">
            <div class="form-group"><label>Email</label><input class="form-control" type="email" name="email" value="<?= e($employee['email'] ?? '') ?>" required maxlength="190"></div>
            <div class="form-group"><label>Temporary password</label><input class="form-control" name="password" required minlength="8"><div class="hint">User must change it at first sign-in.</div></div>
            <button class="btn btn-primary btn-sm btn-block">Create portal account</button>
          </form>
        <?php else: ?>
          <p class="text-muted">No portal account linked.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
