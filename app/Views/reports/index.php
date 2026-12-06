<?php $title = 'Reports';
$maxHead = max(1, ...array_column($headcount, 'headcount') ?: [1]);
$maxMove = max(1, ...array_merge(array_column($movements, 'hires'), array_column($movements, 'exits')));
$maxCost = $payroll ? max(1, ...array_column($payroll, 'total_cost')) : 1;
?>
<div class="page-head"><h1>Reports</h1></div>
<div class="cards">
  <div class="card"><span class="k">Headcount</span><span class="v"><?= array_sum(array_column($headcount, 'headcount')) ?></span></div>
  <div class="card"><span class="k">12-month attrition</span><span class="v"><?= e($attrition) ?>%</span></div>
</div>

<section class="panel"><div class="page-head" style="margin-bottom:.5rem"><h2 style="margin:0">Headcount by department</h2><a class="btn" href="/reports/headcount/export">Excel</a></div>
<?php foreach ($headcount as $h): ?>
  <div class="bar-row"><span><?= e($h['department']) ?></span><div class="bar"><i style="width:<?= (int) round($h['headcount'] / $maxHead * 100) ?>%"></i></div><b><?= (int) $h['headcount'] ?></b></div>
<?php endforeach; ?></section>

<section class="panel"><div class="page-head" style="margin-bottom:.5rem"><h2 style="margin:0">Hires vs exits (12 months)</h2><a class="btn" href="/reports/movements/export">Excel</a></div>
<div class="columns" role="img" aria-label="Hires and exits per month">
<?php foreach ($movements as $m): ?>
  <div class="col"><div class="pair">
    <i class="hire" style="height:<?= (int) round($m['hires'] / $maxMove * 100) ?>%" title="Hires <?= (int) $m['hires'] ?>"></i>
    <i class="exit" style="height:<?= (int) round($m['exits'] / $maxMove * 100) ?>%" title="Exits <?= (int) $m['exits'] ?>"></i></div>
    <small><?= e(substr($m['period'], 5)) ?></small></div>
<?php endforeach; ?></div>
<p class="muted"><span class="dot hire"></span> Hires <span class="dot exit"></span> Exits</p></section>

<section class="panel"><div class="page-head" style="margin-bottom:.5rem"><h2 style="margin:0">Leave utilisation <?= (int) $year ?></h2><a class="btn" href="/reports/leave/export">Excel</a></div>
<table class="table"><thead><tr><th>Type</th><th class="r">Entitled</th><th class="r">Used</th><th>Utilisation</th></tr></thead><tbody>
<?php foreach ($leave as $l): ?><tr><td><?= e($l['leave_type']) ?></td><td class="r"><?= e($l['entitled']) ?></td><td class="r"><?= e($l['used']) ?></td>
  <td><?php if ($l['utilisation_pct'] !== null): ?><div class="bar"><i style="width:<?= min(100, (int) round($l['utilisation_pct'])) ?>%"></i></div><small><?= e($l['utilisation_pct']) ?>%</small><?php else: ?><small class="muted">n/a</small><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></section>

<?php if ($payroll !== null): ?>
<section class="panel"><div class="page-head" style="margin-bottom:.5rem"><h2 style="margin:0">Payroll cost (approved runs)</h2><a class="btn" href="/reports/payroll/export">Excel</a></div>
<?php foreach ($payroll as $p): ?>
  <div class="bar-row" style="grid-template-columns:90px 1fr 120px"><span><?= e($p['period']) ?></span><div class="bar"><i style="width:<?= (int) round($p['total_cost'] / $maxCost * 100) ?>%"></i></div><b>LKR <?= money($p['total_cost']) ?></b></div>
<?php endforeach; if (!$payroll): ?><p class="muted">No approved payroll runs yet.</p><?php endif; ?></section>
<?php endif; ?>
<p><a class="btn" href="/reports/attendance/export?period=<?= e(date('Y-m')) ?>">Attendance this month (Excel)</a></p>
