<?php $title = 'Payroll ' . $run['period'];
$cols = ['basic' => 'Basic', 'allowances' => 'Allow.', 'no_pay_amount' => 'No-pay', 'gross' => 'Gross', 'epf_employee' => 'EPF 8%', 'apit' => 'APIT', 'other_deductions' => 'Other ded.', 'net' => 'Net']; ?>
<div class="page-head"><h1>Payroll <?= e($run['period']) ?> <span class="badge b-<?= $run['status'] === 'draft' ? 'probation' : 'active' ?>"><?= e($run['status']) ?></span></h1>
  <div class="actions">
    <a class="btn" href="/payroll">Back</a>
    <?php if ($run['status'] !== 'draft'): ?><a class="btn" href="/payroll/<?= (int) $run['id'] ?>/bank">Bank file (CSV)</a><?php endif; ?>
    <?php if ($run['status'] === 'draft'): ?>
      <?php if ((int) $run['created_by'] === (int) $me): ?><span class="muted" style="align-self:center">Another user must approve this run.</span>
      <?php else: ?><form method="post" action="/payroll/<?= (int) $run['id'] ?>/approve"><?= csrf_field() ?><button class="btn btn-primary">Approve</button></form><?php endif; ?>
    <?php elseif ($run['status'] === 'approved'): ?><form method="post" action="/payroll/<?= (int) $run['id'] ?>/lock"><?= csrf_field() ?><button class="btn btn-primary">Lock</button></form><?php endif; ?>
  </div></div>
<div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>Employee</th><?php foreach ($cols as $c): ?><th class="r"><?= e($c) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
<?php foreach ($slips as $s): ?><tr><td><?= e($s['emp_no']) ?></td><td><?= e($s['name']) ?><?php if ((float) $s['no_pay_days'] > 0): ?><br><small class="muted"><?= e($s['no_pay_days']) ?> no-pay day(s)</small><?php endif; ?></td>
  <?php foreach (array_keys($cols) as $k): ?><td class="r"><?= money($s[$k]) ?></td><?php endforeach; ?>
  <td><a href="/payroll/<?= (int) $run['id'] ?>/payslip/<?= (int) $s['employee_id'] ?>">Payslip</a></td></tr>
<?php endforeach; ?></tbody>
<tfoot><tr><th colspan="2">Totals</th><?php foreach (array_keys($cols) as $k): ?><th class="r"><?= money($totals[$k]) ?></th><?php endforeach; ?><th></th></tr>
<tr><td colspan="2" class="muted">Employer EPF 12% / ETF 3%</td><td colspan="9" class="muted"><?= money($totals['epf_employer']) ?> / <?= money($totals['etf_employer']) ?></td></tr></tfoot></table></div>
