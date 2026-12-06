<h1>Reset your password</h1>
<?php if ($sent): ?>
<div class="alert alert-success" role="status">If that email belongs to an active account, a reset link is on its way. It works once and expires in 60 minutes.</div>
<p class="text-center"><a href="/login">Back to sign in</a></p>
<?php else: ?>
<form method="post" action="/forgot" class="stack"><?= csrf_field() ?>
  <p class="muted">Enter your work email and we will send you a link to choose a new password.</p>
  <label>Email<input type="email" name="email" required autofocus autocomplete="username"></label>
  <button class="btn btn-primary" type="submit">Send reset link</button>
  <p class="text-center"><a href="/login">Back to sign in</a></p>
</form>
<?php endif; ?>
