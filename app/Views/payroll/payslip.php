<?php $title = 'Payslip ' . $run['period']; ?>
<div class="page-head"><a class="btn" href="javascript:history.back()">Back</a>
  <a class="btn btn-primary" href="/payroll/<?= (int) $run['id'] ?>/payslip/<?= (int) $s['employee_id'] ?>/pdf">Download PDF</a></div>
<div class="panel" style="max-width:640px"><?php require __DIR__ . '/payslip_body.php'; ?></div>
