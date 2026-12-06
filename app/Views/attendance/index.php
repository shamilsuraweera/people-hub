<?php $title = 'Attendance'; ?>
<div class="page-head"><h1>Attendance</h1>
  <div class="actions"><?php if (can('attendance.manage')): ?><a class="btn" href="/attendance/import">Import CSV</a><?php endif; ?></div></div>
<?php if ($hasEmp): ?>
<section class="panel">
  <h2>Today</h2>
  <p>Shift starts 09:00 (15 min grace). <?php if ($today): ?>In: <strong><?= e(substr($today['clock_in'], 0, 5)) ?></strong>
     <?php if ($today['clock_out']): ?>Out: <strong><?= e(substr($today['clock_out'], 0, 5)) ?></strong> (<?= e($today['hours']) ?> h)<?php endif; ?><?php else: ?>Not clocked in yet.<?php endif; ?></p>
  <?php if (!$today || !$today['clock_out']): ?>
  <form method="post" action="/attendance/clock"><?= csrf_field() ?><button class="btn btn-primary"><?= $today ? 'Clock out' : 'Clock in' ?></button></form>
  <?php endif; ?>
</section>
<?php endif; ?>
<form class="filters" method="get"><input type="month" name="period" value="<?= e($period) ?>"><button class="btn">Show</button></form>
<?php if ($mine): ?>
<h2>My records — <?= e($period) ?></h2>
<div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>In</th><th>Out</th><th>Hours</th><th>Status</th></tr></thead><tbody>
<?php foreach ($mine as $r): ?><tr><td><?= e($r['work_date']) ?></td><td><?= e(substr((string) $r['clock_in'], 0, 5)) ?></td><td><?= e(substr((string) $r['clock_out'], 0, 5)) ?></td><td><?= e($r['hours']) ?></td>
  <td><span class="badge b-<?= e($r['status'] === 'late' ? 'probation' : ($r['status'] === 'present' ? 'active' : 'resigned')) ?>"><?= e($r['status']) ?></span></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php if ($team): ?>
<h2 style="margin-top:1.5rem">Everyone — <?= e($period) ?></h2>
<div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>Name</th><th>Days present</th><th>Late</th><th>Short</th><th>Absent</th><th>Hours</th></tr></thead><tbody>
<?php foreach ($team as $t): ?><tr><td><?= e($t['emp_no']) ?></td><td><a href="/attendance/employee/<?= (int) $t['id'] ?>?period=<?= e($period) ?>"><?= e($t['name']) ?></a></td><td><?= (int) $t['days_present'] ?></td><td><?= (int) $t['late'] ?></td><td><?= (int) $t['short'] ?></td><td class="<?= ($absent[$t['id']] ?? 0) > 0 ? 'late' : '' ?>"><?= (int) ($absent[$t['id']] ?? 0) ?></td><td><?= e($t['hours']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
