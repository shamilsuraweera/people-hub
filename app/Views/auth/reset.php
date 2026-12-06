<h1>Choose a new password</h1>
<?php if (!$valid): ?>
<div class="alert alert-error" role="alert">This reset link is invalid or has expired.</div>
<p class="text-center"><a class="btn" href="/forgot">Request a new link</a></p>
<?php else: ?>
<form method="post" action="/reset/<?= e($token) ?>" class="stack"><?= csrf_field() ?>
  <label>New password<input type="password" name="new" required minlength="10" autofocus autocomplete="new-password"></label>
  <label>Confirm new password<input type="password" name="confirm" required minlength="10" autocomplete="new-password"></label>
  <small class="muted">At least 10 characters with a letter and a number; must not contain your email name.</small>
  <button class="btn btn-primary" type="submit">Set password</button>
</form>
<?php endif; ?>
