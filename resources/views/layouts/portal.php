<?php
/**
 * Shared portal layout used by platform / organization / employee portals.
 * The layout template receives all view data plus $content from View::render().
 */
$user = auth_user();
$portal = \App\Core\Portal::current();
$navGroups = config('nav')[$portal] ?? [];
$org = \App\Core\Auth::organization();
$orgLabel = $org['name'] ?? null;
$flashes = \App\Core\Session::flush();
$successFlash = $flashes['success'] ?? null;
$errorFlash = $flashes['error'] ?? null;
$infoFlash = $flashes['info'] ?? null;
$warningFlash = $flashes['warning'] ?? null;
$errorsFlash = $flashes['errors'] ?? [];
$unread = \App\Services\NotificationService::unreadCount((int)$user['id']);
$initials = strtoupper(substr(($user['name'] ?? 'U')[0] ?? 'U', 0, 1));
$currentPage = $_SERVER['REQUEST_URI'] ?? '';
$base = base_url();
$roleLabel = \App\Core\Portal::current() === 'platform' ? 'Platform Administrator' : implode(', ', \App\Core\Auth::rbac()->roleSlugs());
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e(($title ?? 'TIMEPULSE')) ?> · TIMEPULSE</title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>?v=2">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='22' fill='%234f46e5'/><text x='50' y='68' font-size='52' text-anchor='middle' fill='white' font-family='sans-serif' font-weight='bold'>T</text></svg>">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <div class="brand-mark">T</div>
      <div>
        <div class="brand-name">TIMEPULSE</div>
        <div class="brand-sub">Your workforce, one pulse</div>
      </div>
    </div>
    <?php if (!empty($orgLabel)): ?>
      <div class="sidebar-org">Organization<strong title="<?= e($orgLabel) ?>"><?= e($orgLabel) ?></strong></div>
    <?php endif; ?>
    <?php foreach ($navGroups as $sectionLabel => $items): ?>
      <nav class="nav-section">
        <?php if (!is_int($sectionLabel)): ?><div class="nav-section-label"><?= e($sectionLabel) ?></div><?php endif; ?>
        <?php foreach ($items as $item): ?>
          <?php
            [$path, $label, $icon, $permission] = $item;
            $badgeKey = $item[4] ?? null;
            if ($permission !== null && !\App\Core\Auth::can($permission)) { continue; }
            $href = url($path);
            $isActive = ($currentPage === $href) || ($currentPage === $href . '/') || ($path !== '/platform' && $path !== '/organization' && $path !== '/employee' && str_starts_with($currentPage, $href));
          ?>
          <a class="nav-link<?= $isActive ? ' active' : '' ?>" href="<?= e($href) ?>">
            <span class="icon"><?= \App\Core\Icons::glyph($icon) ?></span>
            <span><?= e($label) ?></span>
            <?php if ($badgeKey !== null && ($badgeValue = \App\Core\Badges::get($badgeKey)) > 0): ?>
              <span class="badge-pill"><?= (int)$badgeValue ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    <?php endforeach; ?>
    <div class="sidebar-footer">
      <div class="avatar"><?= e($initials) ?></div>
      <div class="who">
        <div class="name"><?= e($user['name'] ?? $user['email']) ?></div>
        <div class="role"><?= e(str_replace('_', ' ', $roleLabel)) ?></div>
      </div>
      <form method="post" action="<?= e(url('/logout')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="logout" title="Sign out" style="background:none;border:none;cursor:pointer">⎋</button>
      </form>
    </div>
  </aside>
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <div class="main-area">
    <header class="topbar">
      <button class="icon-btn menu-toggle" id="menuToggle" type="button">☰</button>
      <div>
        <h1 class="page-title"><?= e($title ?? 'Dashboard') ?></h1>
      </div>
      <div class="topbar-actions">
        <div class="dropdown" id="notifDropdown">
          <button class="icon-btn" type="button" id="notifBtn" title="Notifications">
            🔔<?php if ($unread > 0): ?><span class="dot"></span><?php endif; ?>
          </button>
          <div class="dropdown-menu" id="notifMenu">
            <div class="dropdown-header">
              <span>Notifications</span>
              <form method="post" action="<?= e(url('/notifications/read-all')) ?>" style="margin:0">
                <?= csrf_field() ?><button type="submit" class="btn btn-ghost btn-sm" style="padding:2px 8px">Mark all read</button>
              </form>
            </div>
            <div id="notifItems">
              <div class="dropdown-empty">Loading…</div>
            </div>
          </div>
        </div>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/account')) ?>">My Account</a>
      </div>
    </header>

    <main class="content">
      <?php if ($successFlash): ?><div class="alert alert-success" data-toast="success"><?= e($successFlash) ?></div><?php endif; ?>
      <?php if ($errorFlash): ?><div class="alert alert-error" data-toast="error"><?= e($errorFlash) ?></div><?php endif; ?>
      <?php if ($infoFlash): ?><div class="alert alert-info"><?= e($infoFlash) ?></div><?php endif; ?>
      <?php if ($warningFlash): ?><div class="alert alert-warning"><?= e($warningFlash) ?></div><?php endif; ?>
      <?php if (!empty($user['must_change_password'])): ?>
        <div class="alert alert-warning">You are still using a temporary password. <a href="<?= e(url('/account')) ?>">Change your password now</a>.</div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>

<div class="toast-stack" id="toastStack"></div>

<script>window.TP = { baseUrl: <?= json_encode(base_url()) ?>, csrfToken: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('js/app.js')) ?>?v=2"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
