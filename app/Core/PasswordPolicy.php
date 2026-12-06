<?php
declare(strict_types=1);

namespace App\Core;

final class PasswordPolicy
{
    public const MIN_LENGTH = 10;

    /** @return string|null error message, or null when the password is acceptable */
    public static function check(string $password, string $email = ''): ?string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            return 'Password must be at least ' . self::MIN_LENGTH . ' characters.';
        }
        if (mb_strlen($password) > 200) {
            return 'Password is too long.';
        }
        if (!preg_match('/\pL/u', $password) || !preg_match('/\d/', $password)) {
            return 'Password must contain at least one letter and one number.';
        }
        if ($email !== '' && stripos($password, strstr($email, '@', true) ?: $email) !== false) {
            return 'Password must not contain your email name.';
        }
        if (in_array(strtolower($password), ['password123', 'password@123', 'qwerty12345', '1234567890a'], true)) {
            return 'That password is too common.';
        }
        return null;
    }

    /** Random temporary password that always satisfies the policy (no look-alike characters). */
    public static function generate(int $length = 14): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
        $digits = '23456789';
        do {
            $pw = '';
            for ($i = 0; $i < $length; $i++) {
                $set = $i % 4 === 3 ? $digits : $letters . $digits;
                $pw .= $set[random_int(0, strlen($set) - 1)];
            }
        } while (self::check($pw) !== null);
        return $pw;
    }
}
