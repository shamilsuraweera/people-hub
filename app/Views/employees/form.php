<?php $title = $mode === 'create' ? 'New employee' : 'Edit employee';
$v = fn($k, $d = '') => e($e[$k] ?? $d);
$err = fn($k) => isset($errors[$k]) ? '<span class="err">' . e($errors[$k]) . '</span>' : '';
$sel = fn($k, $val) => (string) ($e[$k] ?? '') === (string) $val ? 'selected' : '';
?>
<div class="page-head"><h1><?= e($title) ?></h1></div>
<form method="post" action="<?= $mode === 'create' ? '/employees' : '/employees/' . (int) $e['id'] ?>" class="cx-card panel grid-form" novalidate>
  <?= csrf_field() ?>
  <h3 class="full">Personal</h3>
  <label>First name *<input name="first_name" value="<?= $v('first_name') ?>" required><?= $err('first_name') ?></label>
  <label>Last name *<input name="last_name" value="<?= $v('last_name') ?>" required><?= $err('last_name') ?></label>
  <label>Email *<input type="email" name="email" value="<?= $v('email') ?>" required><?= $err('email') ?></label>
  <label>Phone<input name="phone" value="<?= $v('phone') ?>"><?= $err('phone') ?></label>
  <label>NIC<input name="nic" value="<?= $v('nic') ?>"><?= $err('nic') ?></label>
  <label>Date of birth<input type="date" name="dob" value="<?= $v('dob') ?>"><?= $err('dob') ?></label>
  <label>Gender<select name="gender"><option value="">—</option>
    <?php foreach (['male', 'female', 'other'] as $g): ?><option <?= $sel('gender', $g) ?>><?= $g ?></option><?php endforeach; ?></select></label>
  <label class="full">Address<input name="address" value="<?= $v('address') ?>"></label>

  <h3 class="full">Employment</h3>
  <label>Employee no *<input name="emp_no" value="<?= $v('emp_no') ?>" required><?= $err('emp_no') ?></label>
  <label>Hire date *<input type="date" name="hire_date" value="<?= $v('hire_date') ?>" required><?= $err('hire_date') ?></label>
  <label>Department<select name="department_id"><option value="">—</option>
    <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $sel('department_id', $d['id']) ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></label>
  <label>Designation<select name="designation_id"><option value="">—</option>
    <?php foreach ($designations as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $sel('designation_id', $d['id']) ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></label>
  <label>Reports to<select name="manager_id"><option value="">—</option>
    <?php foreach ($managers as $m): if (($e['id'] ?? 0) == $m['id']) continue; ?><option value="<?= (int) $m['id'] ?>" <?= $sel('manager_id', $m['id']) ?>><?= e($m['name']) ?></option><?php endforeach; ?></select><?= $err('manager_id') ?></label>
  <label>Status *<select name="status">
    <?php foreach (['probation', 'active', 'resigned', 'terminated'] as $s): ?><option <?= $sel('status', $s) ?>><?= $s ?></option><?php endforeach; ?></select><?= $err('status') ?></label>

  <h3 class="full">Pay &amp; bank</h3>
  <label>Basic salary (LKR) *<input type="number" step="0.01" min="0" name="basic_salary" value="<?= $v('basic_salary', '0') ?>" required><?= $err('basic_salary') ?></label>
  <label>EPF no<input name="epf_no" value="<?= $v('epf_no') ?>"></label>
  <label>Bank<input name="bank_name" value="<?= $v('bank_name') ?>"></label>
  <label>Account no<input name="bank_account" value="<?= $v('bank_account') ?>"></label>

  <div class="full actions">
    <button class="btn btn-primary" type="submit">Save</button>
    <a class="btn" href="<?= $mode === 'create' ? '/employees' : '/employees/' . (int) $e['id'] ?>">Cancel</a>
  </div>
</form>
