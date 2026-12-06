<?php $title = 'System status';
$tone = ['ok' => 'success', 'warn' => 'warning', 'fail' => 'danger'];
$label = ['ok' => 'Healthy', 'warn' => 'Needs attention', 'fail' => 'Failing']; ?>
<div class="page-head">
  <h1>System status <span class="pill pill-<?= $tone[$report['status']] ?>"><?= e($label[$report['status']]) ?></span></h1>
  <div class="actions"><a class="btn" href="/admin/status"><?= icon('arrow_sync') ?>Refresh</a></div>
</div>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table">
  <thead><tr><th>Check</th><th>Status</th><th>Detail</th></tr></thead>
  <tbody>
  <?php foreach ($report['checks'] as $c): ?>
    <tr><td><strong><?= e($c['name']) ?></strong></td><td><span class="pill pill-<?= $tone[$c['status']] ?>"><?= e($label[$c['status']]) ?></span></td><td class="wrap"><?= e($c['detail']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div></div>
<p class="muted">The same checks run from the command line with <code>php bin/healthcheck.php</code> (exit code 0 healthy, 1 attention, 2 failing) for scheduled monitoring. The public <code>/health</code> endpoint returns only <code>ok</code> or <code>fail</code>.</p>
