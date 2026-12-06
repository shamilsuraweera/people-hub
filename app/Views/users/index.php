<?php $title = 'Users'; ?>
<div class="page-head"><h1>Users</h1><a class="btn btn-primary" href="/users/new">+ New user</a></div>
<?php if ($temp): ?><div class="alert alert-success"><strong>Temporary password for <?= e($temp['name']) ?> (<?= e($temp['email']) ?>) — shown once:</strong><br><code><?= e($temp['password']) ?></code><br><small>Share it securely. They will be forced to choose a new one at first sign-in.</small></div><?php endif; ?>
<div class="table-wrap"><table class="table"><thead><tr><th>User</th><th>Role</th><th>Employee</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): ?><tr>
  <td><?= e($u['name']) ?><br><small class="muted"><?= e($u['email']) ?></small></td><td><?= e($u['role']) ?></td><td><?= e($u['employee'] ?? '—') ?></td>
  <td><?= e($u['last_login_at'] ?? 'never') ?></td>
  <td><span class="badge b-<?= $u['is_active'] ? 'active' : 'terminated' ?>"><?= $u['is_active'] ? 'active' : 'disabled' ?></span><?= $u['must_change_password'] ? ' <small class="muted">must change pw</small>' : '' ?></td>
  <td class="inline-form"><a class="btn" href="/users/<?= (int) $u['id'] ?>/edit">Edit</a>
    <form method="post" action="/users/<?= (int) $u['id'] ?>/reset-password" onsubmit="return confirm('Reset this user\'s password and revoke their API tokens?')"><?= csrf_field() ?><button class="btn">Reset password</button></form></td></tr>
<?php endforeach; ?></tbody></table></div>
<h2 style="margin-top:1.5rem">Roles &amp; permissions</h2>
<div class="table-wrap"><table class="table"><thead><tr><th>Permission</th><?php foreach ($roles as $r): ?><th class="center"><?= e($r['name']) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($matrix as $m): $has = explode(',', (string) $m['roles']); ?><tr><td><?= e($m['label']) ?><br><small class="muted"><?= e($m['code']) ?></small></td>
  <?php foreach ($roles as $r): ?><td class="center"><?= in_array($r['name'], $has, true) ? '✔' : '' ?></td><?php endforeach; ?></tr>
<?php endforeach; ?></tbody></table></div>
