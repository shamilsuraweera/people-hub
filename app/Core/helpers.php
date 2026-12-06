<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;

/** HTML-escape. Use for every piece of user data in views. */
function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function can(string $perm): bool
{
    return Auth::can($perm);
}

function flash(?string $type = null, ?string $msg = null): ?array
{
    if ($type !== null) {
        $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function old(string $key, mixed $default = ''): string
{
    return e($_SESSION['old'][$key] ?? $default);
}

function money(mixed $v): string
{
    return number_format((float) $v, 2);
}

/** Names in ui/icons.json (the one place icon names are chosen). */
function icon_names(): array
{
    static $names = null;
    return $names ??= json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/ui/icons.json'), true)['icons'] ?? [];
}

/** Fluent icon from the SVG sprite. $filled = selected/active/on. Unknown names render nothing. */
function icon(string $name, bool $filled = false, string $class = 'size-4'): string
{
    if (!in_array($name, icon_names(), true)) {
        return '';
    }
    return '<svg class="i ' . e($class) . '" aria-hidden="true" focusable="false"><use href="' . asset('icons.svg') . '#i-' . $name . ($filled ? '-filled' : '') . '"></use></svg>';
}

/** URL for a file under public/assets with a cache-busting version taken from the file's mtime. */
function asset(string $path): string
{
    $file = dirname(__DIR__, 2) . '/public/assets/' . $path;
    return '/assets/' . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Status pill. Colour carries meaning, the text always carries it too (never colour alone). */
function status_pill(string $status, ?string $label = null): string
{
    $tone = match ($status) {
        'active', 'approved', 'locked', 'present', 'done' => 'success',
        'probation', 'pending_manager', 'pending_hr', 'draft', 'late', 'short', 'open' => 'warning',
        'resigned', 'terminated', 'rejected', 'absent', 'disabled', 'cancelled' => 'danger',
        default => 'plain',
    };
    return '<span class="pill pill-' . $tone . '">' . e($label ?? str_replace('_', ' ', $status)) . '</span>';
}
