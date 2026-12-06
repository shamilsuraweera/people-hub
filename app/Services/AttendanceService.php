<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

final class AttendanceService
{
    public const START = '09:00:00';
    public const GRACE_MIN = 15;
    public const STANDARD_HOURS = 8.0;

    /** @return array{hours:float,status:string} */
    public static function classify(?string $in, ?string $out): array
    {
        if (!$in) {
            return ['hours' => 0.0, 'status' => 'absent'];
        }
        $late = strtotime("1970-01-01 $in") > strtotime('1970-01-01 ' . self::START) + self::GRACE_MIN * 60;
        $hours = 0.0;
        if ($out) {
            $hours = max(0.0, round((strtotime("1970-01-01 $out") - strtotime("1970-01-01 $in")) / 3600, 2));
        }
        $status = $late ? 'late' : (($out && $hours < self::STANDARD_HOURS) ? 'short' : 'present');
        return ['hours' => $hours, 'status' => $status];
    }

    /** Toggle clock-in / clock-out for today. @return string message */
    public static function clock(int $employeeId): string
    {
        $today = date('Y-m-d');
        $now = date('H:i:s');
        $row = DB::one('SELECT * FROM attendance WHERE employee_id=? AND work_date=?', [$employeeId, $today]);
        if (!$row) {
            $c = self::classify($now, null);
            DB::insert('attendance', ['employee_id' => $employeeId, 'work_date' => $today, 'clock_in' => $now, 'status' => $c['status'], 'source' => 'clock']);
            return 'Clocked in at ' . substr($now, 0, 5) . '.';
        }
        if ($row['clock_out']) {
            return 'You have already clocked out today.';
        }
        $c = self::classify($row['clock_in'], $now);
        DB::update('attendance', ['clock_out' => $now, 'hours' => $c['hours'], 'status' => $c['status']], 'id=?', [$row['id']]);
        return 'Clocked out at ' . substr($now, 0, 5) . ' (' . $c['hours'] . ' h).';
    }

    /**
     * Import CSV with columns emp_no,date,clock_in,clock_out (times HH:MM or HH:MM:SS). Upserts on (employee, date).
     * @return array{imported:int,errors:array<int,array{line:int,msg:string}>}
     */
    public static function importCsv(string $path): array
    {
        $h = fopen($path, 'r');
        $header = array_map(fn($c) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c))), fgetcsv($h, null, ',', '"', '') ?: []);
        if (array_diff(['emp_no', 'date', 'clock_in', 'clock_out'], $header)) {
            return ['imported' => 0, 'errors' => [['line' => 1, 'msg' => 'Header must contain emp_no, date, clock_in, clock_out.']]];
        }
        $imported = 0;
        $errors = [];
        $line = 1;
        $timeOk = fn(string $t) => $t === '' || preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t);
        while (($cols = fgetcsv($h, null, ',', '"', '')) !== false) {
            $line++;
            if ($cols === [null] || count($cols) < count($header)) {
                continue;
            }
            $r = array_combine($header, array_map('trim', array_slice($cols, 0, count($header))));
            $emp = DB::value('SELECT id FROM employees WHERE emp_no=?', [strtoupper($r['emp_no'])]);
            if (!$emp) { $errors[] = ['line' => $line, 'msg' => "Unknown employee {$r['emp_no']}."]; continue; }
            if (!\App\Core\Validator::isDate($r['date'])) { $errors[] = ['line' => $line, 'msg' => 'Invalid date.']; continue; }
            if (!$timeOk($r['clock_in']) || !$timeOk($r['clock_out'])) { $errors[] = ['line' => $line, 'msg' => 'Invalid time (use HH:MM).']; continue; }
            $in = $r['clock_in'] !== '' ? substr($r['clock_in'] . ':00', 0, 8) : null;
            $out = $r['clock_out'] !== '' ? substr($r['clock_out'] . ':00', 0, 8) : null;
            if ($in && $out && $out <= $in) { $errors[] = ['line' => $line, 'msg' => 'Clock-out must be after clock-in.']; continue; }
            if (PayrollService::periodLocked(substr($r['date'], 0, 7))) { $errors[] = ['line' => $line, 'msg' => 'Payroll for ' . substr($r['date'], 0, 7) . ' is already approved; attendance is locked.']; continue; }
            $c = self::classify($in, $out);
            DB::run(
                'INSERT INTO attendance (employee_id,work_date,clock_in,clock_out,hours,status,source) VALUES (?,?,?,?,?,?,"import")
                 ON DUPLICATE KEY UPDATE clock_in=VALUES(clock_in),clock_out=VALUES(clock_out),hours=VALUES(hours),status=VALUES(status),source="import"',
                [$emp, $r['date'], $in, $out, $c['hours'], $c['status']]
            );
            $imported++;
        }
        fclose($h);
        return ['imported' => $imported, 'errors' => $errors];
    }

    /** Per-employee counts for a month 'YYYY-MM'. */
    public static function monthSummary(string $period, ?int $employeeId = null): array
    {
        $params = [$period];
        $filter = '';
        if ($employeeId) {
            $filter = ' AND e.id=?';
            $params[] = $employeeId;
        }
        return DB::all(
            "SELECT e.id, e.emp_no, CONCAT(e.first_name,' ',e.last_name) AS name,
                    SUM(a.status IN ('present','late','short')) AS days_present, SUM(a.status='late') AS late,
                    SUM(a.status='short') AS short, COALESCE(SUM(a.hours),0) AS hours
             FROM employees e LEFT JOIN attendance a ON a.employee_id=e.id AND DATE_FORMAT(a.work_date,'%Y-%m')=?
             WHERE e.status IN ('active','probation') $filter GROUP BY e.id ORDER BY e.emp_no",
            $params
        );
    }

    /**
     * Create or correct a day's record by hand (HR). A reason is mandatory and the before/after values go to the audit log.
     * @return array{id?:int,error?:string}
     */
    public static function saveManual(int $employeeId, string $date, ?string $in, ?string $out, bool $absent, string $reason, ?int $userId): array
    {
        $emp = DB::one('SELECT hire_date, exit_date FROM employees WHERE id=?', [$employeeId]);
        if (!$emp) {
            return ['error' => 'Employee not found.'];
        }
        if (!\App\Core\Validator::isDate($date)) {
            return ['error' => 'Enter a valid date.'];
        }
        if ($date > date('Y-m-d')) {
            return ['error' => 'You cannot record attendance for a future date.'];
        }
        if ($date < $emp['hire_date'] || ($emp['exit_date'] && $date > $emp['exit_date'])) {
            return ['error' => 'The date is outside this employee\'s period of employment.'];
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return ['error' => 'A reason for the change is required (max 255 characters).'];
        }
        if (PayrollService::periodLocked(substr($date, 0, 7))) {
            return ['error' => 'Payroll for ' . substr($date, 0, 7) . ' is already approved; attendance is locked.'];
        }
        $norm = static function (?string $t): string|false|null {
            $t = trim((string) $t);
            if ($t === '') {
                return null;
            }
            return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t) ? substr($t . ':00', 0, 8) : false;
        };
        $in = $absent ? null : $norm($in);
        $out = $absent ? null : $norm($out);
        if ($in === false || $out === false) {
            return ['error' => 'Times must look like 09:05.'];
        }
        if (!$absent && $in === null) {
            return ['error' => 'Enter a clock-in time, or tick "absent".'];
        }
        if ($in && $out && $out <= $in) {
            return ['error' => 'Clock-out must be after clock-in.'];
        }
        $c = self::classify($in, $out);
        $before = DB::one('SELECT id, clock_in, clock_out, status FROM attendance WHERE employee_id=? AND work_date=?', [$employeeId, $date]);
        DB::run(
            'INSERT INTO attendance (employee_id,work_date,clock_in,clock_out,hours,status,source) VALUES (?,?,?,?,?,?,"manual")
             ON DUPLICATE KEY UPDATE clock_in=VALUES(clock_in),clock_out=VALUES(clock_out),hours=VALUES(hours),status=VALUES(status),source="manual"',
            [$employeeId, $date, $in, $out, $c['hours'], $c['status']]
        );
        $id = (int) DB::value('SELECT id FROM attendance WHERE employee_id=? AND work_date=?', [$employeeId, $date]);
        \App\Core\Audit::log($before ? 'update' : 'create', 'attendance', $id, [
            'employee_id' => $employeeId, 'date' => $date, 'reason' => $reason,
            'before' => $before ? ['in' => $before['clock_in'], 'out' => $before['clock_out'], 'status' => $before['status']] : null,
            'after' => ['in' => $in, 'out' => $out, 'status' => $c['status']],
        ]);
        return ['id' => $id];
    }

    /** @return string|null error */
    public static function deleteRecord(int $id, string $reason): ?string
    {
        $r = DB::one('SELECT * FROM attendance WHERE id=?', [$id]);
        if (!$r) {
            return 'Record not found.';
        }
        if (trim($reason) === '') {
            return 'A reason is required to delete a record.';
        }
        if (PayrollService::periodLocked(substr($r['work_date'], 0, 7))) {
            return 'Payroll for ' . substr($r['work_date'], 0, 7) . ' is already approved; attendance is locked.';
        }
        DB::run('DELETE FROM attendance WHERE id=?', [$id]);
        \App\Core\Audit::log('delete', 'attendance', $id, ['employee_id' => (int) $r['employee_id'], 'date' => $r['work_date'], 'reason' => mb_substr(trim($reason), 0, 255)]);
        return null;
    }

    /**
     * Unexplained absences per employee for a month: working days (no weekend/holiday) from hire date up to yesterday
     * that have neither an attendance record showing presence nor an approved leave covering them.
     * Half-day leave covers the whole day for this purpose.
     * @return array<int,string[]> employee id => dates (Y-m-d)
     */
    public static function absentDates(string $period): array
    {
        $first = $period . '-01';
        $end = min(date('Y-m-t', strtotime($first)), date('Y-m-d', strtotime('yesterday')));
        if ($end < $first) {
            return [];
        }
        $holidays = LeaveService::holidaysBetween($first, $end);
        $days = [];
        for ($d = new \DateTimeImmutable($first); $d->format('Y-m-d') <= $end; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') < 6 && !in_array($d->format('Y-m-d'), $holidays, true)) {
                $days[] = $d->format('Y-m-d');
            }
        }
        $present = [];
        foreach (DB::all("SELECT employee_id, work_date FROM attendance WHERE work_date BETWEEN ? AND ? AND status IN ('present','late','short')", [$first, $end]) as $r) {
            $present[$r['employee_id']][$r['work_date']] = true;
        }
        $covered = [];
        foreach (DB::all("SELECT employee_id, start_date, end_date FROM leave_requests WHERE status='approved' AND start_date<=? AND end_date>=?", [$end, $first]) as $r) {
            for ($d = new \DateTimeImmutable(max($r['start_date'], $first)); $d->format('Y-m-d') <= min($r['end_date'], $end); $d = $d->modify('+1 day')) {
                $covered[$r['employee_id']][$d->format('Y-m-d')] = true;
            }
        }
        $out = [];
        foreach (DB::all("SELECT id, hire_date, exit_date FROM employees WHERE status IN ('active','probation')") as $e) {
            $dates = [];
            foreach ($days as $day) {
                if ($day < $e['hire_date'] || ($e['exit_date'] && $day > $e['exit_date'])) {
                    continue;
                }
                if (!isset($present[$e['id']][$day]) && !isset($covered[$e['id']][$day])) {
                    $dates[] = $day;
                }
            }
            $out[(int) $e['id']] = $dates;
        }
        return $out;
    }

    /** @return array<int,int> employee id => number of unexplained absence days */
    public static function absentDays(string $period): array
    {
        return array_map('count', self::absentDates($period));
    }

    /** Employees with at least one attendance record in the month (i.e. whose attendance is actually being captured). @return array<int,true> */
    public static function trackedEmployees(string $period): array
    {
        $out = [];
        foreach (DB::all("SELECT DISTINCT employee_id FROM attendance WHERE DATE_FORMAT(work_date,'%Y-%m')=?", [$period]) as $r) {
            $out[(int) $r['employee_id']] = true;
        }
        return $out;
    }
}
