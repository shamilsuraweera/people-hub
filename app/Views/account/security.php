<?php $title = 'Security'; ?>
<div class="page-head"><h1>Security</h1></div>
<?php if ($required && !$enabled): ?><div class="alert alert-error" role="alert">Your role requires two-factor authentication. Set it up below to continue using PeopleHub.</div><?php endif; ?>

<?php if ($codes): ?>
<section class="cx-card panel" aria-labelledby="codes-h">
  <h2 id="codes-h"><?= icon('key') ?> Your recovery codes</h2>
  <p>Save these somewhere safe (a password manager is ideal). <strong>They are shown only once.</strong> Each works one time if you lose your phone.</p>
  <ul class="recovery"><?php foreach ($codes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<section class="cx-card panel">
  <h2>Two-factor authentication <?= $enabled ? '<span class="pill pill-success">On</span>' : '<span class="pill pill-plain">Off</span>' ?></h2>
  <?php if (!$available): ?>
    <p class="muted">Not available yet: the server has no <code>APP_KEY</code>. An administrator can create one with <code>php bin/make-key.php</code> and add it to <code>.env</code>.</p>
  <?php elseif ($enabled): ?>
    <p class="muted">On since <?= e($since) ?>. You have <strong><?= (int) $remaining ?></strong> recovery code<?= $remaining === 1 ? '' : 's' ?> left.</p>
    <div class="two-col">
      <form method="post" action="/account/security/recovery" class="stack"><?= csrf_field() ?>
        <h3>New recovery codes</h3>
        <label>Current code<input name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="20"></label>
        <div><button class="btn">Create new codes</button></div>
      </form>
      <?php if (!$required): ?>
      <form method="post" action="/account/security/disable" class="stack" data-confirm="Turn off two-factor authentication?" data-danger><?= csrf_field() ?>
        <h3>Turn off</h3>
        <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
        <label>Current code<input name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="20"></label>
        <div><button class="btn btn-danger">Turn off</button></div>
      </form>
      <?php else: ?><p class="muted">Your role requires two-factor authentication, so it cannot be turned off. If you lose your phone, an administrator can reset it.</p><?php endif; ?>
    </div>
  <?php elseif ($secret): ?>
    <ol class="steps">
      <li>Install an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, 1Password…).</li>
      <li>Scan this code, or type the key in by hand.
        <div class="mfa-setup">
          <div class="qr" role="img" aria-label="QR code for your authenticator app"><?= $qr ?></div>
          <div><small class="muted">Setup key</small><br><code class="secret"><?= e(implode(' ', str_split($secret, 4))) ?></code><br><small class="muted">Time-based, 6 digits, 30 seconds.</small></div>
        </div></li>
      <li>Enter the 6-digit code it shows to confirm.</li>
    </ol>
    <form method="post" action="/account/security/enable" class="inline-form"><?= csrf_field() ?>
      <input name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123456" aria-label="6-digit code">
      <button class="btn btn-primary">Turn on</button></form>
    <form method="post" action="/account/security/cancel"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Cancel setup</button></form>
  <?php else: ?>
    <p class="muted">Adds a second step at sign-in: a code from an app on your phone. A stolen or guessed password alone is then not enough.</p>
    <form method="post" action="/account/security/start"><?= csrf_field() ?><button class="btn btn-primary"><?= icon('person_lock') ?>Set up two-factor authentication</button></form>
  <?php endif; ?>
</section>

<section class="cx-card panel" aria-labelledby="sess-h">
  <h2 id="sess-h"><?= icon('phone_laptop') ?> Where you're signed in</h2>
  <p class="muted">Sign out any device you do not recognise. Changing your password signs out every other device automatically.</p>
  <div class="cx-scroll-x"><table class="table"><thead><tr><th>Device</th><th>IP address</th><th>Signed in</th><th>Last active</th><th></th></tr></thead><tbody>
  <?php foreach ($sessions as $s): ?>
    <tr><td data-label="Device"><?= e($s['device']) ?><?= $s['current'] ? ' <span class="pill pill-success">This device</span>' : '' ?></td>
      <td data-label="IP address"><?= e((string) $s['ip']) ?></td>
      <td data-label="Signed in"><?= e($s['created_at']) ?></td>
      <td data-label="Last active"><?= e($s['last_seen_at']) ?></td>
      <td class="row-actions"><?php if (!$s['current']): ?><form method="post" action="/account/sessions/<?= (int) $s['id'] ?>/revoke"><?= csrf_field() ?><button class="btn btn-sm">Sign out</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php if (count($sessions) > 1): ?>
  <form method="post" action="/account/sessions/revoke-others" data-confirm="Sign out of all other devices?" data-danger><?= csrf_field() ?><button class="btn btn-danger">Sign out of all other devices</button></form>
  <?php endif; ?>
</section>
