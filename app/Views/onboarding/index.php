<?php $title = 'Onboarding'; ?>
<div class="page-head"><h1>Onboarding</h1></div>
<?php foreach ($groups as $g): $total = count($g['tasks']); $pct = (int) round($g['done'] / $total * 100); ?>
<section class="cx-card panel">
  <div class="page-head"><h2><?= e($g['name']) ?> <small class="muted"><?= e($g['emp_no']) ?></small></h2>
    <span class="muted"><?= (int) $g['done'] ?>/<?= $total ?> done</span></div>
  <div class="bar"><i style="width:<?= $pct ?>%"></i></div>
  <table class="table"><tbody>
  <?php foreach ($g['tasks'] as $t): $late = $t['status'] === 'open' && $t['due_date'] < $today; ?>
    <tr><td><?= icon($t['status'] === 'done' ? 'checkmark_circle' : 'clock', $t['status'] === 'done') ?> <?= e($t['title']) ?></td><td><?= e($t['assignee']) ?></td>
      <td class="<?= $late ? 'danger-text' : '' ?>">Due <?= e($t['due_date']) ?><?= $late ? ' (overdue)' : '' ?></td>
      <td><?php if ($t['status'] === 'open'): ?><form method="post" action="/onboarding/tasks/<?= (int) $t['id'] ?>/complete"><?= csrf_field() ?><button class="btn btn-sm btn-soft">Mark done</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table>
</section>
<?php endforeach; if (!$groups): ?><div class="cx-card empty"><h3>Nothing here</h3><p><?= $all ? 'No onboarding checklists yet. New employees get one automatically.' : 'No onboarding tasks assigned to you.' ?></p></div><?php endif; ?>
