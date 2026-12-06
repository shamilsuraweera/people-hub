<?php
declare(strict_types=1);

/** Print a fresh APP_KEY for .env (needed for MFA: it encrypts the authenticator secrets). Keep it safe: losing it locks MFA users out. */
require __DIR__ . '/../vendor/autoload.php';

echo 'APP_KEY=' . App\Core\Crypto::generateKey() . "\n";
