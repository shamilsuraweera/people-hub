<?php $title = 'Import employees'; ?>
<div class="page-head"><h1>Import employees</h1><a class="btn" href="/employees">Back</a></div>
<?php if ($report): ?>
<div class="cx-card panel">
  <h2>Result</h2>
  <p><strong><?= (int) $report['imported'] ?></strong> imported, <strong><?= count($report['errors']) ?></strong> rejected.</p>
  <?php if ($report['errors']): ?>
  <table class="table"><thead><tr><th>Line</th><th>Problem</th></tr></thead><tbody>
    <?php foreach ($report['errors'] as $er): ?><tr><td><?= (int) $er['line'] ?></td><td><?= e($er['msg']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div>
<?php endif; ?>
<form method="post" action="/employees/import" enctype="multipart/form-data" class="cx-card panel stack">
  <?= csrf_field() ?>
  <p>CSV columns: <code>emp_no, first_name, last_name, email, hire_date, basic_salary</code> (required) plus <code>nic, phone, department, designation</code>.
     Valid rows are imported; invalid rows are listed with the reason. <a href="/employees/import/template">Download template</a></p>
  <input type="file" name="file" accept=".csv,text/csv" required>
  <div><button class="btn btn-primary" type="submit">Import</button></div>
</form>
