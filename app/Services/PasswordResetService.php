<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, DB, PasswordPolicy, SessionRegistry};

final class PasswordResetService
{
    public const TTL_MIN = 60;
    public const MAX_REQUESTS_PER_HOUR = 3;

    /**
     * Start a reset. Always behaves the same from the caller's view (no account enumeration): unknown, disabled or
     * throttled requests simply send nothing.
     */
    public static function request(string $email, string $ip = ''): void
    {
        $email = strtolower(trim($email));
        $u = DB::one('SELECT id, name, email FROM users WHERE email=? AND is_active=1', [$email]);
        if (!$u) {
            return;
        }
        $recent = (int) DB::value('SELECT COUNT(*) FROM password_resets WHERE user_id=? AND created_at > (NOW() - INTERVAL 1 HOUR)', [$u['id']]);
        if ($recent >= self::MAX_REQUESTS_PER_HOUR) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        DB::insert('password_resets', [
            'user_id' => (int) $u['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + self::TTL_MIN * 60),
            'ip' => $ip !== '' ? substr($ip, 0, 45) : null,
        ]);
        Audit::log('reset_requested', 'user', (int) $u['id']);
        Mailer::toUser((int) $u['id'], 'Reset your PeopleHub password',
            "Hello {$u['name']},\n\nSomeone asked to reset the password for this account. To choose a new one, open:\n\n"
            . Mailer::url('/reset/' . $token) . "\n\nThe link works once and expires in " . self::TTL_MIN . " minutes. "
            . "If this was not you, ignore this email; your password has not changed.\n", true);
    }

    /** The reset row for a still-usable token, or null. */
    private static function find(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        return DB::one(
            'SELECT r.id, r.user_id, u.email, u.name FROM password_resets r JOIN users u ON u.id=r.user_id
             WHERE r.token_hash=? AND r.used_at IS NULL AND r.expires_at > NOW() AND u.is_active=1',
            [hash('sha256', $token)]
        );
    }

    public static function valid(string $token): bool
    {
        return self::find($token) !== null;
    }

    /** @return string|null error message, null on success */
    public static function reset(string $token, string $new, string $confirm): ?string
    {
        $r = self::find($token);
        if (!$r) {
            return 'This reset link is invalid or has expired. Request a new one.';
        }
        if ($new !== $confirm) {
            return 'The new passwords do not match.';
        }
        if ($err = PasswordPolicy::check($new, $r['email'])) {
            return $err;
        }
        DB::transaction(function () use ($r, $new) {
            DB::update('users', [
                'password_hash' => password_hash($new, PASSWORD_ARGON2ID), 'must_change_password' => 0, 'password_changed_at' => date('Y-m-d H:i:s'),
            ], 'id=?', [$r['user_id']]);
            DB::run('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL', [$r['user_id']]); // every outstanding link dies
            DB::run('DELETE FROM api_tokens WHERE user_id=?', [$r['user_id']]);
            SessionRegistry::revokeAll((int) $r['user_id']);
            DB::run('DELETE FROM login_attempts WHERE email=?', [$r['email']]); // lift any lockout
            Audit::log('reset_password_self', 'user', (int) $r['user_id']);
        });
        Mailer::toUser((int) $r['user_id'], 'Your PeopleHub password was changed',
            "Hello {$r['name']},\n\nYour password was just changed using a reset link. If you did not do this, contact your administrator immediately.\n", true);
        return null;
    }
}
