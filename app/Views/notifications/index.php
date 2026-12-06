<?php $title = 'Notifications'; ?>
<div class="page-head"><h1>Notifications</h1>
  <form method="post" action="/notifications/read"><?= csrf_field() ?><button class="btn">Mark all read</button></form></div>
<div class="cx-card panel">
<?php foreach ($rows as $n): ?>
  <p class="note <?= $n['read_at'] ? 'muted' : '' ?>"><a href="/notifications/<?= (int) $n['id'] ?>/open"><?= $n['read_at'] ? '' : '● ' ?><?= e($n['message']) ?></a><br><small class="muted"><?= e($n['created_at']) ?></small></p>
<?php endforeach; if (!$rows): ?><p class="muted">You're all caught up.</p><?php endif; ?>
</div>
