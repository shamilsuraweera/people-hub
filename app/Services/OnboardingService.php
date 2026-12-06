<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

final class OnboardingService
{
    /** Create the checklist for a new employee and notify each assignee. @return int number of tasks created */
    public static function start(int $employeeId, ?int $templateId = null): int
    {
        $emp = DB::one('SELECT id, user_id, manager_id, hire_date, first_name, last_name FROM employees WHERE id=?', [$employeeId]);
        if (!$emp || DB::value('SELECT 1 FROM onboarding_tasks WHERE employee_id=? LIMIT 1', [$employeeId])) {
            return 0; // unknown employee, or already started (idempotent)
        }
        $templateId ??= (int) DB::value('SELECT MIN(id) FROM onboarding_templates');
        $tasks = DB::all('SELECT * FROM onboarding_template_tasks WHERE template_id=? ORDER BY due_days, id', [$templateId]);
        $name = $emp['first_name'] . ' ' . $emp['last_name'];
        $n = 0;
        foreach ($tasks as $t) {
            $assignee = self::resolveAssignee($t['assignee'], $emp);
            $due = date('Y-m-d', strtotime($emp['hire_date'] . ' +' . (int) $t['due_days'] . ' days'));
            DB::insert('onboarding_tasks', [
                'employee_id' => $employeeId, 'title' => $t['title'], 'assignee_user_id' => $assignee, 'due_date' => $due,
            ]);
            if ($assignee) {
                Notifier::user($assignee, "Onboarding task for $name: {$t['title']} (due $due)", '/onboarding');
            }
            $n++;
        }
        return $n;
    }

    private static function resolveAssignee(string $kind, array $emp): ?int
    {
        $id = match ($kind) {
            'employee' => $emp['user_id'],
            'manager' => $emp['manager_id'] ? DB::value('SELECT user_id FROM employees WHERE id=?', [$emp['manager_id']]) : null,
            default => DB::value(
                'SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name=? AND u.is_active=1 ORDER BY u.id LIMIT 1',
                [$kind]
            ),
        };
        return $id ? (int) $id : null;
    }

    /** @return string|null error */
    public static function complete(int $taskId, int $userId, bool $isManager): ?string
    {
        $t = DB::one('SELECT * FROM onboarding_tasks WHERE id=?', [$taskId]);
        if (!$t) {
            return 'Task not found.';
        }
        if ((int) $t['assignee_user_id'] !== $userId && !$isManager) {
            return 'This task is not assigned to you.';
        }
        DB::update('onboarding_tasks', ['status' => 'done', 'completed_at' => date('Y-m-d H:i:s')], "id=? AND status='open'", [$taskId]);
        return null;
    }
}
