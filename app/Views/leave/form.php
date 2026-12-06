<?php $title = 'Request leave'; $o = fn($k) => e($old[$k] ?? ''); ?>
<div class="page-head"><h1>Request leave</h1></div>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" action="/leave" class="cx-card panel grid-form" id="leave-form">
  <?= csrf_field() ?>
  <label>Leave type<select name="leave_type_id" required>
    <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (string) ($old['leave_type_id'] ?? '') === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></label>
  <label class="check"><span>Half day (single-day requests)</span><input type="checkbox" name="half_day" value="1" <?= !empty($old['half_day']) ? 'checked' : '' ?>></label>
  <label>From<input type="date" name="start_date" value="<?= $o('start_date') ?>" required></label>
  <label>To<input type="date" name="end_date" value="<?= $o('end_date') ?>" required></label>
  <label class="full">Reason<input name="reason" maxlength="255" value="<?= $o('reason') ?>"></label>
  <div class="full actions"><button class="btn btn-primary">Submit request</button><a class="btn" href="/leave">Cancel</a></div>
</form>
