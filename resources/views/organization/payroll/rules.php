<?php /** Payroll rule sets — Vars: $ruleSets, $selected, $rules, $statutory, $canManage */ ?>
<?php
$selectedId = (int)($selected['id'] ?? 0);
$unverified = array_values(array_filter($statutory, fn($s) => (int)$s['verified_official'] === 0));
$categoryBadges = ['earning' => 'green', 'deduction' => 'amber', 'contribution' => 'blue', 'tax' => 'red', 'policy' => 'indigo'];
$agencyBadges = ['SSS' => 'blue', 'PHILHEALTH' => 'green', 'PAGIBIG' => 'violet', 'BIR_TAX' => 'red'];
?>

<?php if ($selected !== null && $unverified !== []): ?>
  <div class="alert alert-warning">
    <strong>⚠️ Unverified statutory configuration<?= count($unverified) > 1 ? 's' : '' ?> in rule set v<?= (int)$selected['version'] ?></strong>
    <div class="mt-1">
      <?= count($unverified) ?> agenc<?= count($unverified) > 1 ? 'ies' : 'y' ?> (<?= e(implode(', ', array_column($unverified, 'agency'))) ?>)
      <?= count($unverified) > 1 ? 'are' : 'is' ?> <strong>not verified against official sources</strong>. Validate the bracket tables and rates against the official references below before using this rule set for production payroll — see PAYROLL_RULES.md.
    </div>
  </div>
<?php endif; ?>

<div class="two-col">
  <div>
    <div class="card">
      <div class="card-header">
        <h2>Rule sets <span class="badge badge-indigo"><?= count($ruleSets) ?></span></h2>
        <div class="spacer"></div>
        <?php if ($canManage && $ruleSets !== []): ?>
          <button class="btn btn-primary btn-sm" onclick="tpOpenModal('newRuleSetModal')">+ New version from current</button>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <?php if (empty($ruleSets)): ?>
          <div class="empty-state">
            <div class="icon">⚖️</div>
            <h3>No rule sets yet</h3>
            <p>Seed a baseline rule set first (run: <code class="mono">php bin/seed.php PayrollConfigSeeder</code>), then version it from here.</p>
          </div>
        <?php else: ?>
          <?php foreach ($ruleSets as $rs): ?>
            <?php $isActive = (int)$rs['id'] === $selectedId; ?>
            <a href="<?= e(url('/organization/payroll/rules')) ?>?set=<?= (int)$rs['id'] ?>" style="display:block;margin-bottom:10px;padding:12px 14px;border:1px solid var(--tp-slate-200);border-radius:10px;text-decoration:none;color:inherit;<?= $isActive ? 'border-color:var(--tp-indigo-500);box-shadow:0 0 0 1px var(--tp-indigo-500);' : '' ?>">
              <div class="flex" style="justify-content:space-between;align-items:center">
                <strong>v<?= (int)$rs['version'] ?> · <?= e($rs['name']) ?></strong>
                <?= \App\Helpers\workflow_status_badge((string)$rs['status']) ?>
              </div>
              <div class="text-muted text-sm mt-1">
                Effective <?= e(\App\Helpers\fmt_date($rs['effective_from'])) ?><?= $rs['effective_to'] !== null ? ' – ' . e(\App\Helpers\fmt_date($rs['effective_to'])) : ' (current)' ?>
                · <?= number_format((int)$rs['rule_count']) ?> rule<?= (int)$rs['rule_count'] === 1 ? '' : 's' ?>
                <?php if (!empty($rs['created_by_name'])): ?>· by <?= e($rs['created_by_name']) ?><?php endif; ?>
              </div>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div>
    <?php if ($selected === null): ?>
      <div class="card">
        <div class="card-body">
          <div class="empty-state">
            <div class="icon">⚖️</div>
            <h3>No rule set selected</h3>
            <p><?= empty($ruleSets) ? 'Seed the baseline rule set to get started.' : 'Pick a rule set from the list to inspect its rules and statutory configuration.' ?></p>
          </div>
        </div>
      </div>
    <?php else: ?>
      <div class="card">
        <div class="card-header">
          <h2>v<?= (int)$selected['version'] ?> · <?= e($selected['name']) ?> <?= \App\Helpers\workflow_status_badge((string)$selected['status']) ?></h2>
          <div class="spacer"></div>
          <?php if ((string)$selected['status'] === 'draft' && $canManage): ?>
            <form method="post" action="<?= e(url('/organization/payroll/rules/' . $selected['id'] . '/approve')) ?>" data-confirm="Approve rule set v<?= (int)$selected['version'] ?>? It becomes effective for payroll processing<?= $unverified !== [] ? ' — WARNING: ' . count($unverified) . ' statutory configuration(s) are unverified' : '' ?>.">
              <?= csrf_field() ?>
              <button class="btn btn-success btn-sm">Approve rule set</button>
            </form>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <dl class="kv-list">
            <dt>Effective from</dt><dd><?= e(\App\Helpers\fmt_date($selected['effective_from'])) ?></dd>
            <dt>Effective to</dt><dd><?= $selected['effective_to'] !== null ? e(\App\Helpers\fmt_date($selected['effective_to'])) : 'Current set' ?></dd>
            <?php if (!empty($selected['notes'])): ?><dt>Notes</dt><dd><?= e($selected['notes']) ?></dd><?php endif; ?>
          </dl>
        </div>
      </div>

      <div class="card mt-2">
        <div class="card-header"><h2>Rules <span class="badge badge-indigo"><?= number_format(count($rules)) ?></span></h2></div>
        <div class="card-body flush">
          <?php if (empty($rules)): ?>
            <div class="empty-state"><div class="icon">📜</div><h3>No rules in this set</h3><p>This rule set has no calculation rules stored.</p></div>
          <?php else: ?>
            <div class="table-wrap">
              <table class="tp-table">
                <thead><tr><th>Code</th><th>Rule</th><th>Category</th><th>Params</th><th>Reference</th></tr></thead>
                <tbody>
                <?php foreach ($rules as $rule): ?>
                  <?php
                    $paramsDecoded = json_decode((string)$rule['params'], true);
                    $paramsPretty = $paramsDecoded === null
                        ? (string)$rule['params']
                        : (string)json_encode($paramsDecoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                  ?>
                  <tr>
                    <td class="mono text-sm"><?= e($rule['code']) ?></td>
                    <td>
                      <?= e($rule['name']) ?>
                      <?php if ((int)$rule['is_active'] !== 1): ?><div><span class="badge badge-slate">inactive</span></div><?php endif; ?>
                    </td>
                    <td><span class="badge badge-<?= e($categoryBadges[$rule['category']] ?? 'slate') ?>"><?= e(str_replace('_', ' ', (string)$rule['category'])) ?></span></td>
                    <td><code class="mono text-sm"><?= e($paramsPretty) ?></code></td>
                    <td class="text-sm text-muted"><?= e($rule['reference_source'] ?? '—') ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="card mt-2">
        <div class="card-header"><h2>Statutory contributions</h2></div>
        <div class="card-body flush">
          <?php if (empty($statutory)): ?>
            <div class="empty-state"><div class="icon">🏛️</div><h3>No statutory configuration</h3><p>This rule set has no SSS / PhilHealth / Pag-IBIG / BIR configuration stored.</p></div>
          <?php else: ?>
            <div class="table-wrap">
              <table class="tp-table">
                <thead><tr><th>Agency</th><th>Verification</th><th>Official reference</th></tr></thead>
                <tbody>
                <?php foreach ($statutory as $s): ?>
                  <tr>
                    <td><span class="badge badge-<?= e($agencyBadges[(string)$s['agency']] ?? 'slate') ?>"><?= e(str_replace('_', ' ', (string)$s['agency'])) ?></span></td>
                    <td>
                      <?php if ((int)$s['verified_official'] === 1): ?>
                        <span class="badge badge-green">Verified</span>
                      <?php else: ?>
                        <span class="badge badge-amber">UNVERIFIED — validate before production</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-sm text-muted"><?= e($s['official_reference'] ?? '—') ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canManage && $ruleSets !== []): ?>
<div class="modal-overlay" id="newRuleSetModal">
  <div class="modal">
    <div class="modal-header"><h3>New rule set version</h3><button class="close" data-close-modal>&times;</button></div>
    <form method="post" action="<?= e(url('/organization/payroll/rules')) ?>" data-confirm="Create a new draft rule set copied from the current latest version? The previous set is closed out on the day before the effective date. Review all rates before approving the new version.">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="form-group">
          <label>Name *</label>
          <input class="form-control" name="name" required maxlength="150" placeholder="e.g. 2026 statutory rates update">
        </div>
        <div class="form-group">
          <label>Effective from *</label>
          <input class="form-control" type="date" name="effective_from" required>
          <div class="hint">The new version starts as a draft copy of the current set — review and approve it before it is used for processing.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
        <button class="btn btn-primary">Create draft version</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
