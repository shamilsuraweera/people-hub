<?php
declare(strict_types=1);

namespace App\Core;

/** Bearer-token authentication for /api. Only a SHA-256 hash of each token is stored. */
final class ApiAuth
{
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Generate a new token string. Show it to the user once; it cannot be recovered later. */
    public static function generate(): string
    {
        return 'ph_' . bin2hex(random_bytes(24));
    }

    /** @return int|null user id for a valid Authorization header value */
    public static function userIdFromHeader(?string $header): ?int
    {
        if (!$header || !preg_match('/^Bearer\s+(ph_[a-f0-9]{48})$/i', trim($header), $m)) {
            return null;
        }
        $row = DB::one(
            'SELECT t.id, t.user_id FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND u.is_active=1',
            [self::hash($m[1])]
        );
        if (!$row) {
            return null;
        }
        DB::update('api_tokens', ['last_used_at' => date('Y-m-d H:i:s')], 'id=?', [$row['id']]);
        return (int) $row['user_id'];
    }

    /** Authenticate the current request and act as that user (in memory, no session cookie). */
    public static function login(): bool
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        $uid = self::userIdFromHeader($h);
        if ($uid === null) {
            return false;
        }
        $_SESSION = ['uid' => $uid];
        Auth::reset();
        return true;
    }
}
