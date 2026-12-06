<?php $title = 'My payslips'; ?>
<div class="page-head"><h1>My payslips</h1></div>
<div class="table-wrap"><table class="table"><thead><tr><th>Period</th><th class="r">Gross</th><th class="r">Net</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['period']) ?></td><td class="r"><?= money($r['gross']) ?></td><td class="r"><?= money($r['net']) ?></td>
  <td><a href="/payroll/<?= (int) $r['run_id'] ?>/payslip/<?= (int) $emp ?>">View</a> · <a href="/payroll/<?= (int) $r['run_id'] ?>/payslip/<?= (int) $emp ?>/pdf">PDF</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="4" class="muted center">No approved payslips yet.</td></tr><?php endif; ?></tbody></table></div>
