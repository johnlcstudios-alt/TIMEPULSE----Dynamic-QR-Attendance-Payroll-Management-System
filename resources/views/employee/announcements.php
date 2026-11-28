<?php $tz = \App\Core\TenantContext::timezone(); ?>
<div class="card">
  <div class="card-header">
    <h2>Announcements <span class="badge badge-indigo"><?= number_format(count($announcements)) ?></span></h2>
  </div>
  <div class="card-body">
    <?php if (empty($announcements)): ?>
      <div class="empty-state">
        <div class="icon">📢</div>
        <h3>No announcements</h3>
        <p>Company-wide announcements published by your organization will appear here.</p>
      </div>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($announcements as $a): ?>
          <li>
            <span class="t-time">
              <?= e(\App\Helpers\fmt_dt($a['published_at'], $tz, 'M j, Y g:i A')) ?>
              <div class="text-muted text-sm"><?= e(\App\Helpers\relative_time($a['published_at'])) ?></div>
            </span>
            <span>
              <strong><?= e($a['title']) ?></strong>
              <div style="margin-top:3px"><?= nl2br(e($a['body'])) ?></div>
              <div class="text-muted text-sm mt-1">Posted by <?= e($a['author_name'] ?? 'HR') ?></div>
            </span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
