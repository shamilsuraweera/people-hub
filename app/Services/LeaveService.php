<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

final class LeaveService
{
    /** Create this year's balance rows for an employee, prorated by hire month in the hire year. */
    public static function initBalances(int $employeeId, string $hireDate, ?int $year = null): void
    {
        $year ??= (int) date('Y');
        $hire = new \DateTimeImmutable($hireDate);
        $factor = 1.0;
        if ((int) $hire->format('Y') === $year) {
            $factor = (13 - (int) $hire->format('n')) / 12;
        }
        foreach (DB::all('SELECT id, annual_days FROM leave_types') as $t) {
            $entitled = round($t['annual_days'] * $factor * 2) / 2; // nearest half day
            DB::run(
                'INSERT IGNORE INTO leave_balances (employee_id, leave_type_id, year, entitled) VALUES (?,?,?,?)',
                [$employeeId, $t['id'], $year, $entitled]
            );
        }
    }

    /**
     * Working days between two dates inclusive, excluding Sat/Sun and the given holidays (Y-m-d strings).
     */
    public static function workingDays(string $start, string $end, array $holidays = [], bool $half = false): float
    {
        $d = new \DateTimeImmutable($start);
        $last = new \DateTimeImmutable($end);
        if ($last < $d) {
            return 0.0;
        }
        $n = 0;
        for (; $d <= $last; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') >= 6 || in_array($d->format('Y-m-d'), $holidays, true)) {
                continue;
            }
            $n++;
        }
        return $half && $n === 1 ? 0.5 : (float) $n;
    }

    public static function holidaysBetween(string $start, string $end): array
    {
        return array_column(DB::all('SELECT holiday_date FROM holidays WHERE holiday_date BETWEEN ? AND ?', [$start, $end]), 'holiday_date');
    }

    /** Days still available: entitled - used - already requested and awaiting a decision. */
    public static function available(int $employeeId, int $typeId, int $year): float
    {
        $b = DB::one('SELECT entitled, used FROM leave_balances WHERE employee_id=? AND leave_type_id=? AND year=?', [$employeeId, $typeId, $year]);
        if (!$b) {
            return 0.0;
        }
        $pending = (float) DB::value(
            "SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE employee_id=? AND leave_type_id=? AND YEAR(start_date)=?
             AND status IN ('pending_manager','pending_hr')",
            [$employeeId, $typeId, $year]
        );
        return (float) $b['entitled'] - (float) $b['used'] - $pending;
    }

    /** @return array{id?:int,error?:string} */
    public static function submit(int $employeeId, int $typeId, string $start, string $end, bool $half, string $reason): array
    {
        if ($end < $start) {
            return ['error' => 'End date cannot be before the start date.'];
        }
        if (substr($start, 0, 4) !== substr($end, 0, 4)) {
            return ['error' => 'Split requests that span two years into two requests.'];
        }
        $type = DB::one('SELECT * FROM leave_types WHERE id=?', [$typeId]);
        if (!$type) {
            return ['error' => 'Unknown leave type.'];
        }
        $days = self::workingDays($start, $end, self::holidaysBetween($start, $end), $half);
        if ($days <= 0) {
            return ['error' => 'The selected dates contain no working days.'];
        }
        if (DB::value(
            "SELECT 1 FROM leave_requests WHERE employee_id=? AND status IN ('pending_manager','pending_hr','approved')
             AND start_date <= ? AND end_date >= ? LIMIT 1",
            [$employeeId, $end, $start]
        )) {
            return ['error' => 'You already have a leave request overlapping these dates.'];
        }
        $year = (int) substr($start, 0, 4);
        if ($type['code'] !== 'NOPAY' && self::available($employeeId, $typeId, $year) < $days) {
            return ['error' => 'Not enough ' . $type['name'] . ' leave balance for ' . $days . ' day(s).'];
        }

        $emp = DB::one('SELECT id, first_name, last_name, manager_id FROM employees WHERE id=?', [$employeeId]);
        $mgrUser = $emp['manager_id'] ? DB::one('SELECT user_id FROM employees WHERE id=?', [$emp['manager_id']]) : null;
        // Without a manager who can log in, the manager step is skipped.
        $needsManager = $mgrUser && $mgrUser['user_id'];
        $status = $needsManager ? 'pending_manager' : 'pending_hr';

        $id = DB::insert('leave_requests', [
            'employee_id' => $employeeId, 'leave_type_id' => $typeId, 'start_date' => $start, 'end_date' => $end,
            'days' => $days, 'half_day' => $half ? 1 : 0, 'reason' => $reason ?: null, 'status' => $status,
            'manager_id' => $emp['manager_id'],
        ]);
        $who = $emp['first_name'] . ' ' . $emp['last_name'];
        $msg = "$who requested $days day(s) {$type['name']} leave ($start to $end).";
        if ($needsManager) {
            Notifier::user((int) $mgrUser['user_id'], $msg, '/leave/approvals');
        } else {
            Notifier::permission('leave.manage', $msg, '/leave/approvals');
        }
        return ['id' => $id];
    }

    /**
     * Apply an approve/reject decision. $step is 'manager' or 'hr'. Caller has already checked permissions.
     * @return string|null error message
     */
    public static function decide(int $requestId, string $step, bool $approve, int $actorUserId, string $comment): ?string
    {
        return DB::transaction(function () use ($requestId, $step, $approve, $actorUserId, $comment) {
            $r = DB::one('SELECT * FROM leave_requests WHERE id=? FOR UPDATE', [$requestId]);
            $expected = $step === 'manager' ? 'pending_manager' : 'pending_hr';
            if (!$r || $r['status'] !== $expected) {
                return 'This request is no longer awaiting your decision.';
            }
            $actorEmp = DB::value('SELECT id FROM employees WHERE user_id=?', [$actorUserId]);
            if ($actorEmp && (int) $actorEmp === (int) $r['employee_id']) {
                return 'You cannot decide your own leave request.';
            }
            $now = date('Y-m-d H:i:s');
            $comment = mb_substr($comment, 0, 255) ?: null;
            $fields = $step === 'manager'
                ? ['manager_at' => $now, 'manager_comment' => $comment]
                : ['hr_at' => $now, 'hr_comment' => $comment, 'hr_user_id' => $actorUserId];

            if (!$approve) {
                $fields['status'] = 'rejected';
            } elseif ($step === 'manager') {
                $fields['status'] = 'pending_hr';
            } else {
                $fields['status'] = 'approved';
                $year = (int) substr($r['start_date'], 0, 4);
                $type = DB::one('SELECT code FROM leave_types WHERE id=?', [$r['leave_type_id']]);
                if ($type['code'] === 'NOPAY') {
                    DB::run('INSERT INTO leave_balances (employee_id,leave_type_id,year,entitled,used) VALUES (?,?,?,0,?)
                             ON DUPLICATE KEY UPDATE used=used+VALUES(used)', [$r['employee_id'], $r['leave_type_id'], $year, $r['days']]);
                } else {
                    DB::run('UPDATE leave_balances SET used=used+? WHERE employee_id=? AND leave_type_id=? AND year=?',
                        [$r['days'], $r['employee_id'], $r['leave_type_id'], $year]);
                }
            }
            DB::update('leave_requests', $fields, 'id=?', [$requestId]);
            \App\Core\Audit::log($approve ? 'approve' : 'reject', 'leave_request', $requestId, ['step' => $step]);

            $empUser = DB::value('SELECT user_id FROM employees WHERE id=?', [$r['employee_id']]);
            $verb = $approve ? ($fields['status'] === 'approved' ? 'approved' : 'approved by your manager and sent to HR') : 'rejected';
            if ($empUser) {
                Notifier::user((int) $empUser, "Your leave request ({$r['start_date']} to {$r['end_date']}) was $verb.", '/leave');
            }
            if ($approve && $fields['status'] === 'pending_hr') {
                Notifier::permission('leave.manage', 'A leave request is waiting for HR approval.', '/leave/approvals');
            }
            if ($fields['status'] === 'approved') {
                $name = DB::value("SELECT CONCAT(first_name,' ',last_name) FROM employees WHERE id=?", [$r['employee_id']]);
                Notifier::webhook("Leave approved: $name, {$r['days']} day(s), {$r['start_date']} to {$r['end_date']}.");
            }
            return null;
        });
    }

    public static function cancel(int $requestId, int $employeeId): bool
    {
        $n = DB::update('leave_requests', ['status' => 'cancelled'], "id=? AND employee_id=? AND status IN ('pending_manager','pending_hr')", [$requestId, $employeeId]);
        return $n > 0;
    }

    /**
     * After a holiday is added or removed, re-count the days of requests that are still awaiting a decision
     * and cover that date. Approved requests are never touched (their balance has already been deducted).
     * A request that would drop to zero days is left unchanged for the approver to reject.
     * @return int number of requests updated
     */
    public static function recalcPending(string $date): int
    {
        $n = 0;
        foreach (DB::all(
            "SELECT id, start_date, end_date, half_day, days FROM leave_requests
             WHERE status IN ('pending_manager','pending_hr') AND start_date<=? AND end_date>=?",
            [$date, $date]
        ) as $r) {
            $days = self::workingDays($r['start_date'], $r['end_date'], self::holidaysBetween($r['start_date'], $r['end_date']), (bool) $r['half_day']);
            if ($days > 0 && abs($days - (float) $r['days']) > 0.001) {
                DB::update('leave_requests', ['days' => $days], 'id=?', [$r['id']]);
                $n++;
            }
        }
        return $n;
    }
}
