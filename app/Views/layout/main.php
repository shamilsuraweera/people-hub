<?php
use App\Core\Auth;
use App\Core\Nav;
use App\Core\Prefs;

$u = Auth::user();
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$sections = Nav::visible($u['employee_id'] ? (int) $u['employee_id'] : null, $path, 'can');
$unread = \App\Services\Notifier::unread((int) $u['id']);
$f = flash();
$initials = strtoupper(implode('', array_map(fn($w) => $w[0] ?? '', array_slice(preg_split('/\s+/', trim($u['name'])), 0, 2))));
?><!DOCTYPE html>
<html lang="en" <?= Prefs::htmlAttrs(Prefs::fromRequest()) ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<link rel="icon" href="data:,">
<title><?= e($title ?? 'PeopleHub') ?> · PeopleHub</title>
<link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/components.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/layout.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/charts.css')) ?>">
<script type="module" src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body>
<div class="shell">
  <header class="mobile-bar">
    <button class="btn btn-ghost btn-icon" type="button" data-nav-toggle aria-label="Open menu" aria-expanded="false"><?= icon('navigation', false, 'size-5') ?></button>
    <span class="title">PeopleHub</span>
    <a class="btn btn-ghost btn-icon bell <?= $unread ? 'has-new' : '' ?>" href="/notifications" aria-label="Notifications<?= $unread ? ", $unread unread" : '' ?>"><?= icon('alert', false, 'size-5') ?><?php if ($unread): ?><span class="count"><?= (int) $unread ?></span><?php endif; ?></a>
  </header>
  <div class="scrim"></div>
  <aside class="sidebar" aria-label="Main navigation">
    <div class="sidebar-head">
      <a class="brand" href="/"><span class="logo">P</span><span class="brand-name">PeopleHub</span></a>
      <span class="spacer"></span>
      <button class="btn btn-ghost btn-icon collapse-btn" type="button" data-nav-collapse aria-label="Collapse sidebar"><?= icon('panel_left_contract', false, 'size-5') ?></button>
    </div>
    <nav class="nav">
      <?php foreach ($sections as $section): ?>
        <h3 class="nav-title"><?= e($section['title']) ?></h3>
        <?php foreach ($section['items'] as $it): ?>
          <a class="nav-link" href="<?= e($it['href']) ?>" data-tip="<?= e($it['label']) ?>" aria-label="<?= e($it['label']) ?>"<?= $it['active'] ? ' aria-current="page"' : '' ?>>
            <?= icon($it['icon'], $it['active'], 'size-nav') ?><span class="nav-label"><?= e($it['label']) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <button class="user-chip" type="button" data-appearance aria-haspopup="true" aria-expanded="false" aria-controls="appearance-menu" aria-label="Appearance">
        <span class="avatar"><?= e($initials) ?></span>
        <span class="who"><strong><?= e($u['name']) ?></strong><small><?= e($u['role']) ?></small></span>
      </button>
      <a class="btn btn-ghost btn-icon bell <?= $unread ? 'has-new' : '' ?>" href="/notifications" data-tip="Notifications" aria-label="Notifications<?= $unread ? ", $unread unread" : '' ?>"><?= icon('alert', false, 'size-5') ?><?php if ($unread): ?><span class="count"><?= (int) $unread ?></span><?php endif; ?></a>
      <form method="post" action="/logout"><?= csrf_field() ?><button class="btn btn-ghost btn-icon" type="submit" data-tip="Sign out" aria-label="Sign out"><?= icon('sign_out', false, 'size-5') ?></button></form>
    </div>
  </aside>
  <main class="cx-glow" id="main">
    <?php if ($f): ?><div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : 'success') ?>" role="alert" data-toast="<?= e($f['type'] === 'error' ? 'error' : 'success') ?>"><?= e($f['msg']) ?></div><?php endif; ?>
    <?= $content ?>
  </main>
</div>
<div class="menu" id="appearance-menu" role="dialog" aria-label="Appearance" hidden>
  <div class="menu-section">
    <h4>Theme</h4>
    <div class="seg">
      <button type="button" data-theme-set="light" aria-pressed="false"><?= icon('weather_sunny') ?>Light</button>
      <button type="button" data-theme-set="dark" aria-pressed="false"><?= icon('weather_moon') ?>Dark</button>
      <button type="button" data-theme-set="system" aria-pressed="false"><?= icon('desktop') ?>Auto</button>
    </div>
  </div>
  <div class="menu-section">
    <h4>Accent</h4>
    <div class="swatches">
      <?php foreach (['default', 'indigo', 'violet', 'teal', 'green', 'orange', 'amber', 'rose'] as $a): ?>
        <button type="button" class="swatch" data-accent="<?= $a ?>" aria-pressed="false" aria-label="<?= ucfirst($a) ?>"></button>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="menu-section">
    <a class="menu-link" href="/account/password"><?= icon('lock_closed') ?>Change password</a>
  </div>
</div>
</body>
</html>
