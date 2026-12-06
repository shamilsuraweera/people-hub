<?php
declare(strict_types=1);

namespace App\Core;

/** Time-based one-time passwords (RFC 6238, HMAC-SHA1, 30 s steps, 6 digits): what Google Authenticator, Authy, 1Password etc. speak. */
final class Totp
{
    public const STEP = 30;
    public const DIGITS = 6;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20)); // 160 bits, the RFC's recommended size
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($b32, '='))) as $c) {
            $i = strpos(self::ALPHABET, $c);
            if ($i === false) {
                return '';
            }
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    public static function step(?int $now = null): int
    {
        return intdiv($now ?? time(), self::STEP);
    }

    public static function code(string $secretB32, int $step): string
    {
        $mac = hash_hmac('sha1', pack('J', $step), self::base32Decode($secretB32), true);
        $o = ord($mac[19]) & 0x0F;
        $n = ((ord($mac[$o]) & 0x7F) << 24) | (ord($mac[$o + 1]) << 16) | (ord($mac[$o + 2]) << 8) | ord($mac[$o + 3]);
        return str_pad((string) ($n % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Check a code, allowing one step of clock drift either way. A step is accepted only if it is newer than $lastStep, so a
     * code that was already used (or an older one) cannot be replayed.
     * @return int|null the accepted step, or null
     */
    public static function verify(string $secretB32, string $input, ?int $lastStep = null, ?int $now = null): ?int
    {
        $input = preg_replace('/[\s-]+/', '', $input) ?? '';
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $input) || self::base32Decode($secretB32) === '') {
            return null;
        }
        $cur = self::step($now);
        $hit = null;
        foreach ([$cur - 1, $cur, $cur + 1] as $s) {
            if (hash_equals(self::code($secretB32, $s), $input) && ($lastStep === null || $s > $lastStep)) {
                $hit = $s; // keep checking all three so timing does not reveal which step matched
            }
        }
        return $hit;
    }

    public static function uri(string $account, string $issuer, string $secretB32): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secretB32
            . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::STEP;
    }
}
