<h1>Sign in</h1>
<form method="post" action="/login" class="stack" autocomplete="on">
  <?= csrf_field() ?>
  <label>Email<input type="email" name="email" required autofocus autocomplete="username"></label>
  <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn btn-primary" type="submit">Sign in</button>
  <p class="text-center"><a href="/forgot">Forgot your password?</a></p>
</form>
<details class="demo">
  <summary>Demo accounts</summary>
  <p>Password for all: <code>Password@123</code></p>
  <ul><li>admin@peoplehub.test</li><li>hr@peoplehub.test</li><li>manager@peoplehub.test</li><li>employee@peoplehub.test</li></ul>
</details>
