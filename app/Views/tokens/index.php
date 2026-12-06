<?php $title = 'API tokens'; ?>
<div class="page-head"><h1>API tokens</h1></div>
<?php if ($new): ?><div class="alert alert-success"><strong>Copy your token now — it will not be shown again.</strong><br><code><?= e($new) ?></code></div><?php endif; ?>
<p class="muted">Send as <code>Authorization: Bearer &lt;token&gt;</code> to <code>/api/v1/…</code>. A token has the same permissions as your account.</p>
<form method="post" action="/tokens" class="cx-card panel inline-form"><?= csrf_field() ?><input name="name" placeholder="Token name, e.g. finance-sync" maxlength="80" required><button class="btn btn-primary">Create token</button></form>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>Name</th><th>Created</th><th>Last used</th><th></th></tr></thead><tbody>
<?php foreach ($tokens as $t): ?><tr><td><?= e($t['name']) ?></td><td><?= e($t['created_at']) ?></td><td><?= e($t['last_used_at'] ?? 'never') ?></td>
  <td><form method="post" action="/tokens/<?= (int) $t['id'] ?>/revoke" data-confirm="Revoke this token? Anything using it stops working." data-danger><?= csrf_field() ?><button class="btn btn-sm btn-danger">Revoke</button></form></td></tr>
<?php endforeach; if (!$tokens): ?><tr><td colspan="4" class="muted text-center">No tokens.</td></tr><?php endif; ?></tbody></table></div></div>
