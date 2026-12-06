<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{DB, Env};

final class Notifier
{
    public static function user(int $userId, string $message, ?string $link = null): void
    {
        $message = mb_substr($message, 0, 255);
        DB::insert('notifications', ['user_id' => $userId, 'message' => $message, 'link' => $link]);
        // Every in-app notification is also emailed (unless the user opted out in Account settings).
        Mailer::toUser($userId, 'PeopleHub: ' . mb_substr($message, 0, 80),
            $message . ($link ? "\n\nOpen: " . Mailer::url($link) : '') . "\n\nYou can turn these emails off under Account > Password.\n");
    }

    /** Notify every active user holding a permission. */
    public static function permission(string $perm, string $message, ?string $link = null): void
    {
        $ids = DB::all(
            'SELECT DISTINCT u.id FROM users u
             JOIN role_permissions rp ON rp.role_id=u.role_id JOIN permissions p ON p.id=rp.permission_id
             WHERE p.code=? AND u.is_active=1',
            [$perm]
        );
        foreach ($ids as $r) {
            self::user((int) $r['id'], $message, $link);
        }
    }

    public static function unread(int $userId): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$userId]);
    }

    /** Fire-and-forget JSON webhook (Slack/Teams-compatible "text" payload). No-op unless WEBHOOK_URL is set. */
    public static function webhook(string $text): void
    {
        $url = Env::get('WEBHOOK_URL');
        if (!$url || !function_exists('curl_init')) {
            return;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['text' => $text]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3,
        ]);
        curl_exec($ch);
        curl_close($ch);
    }
}
