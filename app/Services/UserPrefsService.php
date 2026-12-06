<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{DB, Prefs};

/** Appearance preferences and pinned sidebar items, stored per user so they follow the person across browsers. */
final class UserPrefsService
{
    public const MAX_PINS = 6;

    /** @return array<string,string> */
    public static function load(int $userId): array
    {
        return Prefs::parse(DB::value('SELECT ui_prefs FROM users WHERE id=?', [$userId]));
    }

    /** Replaces the stored prefs with the whitelisted subset of $input. @return array<string,string> what was stored */
    public static function save(int $userId, array $input): array
    {
        $encoded = Prefs::encode($input);
        DB::update('users', ['ui_prefs' => $encoded === '' ? null : $encoded], 'id=?', [$userId]);
        return Prefs::parse($encoded);
    }

    /** @return string[] pinned hrefs in pin order */
    public static function pins(int $userId): array
    {
        return array_column(DB::all('SELECT href FROM user_pins WHERE user_id=? ORDER BY position, created_at', [$userId]), 'href');
    }

    /**
     * Pin or unpin a sidebar item. $allowed is the set of hrefs this user can actually see, so a crafted request cannot
     * pin a page they have no access to (or anything that is not a menu item).
     * @return array{pinned?:bool,error?:string}
     */
    public static function togglePin(int $userId, string $href, array $allowed): array
    {
        if (!in_array($href, $allowed, true)) {
            return ['error' => 'That item is not in your menu.'];
        }
        if (DB::value('SELECT 1 FROM user_pins WHERE user_id=? AND href=?', [$userId, $href])) {
            DB::run('DELETE FROM user_pins WHERE user_id=? AND href=?', [$userId, $href]);
            return ['pinned' => false];
        }
        if ((int) DB::value('SELECT COUNT(*) FROM user_pins WHERE user_id=?', [$userId]) >= self::MAX_PINS) {
            return ['error' => 'You can pin up to ' . self::MAX_PINS . ' items. Unpin one first.'];
        }
        $next = (int) DB::value('SELECT COALESCE(MAX(position), -1) + 1 FROM user_pins WHERE user_id=?', [$userId]);
        DB::insert('user_pins', ['user_id' => $userId, 'href' => $href, 'position' => $next]);
        return ['pinned' => true];
    }
}
