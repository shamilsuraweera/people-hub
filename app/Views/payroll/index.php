<?php $title = 'Payroll'; ?>
<div class="page-head"><h1>Payroll</h1></div>
<form method="post" action="/payroll" class="cx-card panel inline-form"><?= csrf_field() ?>
  <label class="check">Calculate month <input type="month" name="period" value="<?= e(date('Y-m')) ?>" required></label>
  <label class="check" title="Only for months that have ended. Employees with no attendance records that month are skipped and flagged."><input type="checkbox" name="include_absences" value="1"> Deduct unexplained absences as no-pay days</label>
  <button class="btn btn-primary">Calculate / recalculate draft</button></form>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>Period</th><th>Status</th><th>Employees</th><th>Net pay</th><th>Total employer cost</th><th></th></tr></thead><tbody>
<?php foreach ($runs as $r): ?><tr><td><?= e($r['period']) ?></td><td><?= status_pill($r['status']) ?></td>
  <td><?= (int) $r['employees'] ?></td><td>LKR <?= money($r['net']) ?></td><td>LKR <?= money($r['cost']) ?></td><td><a class="btn" href="/payroll/<?= (int) $r['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$runs): ?><tr><td colspan="6" class="muted text-center">No payroll runs yet.</td></tr><?php endif; ?></tbody></table></div></div>
