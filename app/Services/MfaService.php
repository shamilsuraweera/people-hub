<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, Auth, Crypto, DB, Env, SessionRegistry, Totp};
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Authenticator-app (TOTP) second factor with single-use recovery codes. */
final class MfaService
{
    public const RECOVERY_CODES = 10;
    public const SETUP_TTL = 900;
    private const ISSUER = 'PeopleHub';

    public static function available(): bool
    {
        return Crypto::available();
    }

    public static function isEnabled(int $userId): bool
    {
        return DB::value('SELECT mfa_enabled_at FROM users WHERE id=?', [$userId]) !== null;
    }

    /** Roles that must use MFA (comma list in MFA_REQUIRED_ROLES, e.g. "admin,hr"). */
    public static function requiredRoles(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) Env::get('MFA_REQUIRED_ROLES', '')))));
    }

    /** True when policy demands MFA for this user and they have not set it up yet. */
    public static function mustEnrol(array $user): bool
    {
        return in_array($user['role'], self::requiredRoles(), true) && !self::isEnabled((int) $user['id']);
    }

    // ---- enrolment ---------------------------------------------------------------------------------------

    /** Start (or resume) setup: the secret lives only in the session until the user proves their app works. */
    public static function beginSetup(): ?string
    {
        if (!self::available()) {
            return null;
        }
        $s = $_SESSION['mfa_setup'] ?? null;
        if (!$s || time() - $s['at'] > self::SETUP_TTL) {
            $s = $_SESSION['mfa_setup'] = ['secret' => Totp::generateSecret(), 'at' => time()];
        }
        return $s['secret'];
    }

    public static function cancelSetup(): void
    {
        unset($_SESSION['mfa_setup']);
    }

    public static function qrSvg(string $account, string $secret): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd())))->writeString(Totp::uri($account, self::ISSUER, $secret));
        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg) ?? $svg;
    }

    /** @return array{codes?:string[],error?:string} recovery codes (shown once) on success */
    public static function confirmSetup(int $userId, string $code): array
    {
        $s = $_SESSION['mfa_setup'] ?? null;
        if (!$s || time() - $s['at'] > self::SETUP_TTL) {
            return ['error' => 'Setup expired. Start again.'];
        }
        if (self::throttled($userId)) {
            return ['error' => 'Too many wrong codes. Try again in ' . Auth::WINDOW_MIN . ' minutes.'];
        }
        $step = Totp::verify($s['secret'], $code);
        self::record($userId, $step !== null);
        if ($step === null) {
            return ['error' => 'That code is not right. Check the time on your phone and try the newest code.'];
        }
        DB::transaction(function () use ($userId, $s, $step) {
            DB::update('users', ['mfa_secret' => Crypto::seal($s['secret']), 'mfa_enabled_at' => date('Y-m-d H:i:s'), 'mfa_last_step' => $step], 'id=?', [$userId]);
        });
        unset($_SESSION['mfa_setup']);
        $codes = self::newRecoveryCodes($userId);
        Audit::log('mfa_enable', 'user', $userId);
        Mailer::toUser($userId, 'Two-factor authentication was turned on', "Two-factor authentication is now on for your PeopleHub account. If you did not do this, contact your administrator immediately.\n", true);
        return ['codes' => $codes];
    }

    /** @return string[] */
    private static function newRecoveryCodes(int $userId): array
    {
        DB::run('DELETE FROM mfa_recovery_codes WHERE user_id=?', [$userId]);
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            DB::insert('mfa_recovery_codes', ['user_id' => $userId, 'code_hash' => hash('sha256', $raw)]);
            $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
        }
        return $codes;
    }

    public static function recoveryRemaining(int $userId): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM mfa_recovery_codes WHERE user_id=? AND used_at IS NULL', [$userId]);
    }

    // ---- verification (login, and re-checks before sensitive changes) ----------------------------------------

    private static function key(int $userId): string
    {
        return 'mfa:' . $userId; // reuses the login_attempts table and its 5-in-15-minutes lockout
    }

    public static function throttled(int $userId): bool
    {
        return Auth::throttled(self::key($userId));
    }

    /** Remember that this session just produced a valid second factor for $userId; Auth::completeMfa() will not proceed without it. */
    private static function proved(int $userId): void
    {
        $_SESSION['mfa_proof'] = ['uid' => $userId, 'at' => time()];
    }

    private static function record(int $userId, bool $ok): void
    {
        DB::insert('login_attempts', ['email' => self::key($userId), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 'success' => $ok ? 1 : 0]);
    }

    /** @return array{ok:bool,error?:string,recovery?:bool} */
    public static function verify(int $userId, string $input): array
    {
        if (self::throttled($userId)) {
            return ['ok' => false, 'error' => 'Too many wrong codes. Try again in ' . Auth::WINDOW_MIN . ' minutes.'];
        }
        $u = DB::one('SELECT mfa_secret, mfa_last_step FROM users WHERE id=? AND mfa_enabled_at IS NOT NULL', [$userId]);
        $secret = $u ? Crypto::open((string) $u['mfa_secret']) : null;
        if ($secret === null) {
            return ['ok' => false, 'error' => 'Two-factor authentication is not available for this account. Ask an administrator.'];
        }
        $step = Totp::verify($secret, $input, $u['mfa_last_step'] !== null ? (int) $u['mfa_last_step'] : null);
        // Claim the step atomically: two requests racing with the same code cannot both win.
        if ($step !== null && DB::update('users', ['mfa_last_step' => $step], 'id=? AND (mfa_last_step IS NULL OR mfa_last_step < ?)', [$userId, $step]) === 1) {
            self::record($userId, true);
            self::proved($userId);
            return ['ok' => true];
        }
        $recovery = strtolower(preg_replace('/[\s-]+/', '', $input) ?? '');
        if (preg_match('/^[a-z0-9]{10}$/', $recovery)
            && DB::update('mfa_recovery_codes', ['used_at' => date('Y-m-d H:i:s')], 'user_id=? AND code_hash=? AND used_at IS NULL', [$userId, hash('sha256', $recovery)]) === 1) {
            self::record($userId, true);
            self::proved($userId);
            $left = self::recoveryRemaining($userId);
            Audit::log('mfa_recovery_used', 'user', $userId, ['remaining' => $left]);
            Mailer::toUser($userId, 'A recovery code was used to sign in', "A recovery code was just used to sign in to your PeopleHub account ($left left). If this was not you, change your password and contact your administrator.\n", true);
            return ['ok' => true, 'recovery' => true];
        }
        self::record($userId, false);
        return ['ok' => false, 'error' => 'That code is not right.'];
    }

    // ---- changing state ---------------------------------------------------------------------------------------

    /** Turn MFA off for yourself: needs the password and a current code. @return string|null error */
    public static function disable(int $userId, string $password, string $code): ?string
    {
        $hash = (string) DB::value('SELECT password_hash FROM users WHERE id=?', [$userId]);
        if (!password_verify($password, $hash)) {
            return 'Your password is incorrect.';
        }
        $v = self::verify($userId, $code);
        if (!$v['ok']) {
            return $v['error'] ?? 'That code is not right.';
        }
        self::clear($userId);
        Audit::log('mfa_disable', 'user', $userId);
        Mailer::toUser($userId, 'Two-factor authentication was turned off', "Two-factor authentication was turned off for your PeopleHub account. If you did not do this, contact your administrator immediately.\n", true);
        return null;
    }

    /** New recovery codes (old ones stop working). Needs a current code. @return array{codes?:string[],error?:string} */
    public static function regenerateRecovery(int $userId, string $code): array
    {
        $v = self::verify($userId, $code);
        if (!$v['ok']) {
            return ['error' => $v['error'] ?? 'That code is not right.'];
        }
        Audit::log('mfa_recovery_regenerated', 'user', $userId);
        return ['codes' => self::newRecoveryCodes($userId)];
    }

    /** An administrator clears someone's MFA (lost phone). Not allowed on yourself. @return string|null error */
    public static function adminReset(int $targetId, int $actorId): ?string
    {
        if ($targetId === $actorId) {
            return 'Turn off your own two-factor authentication from Account > Security.';
        }
        if (!self::isEnabled($targetId)) {
            return 'That user has no two-factor authentication to reset.';
        }
        self::clear($targetId);
        DB::run('DELETE FROM login_attempts WHERE email=?', [self::key($targetId)]);
        SessionRegistry::revokeAll($targetId);
        Audit::log('mfa_reset', 'user', $targetId, ['by' => $actorId]);
        Mailer::toUser($targetId, 'Your two-factor authentication was reset', "An administrator reset two-factor authentication on your PeopleHub account (for example, after a lost phone). Set it up again under Account > Security. If you did not ask for this, tell your administrator.\n", true);
        return null;
    }

    private static function clear(int $userId): void
    {
        DB::update('users', ['mfa_secret' => null, 'mfa_enabled_at' => null, 'mfa_last_step' => null], 'id=?', [$userId]);
        DB::run('DELETE FROM mfa_recovery_codes WHERE user_id=?', [$userId]);
    }
}
