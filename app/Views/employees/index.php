<?php $title = 'Employees';
$qs = fn(array $o) => http_build_query(array_filter(array_merge($_GET, $o), fn($v) => $v !== '' && $v !== null));
?>
<div class="page-head">
  <h1>Employees <small class="muted" id="total">(<?= (int) $total ?>)</small></h1>
  <div class="actions">
    <a class="btn" href="/employees/export">Export CSV</a>
    <?php if (can('employees.manage')): ?>
      <a class="btn" href="/employees/import">Import</a>
      <a class="btn btn-primary" href="/employees/create">+ New employee</a>
    <?php endif; ?>
  </div>
</div>
<form class="filters" id="filters" method="get" action="/employees">
  <input type="search" name="q" placeholder="Search name, ID or email…" value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search">
  <select name="dept" aria-label="Department">
    <option value="">All departments</option>
    <?php foreach ($departments as $d): ?>
      <option value="<?= (int) $d['id'] ?>" <?= (int) ($_GET['dept'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" aria-label="Status">
    <option value="">Any status</option>
    <?php foreach (['probation', 'active', 'resigned', 'terminated'] as $s): ?>
      <option <?= ($_GET['status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn">Filter</button>
</form>
<div class="table-wrap">
<table class="table">
  <thead><tr><th>ID</th><th>Name</th><th>Department</th><th>Designation</th><th>Joined</th><th>Status</th></tr></thead>
  <tbody id="rows"><?php require __DIR__ . '/_rows.php'; ?></tbody>
</table>
</div>
<div class="pager" id="pager">
  <?php if ($page > 1): ?><a class="btn" href="?<?= e($qs(['page' => $page - 1])) ?>">← Prev</a><?php endif; ?>
  <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn" href="?<?= e($qs(['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
</div>
