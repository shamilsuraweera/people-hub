<?php foreach ($rows as $r): ?>
<tr>
  <td><?= e($r['emp_no']) ?></td>
  <td><a href="/employees/<?= (int) $r['id'] ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><br><small class="muted"><?= e($r['email']) ?></small></td>
  <td><?= e($r['department'] ?? '—') ?></td>
  <td><?= e($r['designation'] ?? '—') ?></td>
  <td><?= e($r['hire_date']) ?></td>
  <td><span class="badge b-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
</tr>
<?php endforeach; if (!$rows): ?>
<tr><td colspan="6" class="muted center">No employees match your filters.</td></tr>
<?php endif; ?>
