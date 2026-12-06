<?php $title = 'Audit log';
$qs = fn(array $o) => http_build_query(array_filter(array_merge($_GET, $o), fn($v) => $v !== '' && $v !== null));
$opt = fn($v, $cur) => '<option' . ((string) $cur === (string) $v ? ' selected' : '') . '>' . e($v) . '</option>'; ?>
<div class="page-head"><h1>Audit log <span class="sub">(<?= (int) $total ?>)</span></h1></div>
<form class="cx-card filters" method="get">
  <select class="w-select" name="user"><option value="">Any user</option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) ($_GET['user'] ?? 0) === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select>
  <select class="w-select" name="action"><option value="">Any action</option><?php foreach ($actions as $a) echo $opt($a, $_GET['action'] ?? ''); ?></select>
  <select class="w-select" name="entity"><option value="">Any entity</option><?php foreach ($entities as $a) echo $opt($a, $_GET['entity'] ?? ''); ?></select>
  <input class="w-date" type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>" aria-label="From"><input class="w-date" type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>" aria-label="To">
  <button class="btn">Filter</button><a class="btn" href="/audit">Reset</a>
</form>
<div class="table-card cx-card"><div class="cx-scroll-x"><table class="table"><thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['user_name'] ?? 'system') ?></td><td><?= e($r['action']) ?></td>
  <td><?= e($r['entity']) ?><?= $r['entity_id'] ? ' #' . (int) $r['entity_id'] : '' ?></td><td><small class="muted"><?= e($r['details'] ?? '') ?></small></td><td><small><?= e($r['ip'] ?? '') ?></small></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted text-center">No entries.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="pager"><?php if ($page > 1): ?><a class="btn" href="?<?= e($qs(['page' => $page - 1])) ?>">← Newer</a><?php endif; ?><span class="muted">Page <?= $page ?> of <?= $pages ?></span><?php if ($page < $pages): ?><a class="btn" href="?<?= e($qs(['page' => $page + 1])) ?>">Older →</a><?php endif; ?></div>
