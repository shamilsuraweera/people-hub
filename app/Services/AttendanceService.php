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
}
