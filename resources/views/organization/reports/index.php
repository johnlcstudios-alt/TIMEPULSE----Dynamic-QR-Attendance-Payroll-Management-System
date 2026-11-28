<?php
$icons = ['attendance' => '📅', 'timesheets' => '🗂️', 'hr' => '👥', 'leave' => '🌴', 'payroll' => '💼', 'system' => '📋'];
$moduleLabels = ['attendance' => 'Attendance', 'timesheets' => 'Timesheets', 'hr' => 'HR', 'leave' => 'Leave', 'payroll' => 'Payroll', 'system' => 'System'];
$grouped = [];
foreach ($reports as $slug => [$title, $module]) {
    $grouped[$module][] = ['slug' => $slug, 'title' => $title];
}
?>
<div class="card">
  <div class="card-header"><h2>Reports</h2><div class="spacer"></div><span class="text-muted text-sm">All reports are based on actual authorized records for your organization</span></div>
  <div class="card-body">
    <div class="three-col">
      <?php foreach ($grouped as $module => $items): ?>
        <div>
          <h3 style="font-size:13px; text-transform:uppercase; letter-spacing:.06em; color:var(--tp-slate-500)">
            <?= $icons[$module] ?? '📄' ?> <?= e($moduleLabels[$module] ?? $module) ?>
          </h3>
          <?php foreach ($items as $item): ?>
            <a class="nav-link" style="color:var(--tp-text); padding:8px 10px" href="<?= e(url('/organization/reports/' . $item['slug'])) ?>">
              <span><?= e($item['title']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
