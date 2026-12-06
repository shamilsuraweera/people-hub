<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, DB, Validator};

final class HolidayService
{
    public static function forYear(int $year): array
    {
        return DB::all('SELECT * FROM holidays WHERE YEAR(holiday_date)=? ORDER BY holiday_date', [$year]);
    }

    public static function upcoming(int $limit = 3): array
    {
        return DB::all('SELECT holiday_date, name FROM holidays WHERE holiday_date >= CURDATE() ORDER BY holiday_date LIMIT ' . (int) $limit);
    }

    /** @return array{id?:int,error?:string,recalculated?:int} */
    public static function add(string $date, string $name): array
    {
        $name = trim($name);
        if (!Validator::isDate($date)) {
            return ['error' => 'Enter a valid date.'];
        }
        if ($name === '' || mb_strlen($name) > 100) {
            return ['error' => 'Enter a holiday name (max 100 characters).'];
        }
        if (PayrollService::periodLocked(substr($date, 0, 7))) {
            return ['error' => 'Payroll for ' . substr($date, 0, 7) . ' is already approved; the calendar for that month is locked.'];
        }
        if (DB::value('SELECT 1 FROM holidays WHERE holiday_date=?', [$date])) {
            return ['error' => 'A holiday already exists on ' . $date . '.'];
        }
        $id = DB::insert('holidays', ['holiday_date' => $date, 'name' => $name]);
        $n = LeaveService::recalcPending($date);
        Audit::log('create', 'holiday', $id, ['date' => $date, 'name' => $name, 'pending_leave_recalculated' => $n]);
        return ['id' => $id, 'recalculated' => $n];
    }

    /** @return array{error?:string,recalculated?:int} */
    public static function delete(int $id): array
    {
        $h = DB::one('SELECT * FROM holidays WHERE id=?', [$id]);
        if (!$h) {
            return ['error' => 'Holiday not found.'];
        }
        if (PayrollService::periodLocked(substr($h['holiday_date'], 0, 7))) {
            return ['error' => 'Payroll for ' . substr($h['holiday_date'], 0, 7) . ' is already approved; the calendar for that month is locked.'];
        }
        DB::run('DELETE FROM holidays WHERE id=?', [$id]);
        $n = LeaveService::recalcPending($h['holiday_date']);
        Audit::log('delete', 'holiday', $id, ['date' => $h['holiday_date'], 'name' => $h['name'], 'pending_leave_recalculated' => $n]);
        return ['recalculated' => $n];
    }

    /**
     * CSV with columns date,name. Existing dates are skipped, not overwritten.
     * @return array{added:int,skipped:int,errors:array<int,array{line:int,msg:string}>}
     */
    public static function importCsv(string $path): array
    {
        $h = fopen($path, 'r');
        $header = array_map(fn($c) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c))), fgetcsv($h, null, ',', '"', '') ?: []);
        if (array_diff(['date', 'name'], $header)) {
            return ['added' => 0, 'skipped' => 0, 'errors' => [['line' => 1, 'msg' => 'Header must contain date and name.']]];
        }
        $added = $skipped = 0;
        $errors = [];
        $line = 1;
        while (($cols = fgetcsv($h, null, ',', '"', '')) !== false) {
            $line++;
            if ($cols === [null] || count($cols) < count($header)) {
                continue;
            }
            $r = array_combine($header, array_map('trim', array_slice($cols, 0, count($header))));
            $res = self::add($r['date'], $r['name']);
            if (isset($res['error'])) {
                str_contains($res['error'], 'already exists') ? $skipped++ : $errors[] = ['line' => $line, 'msg' => $res['error']];
            } else {
                $added++;
            }
        }
        fclose($h);
        return ['added' => $added, 'skipped' => $skipped, 'errors' => $errors];
    }
}
