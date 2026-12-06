<?php $title = 'Change password'; ?>
<div class="page-head"><h1>Change password</h1></div>
<?php if ($must): ?><div class="alert alert-error">You must choose a new password before continuing.</div><?php endif; ?>
<form method="post" action="/account/password" class="cx-card panel stack"><?= csrf_field() ?>
  <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
  <label>New password<input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
  <label>Confirm new password<input type="password" name="confirm" required minlength="10" autocomplete="new-password"></label>
  <small class="muted">At least 10 characters with a letter and a number; must not contain your email name.</small>
  <div><button class="btn btn-primary">Change password</button></div>
</form>
<form method="post" action="/account/email" class="cx-card panel stack"><?= csrf_field() ?>
  <h2>Email notifications</h2>
  <label class="check"><input type="checkbox" name="notify_email" value="1" <?= $notify ? 'checked' : '' ?>><span>Email me when something needs my attention (leave decisions, payslips, reminders)</span></label>
  <small class="muted">Password reset and security emails are always sent.</small>
  <div><button class="btn">Save preference</button></div>
</form>
