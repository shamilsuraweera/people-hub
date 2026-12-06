<?php $title = 'Dashboard'; ?>
<h1>Welcome, <?= e(explode(' ', $user['name'])[0]) ?></h1>
<?php if ($holidays): ?><p class="muted">Upcoming holidays: <?php foreach ($holidays as $i => $h): ?><?= $i ? ' · ' : '' ?><strong><?= e(date('D j M', strtotime($h['holiday_date']))) ?></strong> <?= e($h['name']) ?><?php endforeach; ?></p><?php endif; ?>
<?php if ($showStats): ?>
<div class="cards">
  <div class="card"><span class="k">Headcount</span><span class="v"><?= $stats['headcount'] ?></span></div>
  <div class="card"><span class="k">Departments</span><span class="v"><?= $stats['departments'] ?></span></div>
  <div class="card"><span class="k">On probation</span><span class="v"><?= $stats['probation'] ?></span></div>
  <div class="card"><span class="k">Joined last 30 days</span><span class="v"><?= $stats['new_30d'] ?></span></div>
</div>
<section class="panel">
  <h2>Headcount by department</h2>
  <?php $max = max(1, ...array_column($byDept, 'n')); foreach ($byDept as $d): ?>
    <div class="bar-row"><span><?= e($d['name']) ?></span>
      <div class="bar"><i style="width:<?= (int) round($d['n'] / $max * 100) ?>%"></i></div><b><?= (int) $d['n'] ?></b></div>
  <?php endforeach; ?>
</section>
<?php else: ?>
<p class="muted">Use the menu to view your profile.</p>
<?php endif; ?>
