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
    private static function item(string $href, string $label, string $icon, string|array|null $perm = null, ?string $needs = null): array
    {
        return compact('href', 'label', 'icon', 'perm', 'needs');
    }

    /** @return array<int,array{title:string,items:array}> */
    public static function definition(?int $employeeId): array
    {
        return [
            ['title' => 'Overview', 'items' => [
                self::item('/', 'Dashboard', 'home'),
            ]],
            ['title' => 'People', 'items' => [
                self::item('/employees', 'Employees', 'people', 'employees.view'),
                self::item('/onboarding', 'Onboarding', 'clipboard_task'),
                self::item('/employees/' . (int) $employeeId, 'My profile', 'person', null, 'employee'),
            ]],
            ['title' => 'Time', 'items' => [
                self::item('/attendance', 'Attendance', 'clock'),
                self::item('/leave', 'My leave', 'beach', 'leave.request', 'employee'),
                self::item('/leave/approvals', 'Leave approvals', 'task_list_square_ltr', ['leave.approve', 'leave.manage']),
                self::item('/holidays', 'Holidays', 'calendar_star'),
            ]],
            ['title' => 'Pay', 'items' => [
                self::item('/payroll', 'Payroll', 'money', 'payroll.manage'),
                self::item('/payslips', 'My payslips', 'receipt', null, 'employee'),
            ]],
            ['title' => 'Insights', 'items' => [
                self::item('/reports', 'Reports', 'data_bar_vertical', 'reports.view'),
            ]],
            ['title' => 'Admin', 'items' => [
                self::item('/users', 'Users', 'person_lock', 'users.manage'),
                self::item('/audit', 'Audit log', 'history', 'audit.view'),
                self::item('/admin/status', 'System status', 'data_line', 'users.manage'),
            ]],
            ['title' => 'Account', 'items' => [
                self::item('/account/password', 'Password', 'lock_closed'),
                self::item('/tokens', 'API tokens', 'key'),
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
                $sections[] = ['title' => $section['title'], 'items' => $items];
            }
        }
        if ($best['si'] >= 0) {
            $sections[$best['si']]['items'][$best['ii']]['active'] = true;
        }
        return $sections;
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
