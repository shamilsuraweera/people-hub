<?php $title = 'My payslips'; ?>
<div class="page-head"><h1>My payslips</h1></div>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>Period</th><th class="num">Gross</th><th class="num">Net</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['period']) ?></td><td class="num"><?= money($r['gross']) ?></td><td class="num"><?= money($r['net']) ?></td>
  <td><a href="/payroll/<?= (int) $r['run_id'] ?>/payslip/<?= (int) $emp ?>">View</a> · <a href="/payroll/<?= (int) $r['run_id'] ?>/payslip/<?= (int) $emp ?>/pdf">PDF</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="4" class="muted text-center">No approved payslips yet.</td></tr><?php endif; ?></tbody></table></div></div>
