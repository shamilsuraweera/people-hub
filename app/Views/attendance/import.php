<?php $title = 'Import attendance'; ?>
<div class="page-head"><h1>Import attendance</h1><a class="btn" href="/attendance">Back</a></div>
<?php if ($report): ?>
<div class="cx-card panel"><h2>Result</h2><p><strong><?= (int) $report['imported'] ?></strong> rows imported, <strong><?= count($report['errors']) ?></strong> rejected.</p>
<?php if ($report['errors']): ?><table class="table"><thead><tr><th>Line</th><th>Problem</th></tr></thead><tbody>
<?php foreach ($report['errors'] as $er): ?><tr><td><?= (int) $er['line'] ?></td><td><?= e($er['msg']) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
<?php endif; ?>
<form method="post" action="/attendance/import" enctype="multipart/form-data" class="cx-card panel stack"><?= csrf_field() ?>
  <p>Biometric export as CSV with columns <code>emp_no, date, clock_in, clock_out</code> (dates <code>YYYY-MM-DD</code>, times <code>HH:MM</code>). Existing rows for the same employee and date are overwritten.</p>
  <input type="file" name="file" accept=".csv,text/csv" required><div><button class="btn btn-primary">Import</button></div>
</form>
