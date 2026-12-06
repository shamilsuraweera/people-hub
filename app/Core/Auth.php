<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    public const MAX_FAILS = 5;
    public const WINDOW_MIN = 15;

    private static ?array $user = null;
    private static ?array $perms = null;

    public static function user(): ?array
    {
        if (self::$user === null && !empty($_SESSION['uid'])) {
            self::$user = DB::one(
                'SELECT u.id,u.name,u.email,u.is_active,u.must_change_password,r.name AS role, r.id AS role_id,
                        (SELECT id FROM employees WHERE user_id=u.id) AS employee_id
                 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?',
                [$_SESSION['uid']]
            );
            if (!self::$user || !self::$user['is_active']) {
                self::$user = null;
                unset($_SESSION['uid']);
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    public static function can(string $perm): bool
    {
        $u = self::user();
        if (!$u) {
            return false;
        }
        self::$perms ??= array_column(DB::all(
            'SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?',
            [$u['role_id']]
        ), 'code');
        return in_array($perm, self::$perms, true);
    }

    public static function throttled(string $email): bool
    {
        $n = (int) DB::value(
            'SELECT COUNT(*) FROM login_attempts WHERE email=? AND success=0
             AND attempted_at > (NOW() - INTERVAL ' . self::WINDOW_MIN . ' MINUTE)',
            [$email]
        );
        return $n >= self::MAX_FAILS;
    }

    /** @return string|null error message, or null on success */
    public static function attempt(string $email, string $password): ?string
    {
        $email = strtolower(trim($email));
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (self::throttled($email)) {
            return 'Too many failed attempts. Try again in ' . self::WINDOW_MIN . ' minutes.';
        }
        $u = DB::one('SELECT * FROM users WHERE email=?', [$email]);
        // Always run a hash verification to keep timing similar for unknown users.
        $hash = $u['password_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$VW1xNW0yYUVmcGxxaExaOQ$fAyFjR1OtL1zbP5fzIj3WXRj19eSNmHzEei9YLfmpwA';
        $ok = password_verify($password, $hash) && $u && $u['is_active'];
        DB::insert('login_attempts', ['email' => $email, 'ip' => $ip, 'success' => $ok ? 1 : 0]);
        if (!$ok) {
            return 'Invalid email or password.';
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_ARGON2ID)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_ARGON2ID)], 'id=?', [$u['id']]);
        }
        if ($u['mfa_enabled_at'] !== null) {
            // Right password, but a second factor is still owed: remember who, for a few minutes, and sign nobody in yet.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            unset($_SESSION['uid']);
            $_SESSION['mfa_pending'] = ['uid' => (int) $u['id'], 'at' => time()];
            return null;
        }
        self::finishLogin($u);
        return null;
    }

    private static function finishLogin(array $u): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['mfa_pending']);
        $_SESSION['uid'] = (int) $u['id'];
        SessionRegistry::register((int) $u['id'], SessionRegistry::currentId());
        self::$user = self::$perms = null;
        DB::update('users', ['last_login_at' => date('Y-m-d H:i:s')], 'id=?', [$u['id']]);
        Audit::log('login', 'user', (int) $u['id']);
    }

    public const MFA_WINDOW_SEC = 300;

    /** User id whose password was accepted and who now owes a second factor, if that is still fresh. */
    public static function mfaPending(): ?int
    {
        $p = $_SESSION['mfa_pending'] ?? null;
        if (!$p) {
            return null;
        }
        if (time() - $p['at'] > self::MFA_WINDOW_SEC) {
            unset($_SESSION['mfa_pending']);
            return null;
        }
        return (int) $p['uid'];
    }

    /** Call after the second factor checked out. */
    public static function completeMfa(): bool
    {
        $uid = self::mfaPending();
        $proof = $_SESSION['mfa_proof'] ?? null;
        unset($_SESSION['mfa_proof']); // one use
        if (!$uid || !$proof || $proof['uid'] !== $uid || time() - $proof['at'] > self::MFA_WINDOW_SEC) {
            return false; // the password was right, but nobody has shown the second factor in this session
        }
        $u = $uid ? DB::one('SELECT * FROM users WHERE id=? AND is_active=1', [$uid]) : null;
        if (!$u) {
            return false;
        }
        self::finishLogin($u);
        return true;
    }

    public static function logout(): void
    {
        Audit::log('logout', 'user', self::id());
        self::$user = self::$perms = null;
        SessionRegistry::forget(SessionRegistry::currentId());
        Session::destroy();
    }

    public static function reset(): void
    {
        self::$user = self::$perms = null;
    }
}
