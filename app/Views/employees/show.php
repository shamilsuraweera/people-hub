<?php $title = $e['first_name'] . ' ' . $e['last_name']; ?>
<div class="page-head">
  <h1><?= e($title) ?> <span class="badge b-<?= e($e['status']) ?>"><?= e($e['status']) ?></span></h1>
  <div class="actions"><?php if (can('employees.manage')): ?><a class="btn btn-primary" href="/employees/<?= (int) $e['id'] ?>/edit">Edit</a><?php endif; ?></div>
</div>
<div class="two-col">
  <section class="panel"><h2>Employment</h2>
    <dl>
      <dt>Employee no</dt><dd><?= e($e['emp_no']) ?></dd>
      <dt>Department</dt><dd><?= e($e['department'] ?? '—') ?></dd>
      <dt>Designation</dt><dd><?= e($e['designation'] ?? '—') ?></dd>
      <dt>Reports to</dt><dd><?= e($e['manager_name'] ?? '—') ?></dd>
      <dt>Joined</dt><dd><?= e($e['hire_date']) ?></dd>
      <?php if ($e['exit_date']): ?><dt>Exit date</dt><dd><?= e($e['exit_date']) ?></dd><?php endif; ?>
    </dl>
  </section>
  <section class="panel"><h2>Contact</h2>
    <dl>
      <dt>Email</dt><dd><?= e($e['email']) ?></dd>
      <dt>Phone</dt><dd><?= e($e['phone'] ?? '—') ?></dd>
      <dt>NIC</dt><dd><?= e($e['nic'] ?? '—') ?></dd>
      <dt>Date of birth</dt><dd><?= e($e['dob'] ?? '—') ?></dd>
      <dt>Address</dt><dd><?= e($e['address'] ?? '—') ?></dd>
    </dl>
  </section>
  <?php if ($showPay): ?>
  <section class="panel"><h2>Pay &amp; bank</h2>
    <dl>
      <dt>Basic salary</dt><dd>LKR <?= money($e['basic_salary']) ?></dd>
      <dt>EPF no</dt><dd><?= e($e['epf_no'] ?? '—') ?></dd>
      <dt>Bank</dt><dd><?= e($e['bank_name'] ?? '—') ?> <?= e($e['bank_account'] ?? '') ?></dd>
    </dl>
  </section>
  <?php endif; ?>
</div>
