<h1>Payslip — <?= e($run['period']) ?></h1>
<p><strong><?= e($s['first_name'] . ' ' . $s['last_name']) ?></strong> (<?= e($s['emp_no']) ?>)<br>
<?= e($s['designation'] ?? '') ?> · <?= e($s['department'] ?? '') ?><br>EPF no: <?= e($s['epf_no'] ?? '—') ?></p>
<table>
<tr><th>Earnings</th><th class="r">LKR</th></tr>
<tr><td>Basic salary</td><td class="r"><?= money($s['basic']) ?></td></tr>
<?php if ((float) $s['no_pay_amount'] > 0): ?><tr><td>No-pay deduction (<?= e($s['no_pay_days']) ?> days<?= (float) ($s['absent_days'] ?? 0) > 0 ? ', of which ' . e($s['absent_days']) . ' unexplained absence' : '' ?>)</td><td class="r">-<?= money($s['no_pay_amount']) ?></td></tr><?php endif; ?>
<tr><td>Allowances</td><td class="r"><?= money($s['allowances']) ?></td></tr>
<tr><th>Gross pay</th><th class="r"><?= money($s['gross']) ?></th></tr>
<tr><th>Deductions</th><th class="r"></th></tr>
<tr><td>EPF (employee 8%)</td><td class="r"><?= money($s['epf_employee']) ?></td></tr>
<tr><td>APIT (income tax)</td><td class="r"><?= money($s['apit']) ?></td></tr>
<tr><td>Other deductions</td><td class="r"><?= money($s['other_deductions']) ?></td></tr>
<tr><th>Net pay</th><th class="r"><?= money($s['net']) ?></th></tr>
</table>
<p style="margin-top:12px"><small>Employer contributions (not deducted from you): EPF 12% <?= money($s['epf_employer']) ?> · ETF 3% <?= money($s['etf_employer']) ?></small></p>
<?php if ($run['status'] === 'draft' && empty($pdf)): ?><p><strong>DRAFT</strong> — not yet approved.</p><?php endif; ?>
