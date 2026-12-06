<?php $title = 'Leave approvals'; ?>
<div class="page-head"><h1>Leave approvals</h1></div>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table">
  <thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Stage</th><th>Decision</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
  <tr><td><?= e($r['employee']) ?><br><small class="muted"><?= e($r['emp_no']) ?></small></td><td><?= e($r['type']) ?></td>
    <td><?= e($r['start_date']) ?> → <?= e($r['end_date']) ?></td><td><?= e($r['days']) ?></td><td><?= e($r['reason'] ?? '') ?><?php if ($r['manager_comment']): ?><br><small class="muted">Manager: <?= e($r['manager_comment']) ?></small><?php endif; ?></td>
    <td><?= status_pill($r['status'], $r['status'] === 'pending_hr' ? 'HR' : 'Manager') ?></td>
    <td><form method="post" action="/leave/<?= (int) $r['id'] ?>/decide" class="inline-form"><?= csrf_field() ?>
      <input name="comment" placeholder="Comment (optional)" maxlength="255">
      <button class="btn btn-primary" name="decision" value="approve">Approve</button>
      <button class="btn btn-danger" name="decision" value="reject">Reject</button></form></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted text-center">Nothing waiting for you.</td></tr><?php endif; ?>
</tbody></table></div></div>
