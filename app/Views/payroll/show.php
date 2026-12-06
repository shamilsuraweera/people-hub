<?php $title = 'Payroll ' . $run['period'];
$cols = ['basic' => 'Basic', 'allowances' => 'Allow.', 'no_pay_amount' => 'No-pay', 'gross' => 'Gross', 'epf_employee' => 'EPF 8%', 'apit' => 'APIT', 'other_deductions' => 'Other ded.', 'net' => 'Net']; ?>
<div class="page-head"><h1>Payroll <?= e($run['period']) ?> <?= status_pill($run['status']) ?></h1>
  <div class="actions">
    <a class="btn" href="/payroll">Back</a>
    <?php if ($run['status'] !== 'draft'): ?><a class="btn" href="/payroll/<?= (int) $run['id'] ?>/bank">Bank file (CSV)</a><?php endif; ?>
    <?php if ($run['status'] === 'draft'): ?>
      <?php if ((int) $run['created_by'] === (int) $me): ?><span class="muted">Another user must approve this run.</span>
      <?php else: ?><form method="post" action="/payroll/<?= (int) $run['id'] ?>/approve"><?= csrf_field() ?><button class="btn btn-primary">Approve</button></form><?php endif; ?>
    <?php elseif ($run['status'] === 'approved'): ?><form method="post" action="/payroll/<?= (int) $run['id'] ?>/lock"><?= csrf_field() ?><button class="btn btn-primary">Lock</button></form><?php endif; ?>
  </div></div>
<?php if ($run['include_absences'] && $run['status'] === 'draft'): $openQ = \App\Services\AbsenceService::openCount($run['period']); ?>
<div class="cx-card panel">
  <form method="post" action="/payroll/<?= (int) $run['id'] ?>/absence-notice" class="inline-form"><?= csrf_field() ?>
    <button class="btn"><?= icon('mail') ?><?= $run['absence_notice_at'] ? 'Re-send absence notice' : 'Notify employees of absence deductions' ?></button>
    <span class="muted note-inline"><?= $run['absence_notice_at'] ? 'Last sent ' . e($run['absence_notice_at']) . '. ' : 'Employees can then query a day before you approve. ' ?>
      <?php if ($openQ): ?><a href="/attendance?period=<?= e($run['period']) ?>"><strong class="danger-text"><?= $openQ ?> open quer<?= $openQ === 1 ? 'y' : 'ies' ?></strong></a> block approval.<?php else: ?>No open queries.<?php endif; ?></span>
  </form>
</div>
<?php endif; ?>
<?php if ($run['include_absences']): ?>
<div class="cx-card panel"><strong>Unexplained absences are deducted in this run.</strong>
  <?= (int) $abs['people'] ?> employee(s), <?= e($abs['days']) ?> day(s), LKR <?= money($abs['amount']) ?> (basic ÷ 30 per day).
  <?php if ($abs['skipped']): ?><br><span class="danger-text">Not evaluated, no attendance data this month:</span> <?= e(implode(', ', $abs['skipped'])) ?>.<?php endif; ?>
  <?php if ($run['status'] === 'draft'): ?><br><small class="muted">Wrong? Correct the employee's attendance (Attendance → click the name) or record leave, then recalculate this draft. Approved months are locked.</small><?php endif; ?></div>
<?php endif; ?>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>ID</th><th>Employee</th><?php foreach ($cols as $c): ?><th class="num"><?= e($c) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
<?php foreach ($slips as $s): ?><tr><td><?= e($s['emp_no']) ?></td><td><?= e($s['name']) ?><?php if ((float) $s['no_pay_days'] > 0): ?><br><small class="muted"><?= e($s['no_pay_days']) ?> no-pay day(s)<?= (float) ($s['absent_days'] ?? 0) > 0 ? ' (' . e($s['absent_days']) . ' unexplained absence)' : '' ?></small><?php endif; ?><?php if ($run['include_absences'] && $s['absent_days'] === null): ?><br><small class="danger-text">no attendance data, absences not evaluated</small><?php endif; ?></td>
  <?php foreach (array_keys($cols) as $k): ?><td class="num"><?= money($s[$k]) ?></td><?php endforeach; ?>
  <td><a href="/payroll/<?= (int) $run['id'] ?>/payslip/<?= (int) $s['employee_id'] ?>">Payslip</a></td></tr>
<?php endforeach; ?></tbody>
<tfoot><tr><th colspan="2">Totals</th><?php foreach (array_keys($cols) as $k): ?><th class="num"><?= money($totals[$k]) ?></th><?php endforeach; ?><th></th></tr>
<tr><td colspan="2" class="muted">Employer EPF 12% / ETF 3%</td><td colspan="9" class="muted"><?= money($totals['epf_employer']) ?> / <?= money($totals['etf_employer']) ?></td></tr></tfoot></table></div></div>
