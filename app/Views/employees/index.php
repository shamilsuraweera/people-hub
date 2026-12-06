<?php $title = 'Employees';
$qs = fn(array $o) => http_build_query(array_filter(array_merge($_GET, $o), fn($v) => $v !== '' && $v !== null));
?>
<div class="page-head">
  <h1>Employees <span class="sub" id="total">(<?= (int) $total ?>)</span></h1>
  <div class="actions">
    <a class="btn" href="/employees/export"><?= icon('arrow_download') ?>Export CSV</a>
    <?php if (can('employees.manage')): ?>
      <a class="btn" href="/employees/import">Import</a>
      <a class="btn btn-primary" href="/employees/create"><?= icon('person_add') ?>New employee</a>
    <?php endif; ?>
  </div>
</div>
<form class="cx-card filters" id="filters" method="get" action="/employees">
  <div class="search"><?= icon('search') ?><input type="search" name="q" placeholder="Search name, ID or email…" value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search"></div>
  <select class="w-select" name="dept" aria-label="Department">
    <option value="">All departments</option>
    <?php foreach ($departments as $d): ?>
      <option value="<?= (int) $d['id'] ?>" <?= (int) ($_GET['dept'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="w-select" name="status" aria-label="Status">
    <option value="">Any status</option>
    <?php foreach (['probation', 'active', 'resigned', 'terminated'] as $s): ?>
      <option <?= ($_GET['status'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn">Filter</button>
</form>
<div class="table-card cx-card"><div class="cx-scroll-x">
<table class="table">
  <thead><tr><th>ID</th><th>Name</th><th>Department</th><th>Designation</th><th>Joined</th><th>Status</th></tr></thead>
  <tbody id="rows"><?php require __DIR__ . '/_rows.php'; ?></tbody>
</table>
</div></div>
<div class="pager" id="pager">
  <?php if ($page > 1): ?><a class="btn" href="?<?= e($qs(['page' => $page - 1])) ?>">← Prev</a><?php endif; ?>
  <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn" href="?<?= e($qs(['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
</div>
