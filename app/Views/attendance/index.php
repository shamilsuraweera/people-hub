<?php $title = 'Attendance'; ?>
<div class="page-head"><h1>Attendance</h1>
  <div class="actions"><?php if (can('attendance.manage')): ?><a class="btn" href="/attendance/import">Import CSV</a><?php endif; ?></div></div>
<?php if ($hasEmp): ?>
<section class="cx-card panel">
  <h2>Today</h2>
  <p>Shift starts 09:00 (15 min grace). <?php if ($today): ?>In: <strong><?= e(substr($today['clock_in'], 0, 5)) ?></strong>
     <?php if ($today['clock_out']): ?>Out: <strong><?= e(substr($today['clock_out'], 0, 5)) ?></strong> (<?= e($today['hours']) ?> h)<?php endif; ?><?php else: ?>Not clocked in yet.<?php endif; ?></p>
  <?php if (!$today || !$today['clock_out']): ?>
  <form method="post" action="/attendance/clock"><?= csrf_field() ?><button class="btn btn-primary"><?= $today ? 'Clock out' : 'Clock in' ?></button></form>
  <?php endif; ?>
</section>
<?php endif; ?>
<form class="cx-card filters" method="get"><input type="month" name="period" value="<?= e($period) ?>"><button class="btn">Show</button></form>
<?php if ($myAbsent): ?>
<section class="cx-card panel">
  <h2><?= icon('warning') ?> Unexplained absences, <?= e($period) ?></h2>
  <p class="muted">No attendance record and no approved leave on these working days. If payroll deducts absences for this month, each day costs one day's pay. Query any that are wrong<?= $periodLocked ? '' : ' before payroll is approved' ?>.</p>
  <?php foreach ($myAbsent as $d): $q = $myQueries[$d] ?? null; ?>
    <div class="absence-row">
      <strong><?= e(date('D j M', strtotime($d))) ?></strong>
      <?php if ($q): ?>
        <span><?= $q['status'] === 'open' ? status_pill('open', 'Query sent') : status_pill('approved', 'Resolved') ?> <small class="muted">"<?= e($q['note']) ?>"<?= $q['resolution'] ? ' → ' . e($q['resolution']) : '' ?></small></span>
      <?php elseif ($periodLocked): ?><small class="muted">Payroll approved, locked.</small>
      <?php else: ?>
        <form method="post" action="/attendance/absence-query" class="inline-form"><?= csrf_field() ?><input type="hidden" name="work_date" value="<?= e($d) ?>">
          <input name="note" placeholder="Why is this not an absence?" minlength="3" maxlength="255" required aria-label="Reason for <?= e($d) ?>"><button class="btn btn-sm">Query</button></form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>
<?php if ($openQueries): ?>
<section class="cx-card panel">
  <h2><?= icon('clipboard_task') ?> Open absence queries, <?= e($period) ?> <span class="sub">(<?= count($openQueries) ?>)</span></h2>
  <p class="muted">Correct the employee's attendance (or confirm the absence), then record the outcome. Payroll cannot be approved while queries are open.</p>
  <?php foreach ($openQueries as $q): ?>
    <div class="absence-row">
      <span><a href="/attendance/employee/<?= (int) $q['employee_id'] ?>?period=<?= e(substr($q['work_date'], 0, 7)) ?>"><?= e($q['name']) ?></a> <small class="muted"><?= e($q['emp_no']) ?></small><br>
        <strong><?= e(date('D j M', strtotime($q['work_date']))) ?></strong> <small class="muted">"<?= e($q['note']) ?>"</small></span>
      <form method="post" action="/attendance/absence-query/<?= (int) $q['id'] ?>/resolve" class="inline-form"><?= csrf_field() ?><input type="hidden" name="period" value="<?= e($period) ?>">
        <input name="resolution" placeholder="Outcome, e.g. attendance corrected" minlength="3" maxlength="255" required aria-label="Outcome"><button class="btn btn-sm btn-primary">Resolve</button></form>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>
<?php if ($mine): ?>
<h2>My records — <?= e($period) ?></h2>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>Date</th><th>In</th><th>Out</th><th>Hours</th><th>Status</th></tr></thead><tbody>
<?php foreach ($mine as $r): ?><tr><td><?= e($r['work_date']) ?></td><td><?= e(substr((string) $r['clock_in'], 0, 5)) ?></td><td><?= e(substr((string) $r['clock_out'], 0, 5)) ?></td><td><?= e($r['hours']) ?></td>
  <td><?= status_pill($r['status']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
<?php if ($team): ?>
<h2>Everyone — <?= e($period) ?></h2>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>ID</th><th>Name</th><th>Days present</th><th>Late</th><th>Short</th><th>Absent</th><th>Hours</th></tr></thead><tbody>
<?php foreach ($team as $t): ?><tr><td><?= e($t['emp_no']) ?></td><td><a href="/attendance/employee/<?= (int) $t['id'] ?>?period=<?= e($period) ?>"><?= e($t['name']) ?></a></td><td><?= (int) $t['days_present'] ?></td><td><?= (int) $t['late'] ?></td><td><?= (int) $t['short'] ?></td><td class="<?= ($absent[$t['id']] ?? 0) > 0 ? 'danger-text' : '' ?>"><?= (int) ($absent[$t['id']] ?? 0) ?></td><td><?= e($t['hours']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>
