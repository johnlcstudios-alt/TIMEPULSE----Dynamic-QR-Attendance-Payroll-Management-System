<div style="text-align:center; padding: 30px 10px;">
  <div style="font-size:40px; margin-bottom:10px;">🏢</div>
  <h2 style="font-size:18px;">No active organization workspace</h2>
  <?php if (empty($memberships)): ?>
    <p class="text-muted">Your account is not linked to any organization yet.<br>Please ask your organization owner to invite you, or register a new organization.</p>
  <?php else: ?>
    <p class="text-muted">Your organization membership currently has this status:</p>
    <div style="max-width:360px; margin: 0 auto; text-align:left;">
      <?php foreach ($memberships as $m): ?>
        <div class="card" style="padding:12px 16px; margin-bottom:10px; display:flex; justify-content:space-between; align-items:center;">
          <strong><?= e($m['name']) ?></strong>
          <span class="badge badge-<?= $m['org_status'] === 'active' ? 'green' : 'amber' ?>"><?= e(str_replace('_', ' ', $m['org_status'])) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="text-muted" style="margin-top:14px">A platform administrator must approve pending organizations before their workspace becomes available.</p>
  <?php endif; ?>
  <form method="post" action="<?= e(url('/logout')) ?>" style="margin-top:18px"><?= csrf_field() ?>
    <button class="btn btn-secondary">Sign out</button>
  </form>
</div>
