<?php $title = 'Dashboard'; ?>
<div class="page-head"><h1>Welcome, <?= e(explode(' ', $user['name'])[0]) ?></h1></div>
<?php if ($holidays): ?><p class="muted"><?= icon('calendar_star') ?> Upcoming holidays: <?php foreach ($holidays as $i => $h): ?><?= $i ? ' · ' : '' ?><strong><?= e(date('D j M', strtotime($h['holiday_date']))) ?></strong> <?= e($h['name']) ?><?php endforeach; ?></p><?php endif; ?>
<?php if ($showStats): ?>
<div class="stat-grid">
  <div class="cx-tint stat hue-people"><span class="k">Headcount <?= icon('people') ?></span><span class="v"><?= (int) $stats['headcount'] ?></span><span class="s">active and on probation</span></div>
  <div class="cx-tint stat hue-admin"><span class="k">Departments <?= icon('building') ?></span><span class="v"><?= (int) $stats['departments'] ?></span></div>
  <div class="cx-tint stat hue-attendance"><span class="k">On probation <?= icon('clock') ?></span><span class="v"><?= (int) $stats['probation'] ?></span></div>
  <div class="cx-tint stat hue-leave"><span class="k">Joined last 30 days <?= icon('person_add') ?></span><span class="v"><?= (int) $stats['new_30d'] ?></span></div>
</div>
<section class="cx-card panel" data-chart>
  <h2>Headcount by department</h2>
  <?php $max = max(1, ...array_column($byDept, 'n')); foreach ($byDept as $d): ?>
    <div class="bar-row"><span><?= e($d['name']) ?></span>
      <div class="bar"><i style="width:<?= (int) round($d['n'] / $max * 100) ?>%"></i></div><b class="tabular"><?= (int) $d['n'] ?></b></div>
  <?php endforeach; ?>
</section>
<?php else: ?>
<div class="cx-card panel empty"><h3>Your workspace</h3><p>Use the menu to open your profile, leave, attendance and payslips.</p></div>
<?php endif; ?>
