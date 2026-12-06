<?php $title = 'Holidays'; $mg = can('holidays.manage'); ?>
<div class="page-head"><h1>Holidays <?= (int) $year ?></h1>
  <div class="actions"><a class="btn" href="?year=<?= $year - 1 ?>">← <?= $year - 1 ?></a><a class="btn" href="?year=<?= $year + 1 ?>"><?= $year + 1 ?> →</a></div></div>
<?php if ($report): ?><div class="cx-card panel"><strong><?= (int) $report['added'] ?></strong> added, <strong><?= (int) $report['skipped'] ?></strong> already existed, <strong><?= count($report['errors']) ?></strong> rejected.
  <?php foreach ($report['errors'] as $er): ?><br><small class="err">Line <?= (int) $er['line'] ?>: <?= e($er['msg']) ?></small><?php endforeach; ?></div><?php endif; ?>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>Date</th><th>Day</th><th>Holiday</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $h): $dow = date('D', strtotime($h['holiday_date'])); $wk = in_array($dow, ['Sat', 'Sun'], true); ?>
  <tr><td><?= e($h['holiday_date']) ?></td><td><?= e($dow) ?><?= $wk ? ' <small class="muted">(weekend, no extra effect)</small>' : '' ?></td><td><?= e($h['name']) ?></td>
    <td><?php if ($mg): ?><form method="post" action="/holidays/<?= (int) $h['id'] ?>/delete" data-confirm="Remove this holiday?" data-danger><?= csrf_field() ?><button class="btn btn-sm btn-danger">Remove</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="4" class="muted text-center">No holidays recorded for <?= (int) $year ?>.</td></tr><?php endif; ?></tbody></table></div></div>
<?php if ($mg): ?>
<form method="post" action="/holidays" class="cx-card panel inline-form"><?= csrf_field() ?>
  <input type="date" name="holiday_date" value="<?= e($year . '-01-01') ?>" required><input name="name" placeholder="Holiday name" maxlength="100" required><button class="btn btn-primary">Add holiday</button></form>
<form method="post" action="/holidays/import" enctype="multipart/form-data" class="cx-card panel inline-form"><?= csrf_field() ?>
  <span class="muted">Bulk load a published list: CSV with columns <code>date,name</code> (existing dates are skipped).</span>
  <input type="file" name="file" accept=".csv,text/csv" required><button class="btn">Import</button></form>
<p class="muted"><small>Adding or removing a holiday re-counts pending leave requests that cover it. Approved leave is never changed. Months with approved payroll are locked.</small></p>
<?php endif; ?>
