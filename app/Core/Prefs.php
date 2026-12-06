<?php
declare(strict_types=1);

namespace App\Core;

/**
 * UI preferences, kept in a cookie so the server can render them straight into <html data-*> (no flash of the wrong
 * theme, and no inline script, which the CSP forbids). The cookie is user-controlled, so every value is whitelisted.
 */
final class Prefs
{
    public const COOKIE = 'ph_prefs';
    public const ALLOWED = [
        'theme' => ['light', 'dark'],                                                   // absent = follow the system
        'accent' => ['indigo', 'violet', 'teal', 'green', 'orange', 'amber', 'rose'],   // absent = default brand blue
        'nav' => ['collapsed'],                                                         // absent = expanded sidebar
    ];

    /** @return array<string,string> only whitelisted key/value pairs */
    public static function parse(?string $cookie): array
    {
        if ($cookie === null || $cookie === '' || strlen($cookie) > 200) {
            return [];
        }
        parse_str($cookie, $raw);
        $out = [];
        foreach (self::ALLOWED as $key => $values) {
            $v = $raw[$key] ?? null;
            if (is_string($v) && in_array($v, $values, true)) {
                $out[$key] = $v;
            }
        }
        return $out;
    }

    public static function fromRequest(): array
    {
        return self::parse($_COOKIE[self::COOKIE] ?? null);
    }

    /** Attribute string for the <html> tag; safe because every value came from the whitelist. */
    public static function htmlAttrs(array $prefs): string
    {
        $parts = [];
        foreach ($prefs as $k => $v) {
            if (isset(self::ALLOWED[$k]) && in_array($v, self::ALLOWED[$k], true)) {
                $parts[] = 'data-' . $k . '="' . $v . '"';
            }
        }
        return implode(' ', $parts);
    }
}
