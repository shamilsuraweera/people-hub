<?php $title = 'Attendance · ' . $emp['name'];
$canEdit = can('attendance.manage') && !$locked;
$fv = fn($k, $d = '') => e($edit[$k] ?? $d);
?>
<div class="page-head"><h1><?= e($emp['name']) ?> <small class="muted"><?= e($emp['emp_no']) ?></small></h1><a class="btn" href="/attendance?period=<?= e($period) ?>">Back</a></div>
<form class="cx-card filters" method="get"><input type="month" name="period" value="<?= e($period) ?>"><button class="btn">Show</button>
  <span class="muted note-inline">Unexplained absences so far: <strong class="<?= $absentDates ? 'danger-text' : '' ?>"><?= count($absentDates) ?></strong></span></form>
<?php if ($absentDates): ?><p class="muted"><small>Unexplained absence dates: <?= e(implode(', ', array_map(fn($d) => date('D j M', strtotime($d)), $absentDates))) ?>. Record attendance or leave for these days to clear them.</small></p><?php endif; ?>
<?php if ($locked): ?><div class="alert alert-error">Payroll for <?= e($period) ?> is approved, so attendance for this month is locked.</div><?php endif; ?>
<?php if ($canEdit): ?>
<form method="post" action="/attendance/employee/<?= (int) $emp['id'] ?>" class="cx-card panel grid-form"><?= csrf_field() ?>
  <h3 class="full"><?= $edit ? 'Correct record for ' . e($date) : 'Add or correct a day' ?></h3>
  <label>Date<input type="date" name="work_date" value="<?= e($date) ?>" max="<?= e(date('Y-m-d')) ?>" min="<?= e($emp['hire_date']) ?>" required></label>
  <label class="check"><input type="checkbox" name="absent" value="1" <?= $edit && $edit['status'] === 'absent' ? 'checked' : '' ?>><span>Mark as absent (no times)</span></label>
  <label>Clock in<input type="time" name="clock_in" value="<?= $fv('clock_in') ? e(substr((string) $edit['clock_in'], 0, 5)) : '' ?>"></label>
  <label>Clock out<input type="time" name="clock_out" value="<?= $edit && $edit['clock_out'] ? e(substr((string) $edit['clock_out'], 0, 5)) : '' ?>"></label>
  <label class="full">Reason for this change *<input name="reason" maxlength="255" required placeholder="e.g. Forgot to clock out, confirmed by manager"></label>
  <div class="full actions"><button class="btn btn-primary">Save</button><?php if ($edit): ?><a class="btn" href="/attendance/employee/<?= (int) $emp['id'] ?>?period=<?= e($period) ?>">Cancel</a><?php endif; ?></div>
</form>
<?php endif; ?>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>Date</th><th>In</th><th>Out</th><th>Hours</th><th>Status</th><th>Source</th><th></th></tr></thead><tbody>
<?php foreach ($records as $r): ?><tr><td><?= e($r['work_date']) ?> <small class="muted"><?= e(date('D', strtotime($r['work_date']))) ?></small></td>
  <td><?= e(substr((string) $r['clock_in'], 0, 5)) ?></td><td><?= e(substr((string) $r['clock_out'], 0, 5)) ?></td><td><?= e($r['hours']) ?></td>
  <td><?= status_pill($r['status']) ?></td><td><small class="muted"><?= e($r['source']) ?></small></td>
  <td class="row-actions"><?php if ($canEdit): ?><a class="btn btn-sm" href="/attendance/employee/<?= (int) $emp['id'] ?>?period=<?= e($period) ?>&date=<?= e($r['work_date']) ?>">Edit</a>
    <form method="post" action="/attendance/<?= (int) $r['id'] ?>/delete" data-prompt="Reason for deleting this record?" data-prompt-field="reason" data-danger><?= csrf_field() ?><input type="hidden" name="reason"><button class="btn btn-sm btn-danger">Delete</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$records): ?><tr><td colspan="7" class="muted text-center">No records this month.</td></tr><?php endif; ?></tbody></table></div></div>
