<h1>Two-factor check</h1>
<form method="post" action="/login/mfa" class="stack" autocomplete="off"><?= csrf_field() ?>
  <p class="muted">Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>
  <label>Code<input name="code" required autofocus inputmode="text" autocomplete="one-time-code" maxlength="20" spellcheck="false" aria-describedby="mfa-hint"></label>
  <small id="mfa-hint" class="muted">Lost your phone? Use a recovery code, or ask an administrator to reset your two-factor authentication.</small>
  <button class="btn btn-primary" type="submit">Verify</button>
  <p class="text-center"><a href="/login">Start over</a></p>
</form>
