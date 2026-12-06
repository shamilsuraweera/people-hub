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
        'palette' => ['neutral', 'warm', 'ocean', 'forest', 'plum'],                     // absent = slate
        'accent' => ['indigo', 'violet', 'teal', 'green', 'orange', 'amber', 'rose'],   // absent = the palette's own brand
        'font' => ['manrope', 'humanist', 'serif', 'mono'],                              // absent = system sans
        'text' => ['small', 'large'],                                                   // absent = medium
        'density' => ['compact', 'spacious'],                                           // absent = comfortable
        'corners' => ['sharp', 'soft'],                                                 // absent = medium
        'icons' => ['filled'],                                                          // absent = outline icons (filled when selected)
        'motion' => ['reduce'],                                                         // absent = follow the system
        'nav' => ['collapsed'],                                                         // absent = expanded sidebar
    ];

    /** @return array<string,string> only whitelisted key/value pairs */
    public static function parse(?string $cookie): array
    {
        if ($cookie === null || $cookie === '' || strlen($cookie) > 400) {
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

    /** @return array<string,string[]> key => allowed values (for building the Appearance form) */
    public static function options(): array
    {
        return self::ALLOWED;
    }

    /** Whitelisted prefs -> the cookie / database string. */
    public static function encode(array $prefs): string
    {
        $clean = [];
        foreach (self::ALLOWED as $k => $values) {
            if (isset($prefs[$k]) && is_string($prefs[$k]) && in_array($prefs[$k], $values, true)) {
                $clean[$k] = $prefs[$k];
            }
        }
        return http_build_query($clean);
    }

    /** Write the cookie the server reads on every page (and keep $_COOKIE in step for this request). */
    public static function setCookie(string $encoded): void
    {
        $_COOKIE[self::COOKIE] = $encoded;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, $encoded, [
                'expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax',
                'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
            ]);
        }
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
