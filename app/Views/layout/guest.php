<?php
use App\Core\Prefs;
$f = flash();
?><!DOCTYPE html>
<html lang="en" <?= Prefs::htmlAttrs(Prefs::fromRequest()) ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<title>Sign in · PeopleHub</title>
<link rel="stylesheet" href="<?= e(asset('/assets/css/tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/components.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/layout.css')) ?>">
</head>
<body class="guest cx-glow">
<div class="login-card cx-card">
  <a class="brand" href="/"><span class="logo">P</span><span class="brand-name">PeopleHub</span></a>
  <?php if ($f): ?><div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : 'success') ?>" role="alert"><?= e($f['msg']) ?></div><?php endif; ?>
  <?= $content ?>
</div>
</body>
</html>
