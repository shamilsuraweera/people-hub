<?php
declare(strict_types=1);

namespace App\Core;

/** The sidebar's single source of truth: sections, rows, icons and the permissions that reveal them. */
final class Nav
{
    /**
     * @param string|string[]|null $perm  permission (or any-of list) required; null = everyone signed in
     * @param string|null $needs         'employee' = only for accounts linked to an employee record
     */
    private static function item(string $href, string $label, string $icon, string|array|null $perm = null, ?string $needs = null, string $desc = ''): array
    {
        return compact('href', 'label', 'icon', 'perm', 'needs', 'desc');
    }

    /** @return array<int,array{title:string,items:array}> */
    public static function definition(?int $employeeId): array
    {
        return [
            ['title' => 'Overview', 'about' => 'Where you land.', 'items' => [
                self::item('/', 'Dashboard', 'home', desc: 'Headcount, upcoming holidays and quick numbers.'),
            ]],
            ['title' => 'People', 'about' => 'Your colleagues and joiners.', 'items' => [
                self::item('/employees', 'Employees', 'people', 'employees.view', desc: 'Find people, open profiles, import and export.'),
                self::item('/onboarding', 'Onboarding', 'clipboard_task', desc: 'Checklists for new joiners and who owes what.'),
                self::item('/employees/' . (int) $employeeId, 'My profile', 'person', null, 'employee', 'Your own details, pay and documents.'),
            ]],
            ['title' => 'Time', 'about' => 'Attendance, leave and holidays.', 'items' => [
                self::item('/attendance', 'Attendance', 'clock', desc: 'Clock in and out, see absences and query one.'),
                self::item('/leave', 'My leave', 'beach', 'leave.request', 'employee', 'Balances and your leave requests.'),
                self::item('/leave/approvals', 'Leave approvals', 'task_list_square_ltr', ['leave.approve', 'leave.manage'], desc: 'Requests waiting for your decision.'),
                self::item('/holidays', 'Holidays', 'calendar_star', desc: 'The company holiday calendar.'),
            ]],
            ['title' => 'Pay', 'about' => 'Salary and payslips.', 'items' => [
                self::item('/payroll', 'Payroll', 'money', 'payroll.manage', desc: 'Calculate, approve and lock monthly runs.'),
                self::item('/payslips', 'My payslips', 'receipt', null, 'employee', 'View and download your payslips.'),
            ]],
            ['title' => 'Insights', 'about' => 'Numbers for decisions.', 'items' => [
                self::item('/reports', 'Reports', 'data_bar_vertical', 'reports.view', desc: 'Headcount, attrition, leave and payroll cost.'),
            ]],
            ['title' => 'Admin', 'about' => 'Running the system.', 'items' => [
                self::item('/users', 'Users', 'person_lock', 'users.manage', desc: 'Accounts, roles and password resets.'),
                self::item('/audit', 'Audit log', 'history', 'audit.view', desc: 'Who did what, and when.'),
                self::item('/admin/status', 'System status', 'data_line', 'users.manage', desc: 'Backups, email queue and health checks.'),
            ]],
            ['title' => 'Account', 'about' => 'Your own settings.', 'items' => [
                self::item('/account/password', 'Password', 'lock_closed', desc: 'Change your password and email preference.'),
                self::item('/account/security', 'Security', 'person_lock', desc: 'Two-factor authentication and recovery codes.'),
                self::item('/account/appearance', 'Appearance', 'color', desc: 'Theme, palette, font, density and more.'),
                self::item('/tokens', 'API tokens', 'key', desc: 'Keys for scripts that use the REST API.'),
            ]],
        ];
    }

    /**
     * Visible sections for the current user, with the active row flagged (the longest matching path wins,
     * so /leave/approvals highlights "Leave approvals", not "My leave").
     * @param callable(string):bool $can
     */
    public static function visible(?int $employeeId, string $path, callable $can): array
    {
        $sections = [];
        $best = ['len' => -1, 'si' => -1, 'ii' => -1];
        foreach (self::definition($employeeId) as $si => $section) {
            $items = [];
            foreach ($section['items'] as $item) {
                if ($item['needs'] === 'employee' && !$employeeId) { continue; }
                $perms = (array) $item['perm'];
                if ($perms && !array_filter($perms, $can)) { continue; }
                $item['active'] = false;
                $ii = count($items);
                $match = $item['href'] === '/' ? ($path === '/') : ($path === $item['href'] || str_starts_with($path, $item['href'] . '/'));
                if ($match && strlen($item['href']) > $best['len']) {
                    $best = ['len' => strlen($item['href']), 'si' => count($sections), 'ii' => $ii];
                }
                $items[] = $item;
            }
            if ($items) {
                $sections[] = ['title' => $section['title'], 'about' => $section['about'], 'items' => $items];
            }
        }
        if ($best['si'] >= 0) {
            $sections[$best['si']]['items'][$best['ii']]['active'] = true;
        }
        return $sections;
    }

    /**
     * Move pinned items into a "Pinned" section at the top, in pin order (an item shows once: pinned or in its own section).
     * @param string[] $pins hrefs
     */
    public static function withPins(array $sections, array $pins): array
    {
        $pinned = [];
        foreach ($sections as $si => $section) {
            foreach ($section['items'] as $ii => $item) {
                if (($pos = array_search($item['href'], $pins, true)) !== false) {
                    $item['pinned'] = true;
                    $pinned[$pos] = $item;
                    unset($sections[$si]['items'][$ii]);
                }
            }
        }
        $sections = array_values(array_filter($sections, fn($s) => $s['items']));
        if ($pinned) {
            ksort($pinned);
            array_unshift($sections, ['title' => 'Pinned', 'about' => 'Your shortcuts.', 'items' => array_values($pinned)]);
        }
        return $sections;
    }

    /** @return string[] every href in the visible sections (the only things a user may pin) */
    public static function hrefs(array $sections): array
    {
        return array_merge(...array_map(fn($s) => array_column($s['items'], 'href'), $sections ?: [['items' => []]]));
    }

    /** Every icon name the navigation uses (guards against drift from ui/icons.json). */
    public static function iconNames(): array
    {
        $names = [];
        foreach (self::definition(1) as $s) {
            foreach ($s['items'] as $i) { $names[] = $i['icon']; }
        }
        return array_values(array_unique($names));
    }
}
