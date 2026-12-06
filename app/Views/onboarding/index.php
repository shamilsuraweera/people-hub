<?php $title = 'Onboarding'; ?>
<div class="page-head"><h1>Onboarding</h1></div>
<?php foreach ($groups as $g): $total = count($g['tasks']); $pct = (int) round($g['done'] / $total * 100); ?>
<section class="panel">
  <div class="page-head" style="margin-bottom:.5rem"><h2 style="margin:0"><?= e($g['name']) ?> <small class="muted"><?= e($g['emp_no']) ?></small></h2>
    <span class="muted"><?= (int) $g['done'] ?>/<?= $total ?> done</span></div>
  <div class="bar" style="margin-bottom:.75rem"><i style="width:<?= $pct ?>%"></i></div>
  <table class="table"><tbody>
  <?php foreach ($g['tasks'] as $t): $late = $t['status'] === 'open' && $t['due_date'] < $today; ?>
    <tr><td><?= $t['status'] === 'done' ? '✔' : '○' ?> <?= e($t['title']) ?></td><td><?= e($t['assignee']) ?></td>
      <td class="<?= $late ? 'late' : '' ?>">Due <?= e($t['due_date']) ?><?= $late ? ' (overdue)' : '' ?></td>
      <td><?php if ($t['status'] === 'open'): ?><form method="post" action="/onboarding/tasks/<?= (int) $t['id'] ?>/complete"><?= csrf_field() ?><button class="btn">Mark done</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table>
</section>
<?php endforeach; if (!$groups): ?><p class="muted"><?= $all ? 'No onboarding checklists yet. New employees get one automatically.' : 'No onboarding tasks assigned to you.' ?></p><?php endif; ?>
