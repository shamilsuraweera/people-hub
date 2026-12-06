<?php $title = 'Payroll'; ?>
<div class="page-head"><h1>Payroll</h1></div>
<form method="post" action="/payroll" class="panel inline-form"><?= csrf_field() ?>
  <label style="flex-direction:row;align-items:center;gap:.5rem">Calculate month <input type="month" name="period" value="<?= e(date('Y-m')) ?>" required style="width:auto"></label>
  <label style="flex-direction:row;align-items:center;gap:.4rem" title="Only for months that have ended. Employees with no attendance records that month are skipped and flagged."><input type="checkbox" name="include_absences" value="1" style="width:auto"> Deduct unexplained absences as no-pay days</label>
  <button class="btn btn-primary">Calculate / recalculate draft</button></form>
<div class="table-wrap"><table class="table"><thead><tr><th>Period</th><th>Status</th><th>Employees</th><th>Net pay</th><th>Total employer cost</th><th></th></tr></thead><tbody>
<?php foreach ($runs as $r): ?><tr><td><?= e($r['period']) ?></td><td><span class="badge b-<?= $r['status'] === 'draft' ? 'probation' : 'active' ?>"><?= e($r['status']) ?></span></td>
  <td><?= (int) $r['employees'] ?></td><td>LKR <?= money($r['net']) ?></td><td>LKR <?= money($r['cost']) ?></td><td><a class="btn" href="/payroll/<?= (int) $r['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$runs): ?><tr><td colspan="6" class="muted center">No payroll runs yet.</td></tr><?php endif; ?></tbody></table></div>
