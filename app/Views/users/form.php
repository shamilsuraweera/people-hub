<?php $title = $mode === 'create' ? 'New user' : 'Edit user';
$v = fn($k, $d = '') => e($u[$k] ?? $d);
$err = fn($k) => isset($errors[$k]) ? '<span class="err">' . e($errors[$k]) . '</span>' : '';
?>
<div class="page-head"><h1><?= e($title) ?></h1></div>
<?php if (isset($errors['_'])): ?><div class="alert alert-error"><?= e($errors['_']) ?></div><?php endif; ?>
<form method="post" action="<?= $mode === 'create' ? '/users' : '/users/' . (int) $u['id'] ?>" class="cx-card panel grid-form" novalidate><?= csrf_field() ?>
  <label>Name *<input name="name" value="<?= $v('name') ?>" required><?= $err('name') ?></label>
  <label>Email *<input type="email" name="email" value="<?= $v('email') ?>" required><?= $err('email') ?></label>
  <label>Role *<select name="role_id"><option value="">—</option>
    <?php foreach ($roles as $r): ?><option value="<?= (int) $r['id'] ?>" <?= (string) ($u['role_id'] ?? '') === (string) $r['id'] ? 'selected' : '' ?>><?= e($r['label']) ?></option><?php endforeach; ?></select><?= $err('role_id') ?></label>
  <label>Linked employee<select name="employee_id"><option value="">— none —</option>
    <?php foreach ($employees as $e2): ?><option value="<?= (int) $e2['id'] ?>" <?= (string) ($u['employee_id'] ?? '') === (string) $e2['id'] ? 'selected' : '' ?>><?= e($e2['name']) ?></option><?php endforeach; ?></select><?= $err('employee_id') ?></label>
  <?php if ($mode === 'create'): ?>
  <label class="full">Initial password <small>(leave blank to generate one; the user must change it at first sign-in)</small><input type="text" name="password" autocomplete="off" value="<?= $v('password') ?>"><?= $err('password') ?></label>
  <?php else: ?>
  <label class="check full"><input type="checkbox" name="is_active" value="1" <?= !empty($u['is_active']) ? 'checked' : '' ?>><span>Account active</span></label>
  <?php endif; ?>
  <div class="full actions"><button class="btn btn-primary">Save</button><a class="btn" href="/users">Cancel</a></div>
</form>
