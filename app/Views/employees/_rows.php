<?php foreach ($rows as $r): ?>
<tr>
  <td><?= e($r['emp_no']) ?></td>
  <td><a href="/employees/<?= (int) $r['id'] ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><a class="drawer-open" href="/employees/<?= (int) $r['id'] ?>" data-drawer data-title="<?= e($r['first_name'] . ' ' . $r['last_name']) ?>" aria-label="Quick view of <?= e($r['first_name'] . ' ' . $r['last_name']) ?>"><?= icon('eye') ?></a><br><small class="muted"><?= e($r['email']) ?></small></td>
  <td><?= e($r['department'] ?? '—') ?></td>
  <td><?= e($r['designation'] ?? '—') ?></td>
  <td><?= e($r['hire_date']) ?></td>
  <td><?= status_pill($r['status']) ?></td>
</tr>
<?php endforeach; if (!$rows): ?>
<tr><td colspan="6" class="muted text-center">No employees match your filters.</td></tr>
<?php endif; ?>
