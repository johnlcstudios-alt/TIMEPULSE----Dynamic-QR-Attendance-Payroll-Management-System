<?php /** Employee loans & cash advances — Vars: $loans, $employees, $canManage */ ?>
<?php $currency = \App\Core\TenantContext::currency(); ?>
<?php $loanTypeBadges = ['loan' => 'violet', 'cash_advance' => 'blue']; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>Loans &amp; cash advances <span class="badge badge-indigo"><?= number_format(count($loans)) ?></span></h2>
      </div>
      <div class="card-body flush">
        <?php if (empty($loans)): ?>
          <div class="empty-state">
            <div class="icon">🏦</div>
            <h3>No loans recorded</h3>
            <p>Record a loan or cash advance to deduct it from an employee's pay in fixed installments, applied automatically when payroll is locked.</p>
          </div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="tp-table">
              <thead><tr><th>Employee</th><th>Type</th><th>Description</th><th class="num">Principal</th><th class="num">Balance</th><th class="num">Installment</th><th class="num">Paid</th><th>Status</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($loans as $loan): ?>
                <tr>
                  <td>
                    <strong><?= e(trim($loan['first_name'] . ' ' . $loan['last_name'])) ?></strong>
                    <div class="text-muted text-sm mono"><?= e($loan['employee_number']) ?></div>
                  </td>
                  <td><span class="badge badge-<?= e($loanTypeBadges[(string)$loan['loan_type']] ?? 'slate') ?>"><?= e(str_replace('_', ' ', (string)$loan['loan_type'])) ?></span></td>
                  <td class="text-sm"><?= e($loan['description'] ?? '—') ?></td>
                  <td class="num nowrap"><?= e(money((string)$loan['principal'], $currency)) ?></td>
                  <td class="num nowrap"><strong><?= e(money((string)$loan['balance'], $currency)) ?></strong></td>
                  <td class="num nowrap"><?= e(money((string)$loan['installment_amount'], $currency)) ?></td>
                  <td class="num"><?= (int)$loan['installments_paid'] ?> / <?= (int)$loan['installments_total'] ?></td>
                  <td><?= \App\Helpers\workflow_status_badge((string)$loan['status']) ?></td>
                  <td class="actions">
                    <?php if ((string)$loan['status'] === 'active' && $canManage): ?>
                      <form method="post" action="<?= e(url('/organization/payroll/loans/' . $loan['id'] . '/cancel')) ?>" data-confirm="Cancel this loan? No further installments will be deducted and the remaining balance is written off.">
                        <?= csrf_field() ?>
                        <button class="btn btn-danger btn-sm">Cancel</button>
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

  <?php if ($canManage): ?>
  <div>
    <div class="card">
      <div class="card-header"><h2>New loan / cash advance</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/organization/payroll/loans')) ?>">
          <?= csrf_field() ?>
          <div class="form-group">
            <label>Employee *</label>
            <select class="form-control" name="employee_id" required>
              <option value="">Select employee…</option>
              <?php foreach ($employees as $emp): ?>
                <option value="<?= (int)$emp['id'] ?>"><?= e(trim($emp['first_name'] . ' ' . $emp['last_name'])) ?> (<?= e($emp['employee_number']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Type *</label>
            <select class="form-control" name="loan_type" required>
              <option value="loan">Loan</option>
              <option value="cash_advance">Cash advance</option>
            </select>
          </div>
          <div class="form-group">
            <label>Description *</label>
            <input class="form-control" name="description" required maxlength="190" placeholder="e.g. Salary loan — 10 installments">
          </div>
          <div class="form-row">
            <div class="form-group">
              <label>Principal *</label>
              <input class="form-control" type="number" name="principal" required min="0.01" step="0.01" placeholder="0.00">
            </div>
            <div class="form-group">
              <label>Installment amount *</label>
              <input class="form-control" type="number" name="installment_amount" required min="0.01" step="0.01" placeholder="0.00">
            </div>
          </div>
          <div class="hint mb-2">Installments are computed from the principal and deducted automatically each time payroll is locked. The installment cannot exceed the principal.</div>
          <button class="btn btn-primary btn-block">Record loan</button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
