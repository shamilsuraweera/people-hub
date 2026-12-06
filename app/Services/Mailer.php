<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{DB, Env};
use App\Mail\{LogTransport, MailTransport, SmtpTransport};

/**
 * Outbound email through a database queue, so a slow or failing mail server never breaks a web request.
 * MAIL_TRANSPORT=log (default, writes storage/logs/mail.log) or smtp. With the log transport mail is sent inline;
 * with smtp it waits for `php bin/send_mail.php` (schedule every minute) unless MAIL_SYNC=true.
 */
final class Mailer
{
    public const MAX_ATTEMPTS = 5;
    private static ?MailTransport $transport = null;

    public static function setTransport(?MailTransport $t): void
    {
        self::$transport = $t;
    }

    private static function transport(): MailTransport
    {
        return self::$transport ??= (Env::get('MAIL_TRANSPORT', 'log') === 'smtp' ? new SmtpTransport() : new LogTransport());
    }

    private static function sync(): bool
    {
        $v = Env::get('MAIL_SYNC');
        return $v !== null ? $v === 'true' : Env::get('MAIL_TRANSPORT', 'log') !== 'smtp';
    }

    /** Link base for emails; from config, never from the request's Host header. */
    public static function url(string $path): string
    {
        return rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/') . $path;
    }

    public static function queue(string $toEmail, ?string $toName, string $subject, string $body): int
    {
        $id = DB::insert('mail_queue', [
            'to_email' => $toEmail,
            'to_name' => $toName !== null ? self::oneLine($toName) : null,
            'subject' => mb_substr(self::oneLine($subject), 0, 200),
            'body' => $body,
        ]);
        if (self::sync()) {
            self::deliver($id);
        }
        return $id;
    }

    /** Email a user about something, unless they opted out. Security mail passes $force=true. */
    public static function toUser(int $userId, string $subject, string $body, bool $force = false): void
    {
        $u = DB::one('SELECT name, email, notify_email, is_active FROM users WHERE id=?', [$userId]);
        if (!$u || !$u['is_active'] || (!$force && !$u['notify_email'])) {
            return;
        }
        self::queue($u['email'], $u['name'], $subject, $body);
    }

    /** Send pending messages, oldest first. @return array{sent:int,failed:int} */
    public static function flush(int $limit = 50): array
    {
        $out = ['sent' => 0, 'failed' => 0];
        $ids = DB::all("SELECT id FROM mail_queue WHERE status='pending' ORDER BY id LIMIT " . (int) $limit);
        foreach ($ids as $r) {
            self::deliver((int) $r['id']) ? $out['sent']++ : $out['failed']++;
        }
        return $out;
    }

    private static function deliver(int $id): bool
    {
        $m = DB::one("SELECT * FROM mail_queue WHERE id=? AND status='pending'", [$id]);
        if (!$m) {
            return false;
        }
        try {
            self::transport()->send($m);
            DB::update('mail_queue', ['status' => 'sent', 'attempts' => $m['attempts'] + 1, 'sent_at' => date('Y-m-d H:i:s'), 'last_error' => null], 'id=?', [$id]);
            return true;
        } catch (\Throwable $e) {
            $attempts = (int) $m['attempts'] + 1;
            DB::update('mail_queue', [
                'attempts' => $attempts,
                'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
                'last_error' => mb_substr($e->getMessage(), 0, 255),
            ], 'id=?', [$id]);
            return false;
        }
    }

    private static function oneLine(string $s): string
    {
        return trim(preg_replace('/[\r\n]+/', ' ', $s));
    }
}
