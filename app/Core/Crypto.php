<?php
declare(strict_types=1);

namespace App\Core;

/** Authenticated encryption for secrets kept in the database (libsodium secretbox), keyed by APP_KEY. */
final class Crypto
{
    private static function key(): ?string
    {
        $k = base64_decode((string) Env::get('APP_KEY', ''), true);
        return $k !== false && strlen($k) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ? $k : null;
    }

    public static function available(): bool
    {
        return self::key() !== null;
    }

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    public static function seal(string $plain): string
    {
        $key = self::key() ?? throw new \RuntimeException('APP_KEY is not set. Run: php bin/make-key.php');
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
    }

    /** @return string|null plaintext, or null if the key is wrong or the data was tampered with */
    public static function open(string $sealed): ?string
    {
        $key = self::key();
        $raw = base64_decode($sealed, true);
        if ($key === null || $raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        return $plain === false ? null : $plain;
    }
}
