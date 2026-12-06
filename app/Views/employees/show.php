<?php $title = $e['first_name'] . ' ' . $e['last_name']; ?>
<div class="page-head">
  <h1><?= e($title) ?> <?= status_pill($e['status']) ?></h1>
  <div class="actions"><?php if (can('employees.manage')): ?><a class="btn btn-primary" href="/employees/<?= (int) $e['id'] ?>/edit">Edit</a><?php endif; ?></div>
</div>
<div class="two-col">
  <section class="cx-card panel"><h2>Employment</h2>
    <dl class="kv">
      <dt>Employee no</dt><dd><?= e($e['emp_no']) ?></dd>
      <dt>Department</dt><dd><?= e($e['department'] ?? '—') ?></dd>
      <dt>Designation</dt><dd><?= e($e['designation'] ?? '—') ?></dd>
      <dt>Reports to</dt><dd><?php if (!empty($e['manager_id']) && !empty($e['manager_name']) && can('employees.view')): ?><a href="/employees/<?= (int) $e['manager_id'] ?>" data-drawer data-title="<?= e($e['manager_name']) ?>"><?= e($e['manager_name']) ?></a><?php else: ?><?= e($e['manager_name'] ?? '—') ?><?php endif; ?></dd>
      <dt>Joined</dt><dd><?= e($e['hire_date']) ?></dd>
      <?php if ($e['exit_date']): ?><dt>Exit date</dt><dd><?= e($e['exit_date']) ?></dd><?php endif; ?>
    </dl>
  </section>
  <section class="cx-card panel"><h2>Contact</h2>
    <dl class="kv">
      <dt>Email</dt><dd><?= e($e['email']) ?></dd>
      <dt>Phone</dt><dd><?= e($e['phone'] ?? '—') ?></dd>
      <dt>NIC</dt><dd><?= e($e['nic'] ?? '—') ?></dd>
      <dt>Date of birth</dt><dd><?= e($e['dob'] ?? '—') ?></dd>
      <dt>Address</dt><dd><?= e($e['address'] ?? '—') ?></dd>
    </dl>
  </section>
  <?php if ($showPay): ?>
  <section class="cx-card panel"><h2>Pay &amp; bank</h2>
    <dl class="kv">
      <dt>Basic salary</dt><dd>LKR <?= money($e['basic_salary']) ?></dd>
      <dt>EPF no</dt><dd><?= e($e['epf_no'] ?? '—') ?></dd>
      <dt>Bank</dt><dd><?= e($e['bank_name'] ?? '—') ?> <?= e($e['bank_account'] ?? '') ?></dd>
    </dl>
  </section>
  <?php endif; ?>
  <?php if (can('payroll.manage')): ?>
  <section class="cx-card panel"><h2>Allowances &amp; deductions</h2>
    <table class="table"><tbody>
    <?php foreach ($components as $c): ?>
      <tr><td><?= e($c['name']) ?> <?= status_pill($c['type'], $c['type']) ?></td><td class="num"><?= money($c['amount']) ?></td>
        <td><form method="post" action="/employees/<?= (int) $e['id'] ?>/components/<?= (int) $c['id'] ?>/delete"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Remove</button></form></td></tr>
    <?php endforeach; if (!$components): ?><tr><td class="muted">None</td></tr><?php endif; ?>
    </tbody></table>
    <form method="post" action="/employees/<?= (int) $e['id'] ?>/components" class="inline-form"><?= csrf_field() ?>
      <select name="type"><option>allowance</option><option>deduction</option></select>
      <input name="name" placeholder="Name" required><input name="amount" type="number" step="0.01" min="0" placeholder="Amount" required>
      <button class="btn btn-primary">Add</button></form>
  </section>
  <?php endif; ?>
  <?php if ($canDocs): ?>
  <section class="cx-card panel"><h2>Documents</h2>
    <table class="table"><tbody>
    <?php foreach ($documents as $d): ?><tr><td><a href="/documents/<?= (int) $d['id'] ?>/download"><?= e($d['title']) ?></a><br><small class="muted"><?= e($d['original_name']) ?> · <?= e(number_format($d['size'] / 1024, 0)) ?> KB · <?= e($d['created_at']) ?></small></td>
      <td><?php if (can('employees.manage')): ?><form method="post" action="/documents/<?= (int) $d['id'] ?>/delete" data-confirm="Delete this document?" data-danger><?= csrf_field() ?><button class="btn btn-sm btn-danger">Delete</button></form><?php endif; ?></td></tr>
    <?php endforeach; if (!$documents): ?><tr><td class="muted">No documents.</td></tr><?php endif; ?></tbody></table>
    <?php if (can('employees.manage')): ?>
    <form method="post" action="/employees/<?= (int) $e['id'] ?>/documents" enctype="multipart/form-data" class="inline-form"><?= csrf_field() ?>
      <input name="title" placeholder="Title, e.g. Signed contract" required maxlength="120"><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.docx" required>
      <button class="btn btn-primary">Upload</button></form><small class="muted">PDF, JPG, PNG or DOCX, up to 5 MB.</small>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>
