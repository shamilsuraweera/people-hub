<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Which browsers are signed in as whom. PHP's own session file says "this cookie belongs to user 7"; this table lets the
 * server take that back: a session whose row is gone is signed out on its next request.
 */
final class SessionRegistry
{
    public const MAX_AGE_SEC = 43200;  // a sign-in never outlives 12 hours, however active
    public const IDLE_SEC = 1800;      // mirrors Session's idle timeout; only used to hide dead rows from the list
    public const TOUCH_SEC = 60;       // "last active" is written at most this often

    public static function hash(string $sid): string
    {
        return hash('sha256', $sid);
    }

    /** The current request's session id, or '' when no session is running (CLI, API). */
    public static function currentId(): string
    {
        return session_status() === PHP_SESSION_ACTIVE ? session_id() : '';
    }

    public static function register(int $userId, string $sid): void
    {
        if ($sid === '') {
            return;
        }
        $now = date('Y-m-d H:i:s');
        self::purge($userId);
        DB::run(
            'INSERT INTO user_sessions (user_id,sid_hash,ip,user_agent,created_at,last_seen_at) VALUES (?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), created_at=VALUES(created_at), last_seen_at=VALUES(last_seen_at)',
            [$userId, self::hash($sid), $_SERVER['REMOTE_ADDR'] ?? null, mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null, $now, $now]
        );
    }

    /** Is this session still allowed to act as $userId? Also keeps "last active" fresh. */
    public static function check(int $userId, string $sid): bool
    {
        $row = DB::one('SELECT id,created_at,last_seen_at FROM user_sessions WHERE sid_hash=? AND user_id=?', [self::hash($sid), $userId]);
        if (!$row) {
            return false;
        }
        if (time() - strtotime($row['created_at']) > self::MAX_AGE_SEC) {
            DB::run('DELETE FROM user_sessions WHERE id=?', [$row['id']]);
            return false;
        }
        if (time() - strtotime($row['last_seen_at']) >= self::TOUCH_SEC) {
            DB::update('user_sessions', ['last_seen_at' => date('Y-m-d H:i:s')], 'id=?', [$row['id']]);
        }
        return true;
    }

    /** New session id after a privilege change (password change): same row, new key. */
    public static function regenerate(): void
    {
        $old = self::currentId();
        session_regenerate_id(true);
        self::rotate($old, self::currentId());
    }

    public static function rotate(string $oldSid, string $newSid): void
    {
        if ($oldSid !== '' && $newSid !== '') {
            DB::update('user_sessions', ['sid_hash' => self::hash($newSid)], 'sid_hash=?', [self::hash($oldSid)]);
        }
    }

    public static function forget(string $sid): void
    {
        if ($sid !== '') {
            DB::run('DELETE FROM user_sessions WHERE sid_hash=?', [self::hash($sid)]);
        }
    }

    /** Sign out one of the user's sessions by row id. Returns false if it is not theirs. */
    public static function revoke(int $userId, int $rowId): bool
    {
        return DB::run('DELETE FROM user_sessions WHERE id=? AND user_id=?', [$rowId, $userId])->rowCount() > 0;
    }

    /** Sign out everything except the session making this request. Returns how many were ended. */
    public static function revokeOthers(int $userId, string $currentSid): int
    {
        return DB::run('DELETE FROM user_sessions WHERE user_id=? AND sid_hash<>?', [$userId, self::hash($currentSid)])->rowCount();
    }

    public static function revokeAll(int $userId): int
    {
        return DB::run('DELETE FROM user_sessions WHERE user_id=?', [$userId])->rowCount();
    }

    /** @return list<array<string,mixed>> newest activity first; 'current' marks this browser. */
    public static function list(int $userId, string $currentSid): array
    {
        self::purge($userId);
        $cur = self::hash($currentSid);
        $rows = DB::all('SELECT * FROM user_sessions WHERE user_id=? ORDER BY last_seen_at DESC', [$userId]);
        foreach ($rows as &$r) {
            $r['current'] = $currentSid !== '' && hash_equals($cur, $r['sid_hash']);
            $r['device'] = self::device((string) $r['user_agent']);
        }
        return $rows;
    }

    private static function purge(int $userId): void
    {
        DB::run(
            'DELETE FROM user_sessions WHERE user_id=? AND (created_at<? OR last_seen_at<?)',
            [$userId, date('Y-m-d H:i:s', time() - self::MAX_AGE_SEC), date('Y-m-d H:i:s', time() - self::IDLE_SEC - 120)]
        );
    }

    /** A readable "Firefox on Linux" from a User-Agent. Deliberately coarse. */
    public static function device(string $ua): string
    {
        if ($ua === '') {
            return 'Unknown device';
        }
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };
        return $os ? "$browser on $os" : $browser;
    }
}
