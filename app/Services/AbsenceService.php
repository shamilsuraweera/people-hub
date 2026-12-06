<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, DB};

/** The employee-facing side of unexplained absences: see them before payroll is approved, query them, get a decision. */
final class AbsenceService
{
    /** @return string[] this employee's unexplained absence dates for the month; empty if their attendance isn't being tracked (matches payroll) */
    public static function datesFor(int $employeeId, string $period): array
    {
        if (!isset(AttendanceService::trackedEmployees($period)[$employeeId])) {
            return [];
        }
        return AttendanceService::absentDates($period)[$employeeId] ?? [];
    }

    /** @return array<string,array> date => query row */
    public static function queriesFor(int $employeeId, string $period): array
    {
        $out = [];
        foreach (DB::all("SELECT * FROM absence_queries WHERE employee_id=? AND DATE_FORMAT(work_date,'%Y-%m')=? ORDER BY work_date", [$employeeId, $period]) as $q) {
            $out[$q['work_date']] = $q;
        }
        return $out;
    }

    public static function openCount(string $period): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM absence_queries WHERE status='open' AND DATE_FORMAT(work_date,'%Y-%m')=?", [$period]);
    }

    /** @return array[] open queries, oldest first, for HR */
    public static function openQueries(?string $period = null): array
    {
        return DB::all(
            "SELECT q.*, e.emp_no, CONCAT(e.first_name,' ',e.last_name) AS name FROM absence_queries q JOIN employees e ON e.id=q.employee_id
             WHERE q.status='open'" . ($period ? " AND DATE_FORMAT(q.work_date,'%Y-%m')=?" : '') . ' ORDER BY q.work_date, q.id',
            $period ? [$period] : []
        );
    }

    /** @return string|null error */
    public static function raise(int $employeeId, string $date, string $note): ?string
    {
        $note = trim($note);
        if (mb_strlen($note) < 3 || mb_strlen($note) > 255) {
            return 'Explain in 3 to 255 characters why this is not an absence (for example: worked from the client site, forgot to clock in).';
        }
        $period = substr($date, 0, 7);
        if (PayrollService::periodLocked($period)) {
            return "Payroll for $period is already approved, so this can no longer be queried.";
        }
        if (!in_array($date, self::datesFor($employeeId, $period), true)) {
            return 'That date is not one of your unexplained absences.';
        }
        if (DB::value('SELECT 1 FROM absence_queries WHERE employee_id=? AND work_date=?', [$employeeId, $date])) {
            return 'You have already queried that date.';
        }
        $id = DB::insert('absence_queries', ['employee_id' => $employeeId, 'work_date' => $date, 'note' => $note]);
        Audit::log('create', 'absence_query', $id, ['employee_id' => $employeeId, 'date' => $date]);
        $name = (string) DB::value("SELECT CONCAT(first_name,' ',last_name) FROM employees WHERE id=?", [$employeeId]);
        Notifier::permission('attendance.manage', "$name queried an absence on $date: $note", '/attendance?period=' . $period);
        return null;
    }

    /** @return string|null error */
    public static function resolve(int $queryId, int $userId, string $resolution): ?string
    {
        $resolution = trim($resolution);
        if (mb_strlen($resolution) < 3 || mb_strlen($resolution) > 255) {
            return 'Write a short outcome (3 to 255 characters), for example: attendance corrected, or absence confirmed.';
        }
        $q = DB::one("SELECT q.*, e.user_id FROM absence_queries q JOIN employees e ON e.id=q.employee_id WHERE q.id=? AND q.status='open'", [$queryId]);
        if (!$q) {
            return 'That query is already resolved or does not exist.';
        }
        DB::update('absence_queries', ['status' => 'resolved', 'resolution' => $resolution, 'resolved_by' => $userId, 'resolved_at' => date('Y-m-d H:i:s')], 'id=?', [$queryId]);
        Audit::log('resolve', 'absence_query', $queryId);
        if ($q['user_id']) {
            Notifier::user((int) $q['user_id'], "Your absence query for {$q['work_date']} was resolved: $resolution", '/attendance?period=' . substr($q['work_date'], 0, 7));
        }
        return null;
    }

    /**
     * Tell every employee on a draft run who is being docked what, and when to object. Idempotent per day per person
     * (Notifier messages are identical, so the reminder job's same-day guard is mirrored here).
     * @return array{error?:string,notified?:int}
     */
    public static function notifyRun(int $runId): array
    {
        $run = DB::one('SELECT * FROM payroll_runs WHERE id=?', [$runId]);
        if (!$run || $run['status'] !== 'draft') {
            return ['error' => 'Notices go out while the run is still a draft.'];
        }
        if (!$run['include_absences']) {
            return ['error' => 'This run does not deduct absences, so there is nothing to announce.'];
        }
        $n = 0;
        $dates = AttendanceService::absentDates($run['period']);
        foreach (DB::all('SELECT e.id, e.user_id FROM payslips p JOIN employees e ON e.id=p.employee_id WHERE p.run_id=? AND p.absent_days > 0 AND e.user_id IS NOT NULL', [$runId]) as $r) {
            $list = array_map(fn($d) => date('D j M', strtotime($d)), $dates[(int) $r['id']] ?? []);
            if (!$list) {
                continue;
            }
            $msg = 'Payroll for ' . $run['period'] . ' will deduct ' . count($list) . ' unexplained absence day(s): ' . implode(', ', $list) . '. Query any that are wrong before it is approved.';
            if (DB::value('SELECT 1 FROM notifications WHERE user_id=? AND message=? AND DATE(created_at)=CURDATE()', [$r['user_id'], mb_substr($msg, 0, 255)])) {
                continue;
            }
            Notifier::user((int) $r['user_id'], $msg, '/attendance?period=' . $run['period']);
            $n++;
        }
        DB::update('payroll_runs', ['absence_notice_at' => date('Y-m-d H:i:s')], 'id=?', [$runId]);
        Audit::log('absence_notice', 'payroll_run', $runId, ['notified' => $n]);
        return ['notified' => $n];
    }
}
