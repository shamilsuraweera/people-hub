<?php
use App\Core\Auth;
$u = Auth::user();
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$nav = [
    ['/', 'Dashboard', null],
    ['/employees', 'Employees', 'employees.view'],
    ['/leave/approvals', 'Leave approvals', 'leave.approve'],
    ['/attendance', 'Attendance', null],
    ['/holidays', 'Holidays', null],
    ['/onboarding', 'Onboarding', null],
    ['/payroll', 'Payroll', 'payroll.manage'],
    ['/reports', 'Reports', 'reports.view'],
    ['/users', 'Users', 'users.manage'],
    ['/audit', 'Audit log', 'audit.view'],
];
$unread = \App\Services\Notifier::unread((int) $u['id']);
$f = flash();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'PeopleHub') ?> · PeopleHub</title>
<link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<input type="checkbox" id="navtoggle" class="navtoggle" hidden>
<aside class="sidebar">
  <div class="brand"><span class="logo">P</span> PeopleHub</div>
  <nav>
    <?php foreach ($nav as [$href, $label, $perm]): if ($perm && !can($perm)) continue; ?>
      <a href="<?= e($href) ?>" class="<?= ($href === '/' ? $path === '/' : str_starts_with($path, $href)) ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <?php if (can('leave.request') && $u['employee_id']): ?><a href="/leave" class="<?= $path === '/leave' || $path === '/leave/new' ? 'active' : '' ?>">My leave</a><?php endif; ?>
    <?php if (!can('leave.approve') && can('leave.manage')): ?><a href="/leave/approvals" class="<?= $path === '/leave/approvals' ? 'active' : '' ?>">Leave approvals</a><?php endif; ?>
    <a href="/account/password" class="<?= $path === '/account/password' ? 'active' : '' ?>">Password</a>
    <a href="/tokens" class="<?= $path === '/tokens' ? 'active' : '' ?>">API tokens</a>
    <?php if ($u['employee_id']): ?><a href="/payslips" class="<?= $path === '/payslips' ? 'active' : '' ?>">My payslips</a><?php endif; ?>
    <?php if ($u['employee_id']): ?>
      <a href="/employees/<?= (int) $u['employee_id'] ?>" class="<?= $path === '/employees/' . $u['employee_id'] ? 'active' : '' ?>">My profile</a>
    <?php endif; ?>
  </nav>
</aside>
<div class="main">
  <header class="topbar">
    <label for="navtoggle" class="burger" aria-label="Menu">☰</label>
    <div class="spacer"></div>
    <a class="bell" href="/notifications" aria-label="Notifications">🔔<?php if ($unread): ?><b><?= $unread ?></b><?php endif; ?></a>
    <div class="who"><strong><?= e($u['name']) ?></strong><small><?= e($u['role']) ?></small></div>
    <form method="post" action="/logout"><?= csrf_field() ?><button class="btn btn-ghost" type="submit">Sign out</button></form>
  </header>
  <main class="content">
    <?php if ($f): ?><div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['msg']) ?></div><?php endif; ?>
    <?= $content ?>
  </main>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
