<?php $title = 'My leave'; ?>
<div class="page-head"><h1>My leave <small class="muted"><?= (int) $year ?></small></h1>
  <a class="btn btn-primary" href="/leave/new">+ Request leave</a></div>
<div class="stat-grid">
  <?php foreach ($balances as $b): ?>
  <div class="cx-tint stat"><span class="k"><?= e($b['name']) ?></span>
    <span class="v"><?= $b['available'] === null ? e($b['used']) : e($b['available']) ?></span>
    <small class="muted"><?= $b['available'] === null ? 'days taken' : 'available of ' . e($b['entitled']) . ' (used ' . e($b['used']) . ')' ?></small></div>
  <?php endforeach; ?>
</div>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table">
  <thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Status</th><th>Comments</th><th></th></tr></thead><tbody>
  <?php foreach ($requests as $r): ?>
  <tr><td><?= e($r['type']) ?></td><td><?= e($r['start_date']) ?> → <?= e($r['end_date']) ?></td><td><?= e($r['days']) ?></td>
    <td><?= status_pill($r['status']) ?></td>
    <td><small><?= e($r['manager_comment'] ?? '') ?> <?= e($r['hr_comment'] ?? '') ?></small></td>
    <td><?php if (in_array($r['status'], ['pending_manager', 'pending_hr'], true)): ?>
      <form method="post" action="/leave/<?= (int) $r['id'] ?>/cancel" data-confirm="Cancel this leave request?" data-danger><?= csrf_field() ?><button class="btn btn-sm">Cancel request</button></form><?php endif; ?></td></tr>
  <?php endforeach; if (!$requests): ?><tr><td colspan="6" class="muted text-center">No requests yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
