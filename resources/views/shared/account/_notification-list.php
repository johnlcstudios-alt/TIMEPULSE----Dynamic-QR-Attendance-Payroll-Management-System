<?php if (empty($notifications)): ?>
  <div class="dropdown-empty">No notifications yet</div>
<?php else: ?>
  <?php foreach ($notifications as $n): ?>
    <a class="dropdown-item<?= empty($n['is_read']) ? ' unread' : '' ?>" href="<?= e($n['link'] ? url($n['link']) : url('/notifications')) ?>">
      <div class="n-title"><?= e($n['title']) ?></div>
      <?php if (!empty($n['body'])): ?><div class="text-muted text-sm"><?= e($n['body']) ?></div><?php endif; ?>
      <div class="when"><?= e(\App\Helpers\relative_time($n['created_at'])) ?></div>
    </a>
  <?php endforeach; ?>
<?php endif; ?>
