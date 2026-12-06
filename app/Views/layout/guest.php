<?php $f = flash(); ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · PeopleHub</title>
<link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="guest">
<div class="login-card">
  <div class="brand"><span class="logo">P</span> PeopleHub</div>
  <?php if ($f): ?><div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['msg']) ?></div><?php endif; ?>
  <?= $content ?>
</div>
</body>
</html>
