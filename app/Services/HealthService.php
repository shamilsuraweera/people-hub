<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{DB, Env};

/**
 * Operational health. `critical()` is the cheap, detail-free check behind the public /health endpoint (for load balancers
 * and uptime monitors); `all()` adds the checks an administrator cares about and is shown only to signed-in admins or on the CLI.
 * Each check is ['name', 'status' => ok|warn|fail, 'detail'].
 */
final class HealthService
{
    public const BACKUP_MAX_AGE_HOURS = 36;
    public const MAIL_STUCK_MINUTES = 15;

    private static function row(string $name, string $status, string $detail): array
    {
        return ['name' => $name, 'status' => $status, 'detail' => $detail];
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function database(): array
    {
        try {
            DB::value('SELECT 1');
            return self::row('Database', 'ok', 'Connected.');
        } catch (\Throwable $e) {
            return self::row('Database', 'fail', 'Cannot connect.');
        }
    }

    public static function migrations(): array
    {
        try {
            $files = array_map('basename', glob(self::root() . '/database/migrations/*.sql') ?: []);
            $done = array_column(DB::all('SELECT name FROM migrations'), 'name');
            $pending = array_diff($files, $done);
            return $pending
                ? self::row('Migrations', 'fail', count($pending) . ' pending (' . implode(', ', array_slice($pending, 0, 3)) . '). Run php bin/migrate.php.')
                : self::row('Migrations', 'ok', count($files) . ' applied, none pending.');
        } catch (\Throwable $e) {
            return self::row('Migrations', 'fail', 'Cannot read the migrations table.');
        }
    }

    public static function storage(): array
    {
        $bad = [];
        foreach (['uploads', 'logs', 'backups'] as $d) {
            $p = self::root() . '/storage/' . $d;
            if (!is_dir($p) || !is_writable($p)) {
                $bad[] = $d;
            }
        }
        return $bad ? self::row('Storage', 'fail', 'Not writable: ' . implode(', ', $bad) . '.') : self::row('Storage', 'ok', 'uploads, logs and backups are writable.');
    }

    /** @return array{status:string,checks:array[]} */
    public static function critical(): array
    {
        return self::summarise([self::database(), self::migrations(), self::storage()]);
    }

    public static function backups(?string $dir = null): array
    {
        $dir ??= self::root() . '/storage/backups';
        $files = array_merge(glob($dir . '/*.sql.gz') ?: [], glob($dir . '/*.sql.zip') ?: [], glob($dir . '/*.zip') ?: []);
        if (!$files) {
            return self::row('Backups', 'warn', 'No backup found in storage/backups. Schedule bin/backup.sh or bin/backup.ps1.');
        }
        $newest = max(array_map('filemtime', $files));
        $hours = (int) floor((time() - $newest) / 3600);
        $when = date('Y-m-d H:i', $newest) . " ($hours h ago)";
        return $hours > self::BACKUP_MAX_AGE_HOURS
            ? self::row('Backups', 'warn', "Newest backup is stale: $when. Is the scheduled job running?")
            : self::row('Backups', 'ok', "Newest backup $when; " . count($files) . ' kept.');
    }

    public static function mail(): array
    {
        try {
            $pending = (int) DB::value("SELECT COUNT(*) FROM mail_queue WHERE status='pending'");
            $failed = (int) DB::value("SELECT COUNT(*) FROM mail_queue WHERE status='failed'");
            $stuck = (int) DB::value("SELECT COUNT(*) FROM mail_queue WHERE status='pending' AND created_at < (NOW() - INTERVAL " . self::MAIL_STUCK_MINUTES . ' MINUTE)');
        } catch (\Throwable $e) {
            return self::row('Email queue', 'fail', 'Cannot read the mail queue.');
        }
        $transport = Env::get('MAIL_TRANSPORT', 'log');
        if ($failed > 0 || $stuck > 0) {
            return self::row('Email queue', 'warn', "$pending pending ($stuck older than " . self::MAIL_STUCK_MINUTES . " min), $failed permanently failed. Is bin/send_mail.php scheduled? Transport: $transport.");
        }
        if ($transport === 'log') {
            return self::row('Email queue', Env::get('APP_ENV') === 'production' ? 'warn' : 'ok',
                'Transport is "log": emails are written to storage/logs/mail.log, not sent. Set MAIL_TRANSPORT=smtp for real delivery.');
        }
        return self::row('Email queue', 'ok', "$pending pending, none failed. Transport: smtp.");
    }

    public static function config(): array
    {
        $env = Env::get('APP_ENV', 'local');
        $issues = [];
        if ($env === 'production') {
            if (Env::get('APP_DEBUG') === 'true') {
                $issues[] = 'APP_DEBUG is true (error details would be shown to users)';
            }
            if (str_contains((string) Env::get('APP_URL', ''), 'localhost') || !str_starts_with((string) Env::get('APP_URL', ''), 'https://')) {
                $issues[] = 'APP_URL should be the public https:// address (it is used in emailed links)';
            }
            if (Env::get('DB_PASS') === 'peoplehub_dev') {
                $issues[] = 'DB_PASS is the development default';
            }
        }
        if (!\App\Core\Crypto::available()) {
            $issues[] = 'APP_KEY is not set, so two-factor authentication cannot be used (run php bin/make-key.php)';
        }
        if ($env === 'production' && !\App\Services\MfaService::requiredRoles()) {
            $issues[] = 'MFA_REQUIRED_ROLES is empty: consider requiring two-factor for admin and hr';
        }
        return $issues
            ? self::row('Configuration', 'warn', implode('; ', $issues) . '.')
            : self::row('Configuration', 'ok', "APP_ENV=$env.");
    }

    public static function php(): array
    {
        $need = ['pdo_mysql', 'mbstring', 'zip', 'gd', 'sodium', 'fileinfo'];
        $missing = array_values(array_filter($need, fn($e) => !extension_loaded($e)));
        if (PHP_VERSION_ID < 80200) {
            return self::row('PHP', 'fail', 'PHP ' . PHP_VERSION . ' is older than the required 8.2.');
        }
        return $missing ? self::row('PHP', 'fail', 'Missing extensions: ' . implode(', ', $missing) . '.') : self::row('PHP', 'ok', 'PHP ' . PHP_VERSION . ', required extensions loaded.');
    }

    public static function disk(): array
    {
        $free = @disk_free_space(self::root());
        $total = @disk_total_space(self::root());
        if (!$free || !$total) {
            return self::row('Disk space', 'warn', 'Cannot determine free space.');
        }
        $pct = (int) round($free / $total * 100);
        $gb = round($free / 1073741824, 1);
        return $pct < 10 ? self::row('Disk space', 'warn', "Only $pct% free ($gb GB).") : self::row('Disk space', 'ok', "$pct% free ($gb GB).");
    }

    public static function errors(): array
    {
        $log = self::root() . '/storage/logs/app.log';
        if (!is_file($log)) {
            return self::row('Application errors', 'ok', 'No error log.');
        }
        $since = time() - 86400;
        $n = 0;
        foreach (array_slice(file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -500) as $line) {
            if (preg_match('/^\[([^\]]+)\]/', $line, $m) && ($t = strtotime($m[1])) !== false && $t >= $since) {
                $n++;
            }
        }
        return $n ? self::row('Application errors', 'warn', "$n unhandled error(s) logged in the last 24 h. See storage/logs/app.log.") : self::row('Application errors', 'ok', 'None in the last 24 h.');
    }

    /** @return array{status:string,checks:array[]} */
    public static function all(): array
    {
        return self::summarise([
            self::database(), self::migrations(), self::storage(), self::backups(), self::mail(),
            self::config(), self::php(), self::disk(), self::errors(),
        ]);
    }

    /** @param array[] $checks */
    public static function summarise(array $checks): array
    {
        $statuses = array_column($checks, 'status');
        $status = in_array('fail', $statuses, true) ? 'fail' : (in_array('warn', $statuses, true) ? 'warn' : 'ok');
        return ['status' => $status, 'checks' => $checks];
    }
}
