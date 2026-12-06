<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

final class ReportService
{
    /** Average basic salary is only included when $withPay is true (payroll managers). */
    public static function headcount(bool $withPay = false): array
    {
        return DB::all(
            "SELECT COALESCE(d.name,'Unassigned') AS department, COUNT(*) AS headcount" . ($withPay ? ",
                    ROUND(AVG(e.basic_salary),2) AS avg_basic" : '') . "

             FROM employees e LEFT JOIN departments d ON d.id=e.department_id
             WHERE e.status IN ('active','probation') GROUP BY d.id ORDER BY headcount DESC, department"
        );
    }

    /** Hires and exits for each of the last 12 months (zero-filled). */
    public static function movements(): array
    {
        $out = [];
        for ($i = 11; $i >= 0; $i--) {
            $out[date('Y-m', strtotime("first day of -$i month"))] = ['period' => date('Y-m', strtotime("first day of -$i month")), 'hires' => 0, 'exits' => 0];
        }
        foreach (DB::all("SELECT DATE_FORMAT(hire_date,'%Y-%m') p, COUNT(*) n FROM employees GROUP BY p") as $r) {
            if (isset($out[$r['p']])) { $out[$r['p']]['hires'] = (int) $r['n']; }
        }
        foreach (DB::all("SELECT DATE_FORMAT(exit_date,'%Y-%m') p, COUNT(*) n FROM employees WHERE exit_date IS NOT NULL GROUP BY p") as $r) {
            if (isset($out[$r['p']])) { $out[$r['p']]['exits'] = (int) $r['n']; }
        }
        return array_values($out);
    }

    /** Annual attrition = exits in last 12 months / current headcount, percent. */
    public static function attritionPercent(): float
    {
        $exits = (int) DB::value("SELECT COUNT(*) FROM employees WHERE exit_date >= (CURDATE() - INTERVAL 12 MONTH)");
        $head = (int) DB::value("SELECT COUNT(*) FROM employees WHERE status IN ('active','probation')");
        return $head > 0 ? round($exits / ($head + $exits) * 100, 1) : 0.0;
    }

    public static function leaveUtilisation(int $year): array
    {
        return DB::all(
            "SELECT t.name AS leave_type, COALESCE(SUM(b.entitled),0) AS entitled, COALESCE(SUM(b.used),0) AS used,
                    IF(SUM(b.entitled)>0, ROUND(SUM(b.used)/SUM(b.entitled)*100,1), NULL) AS utilisation_pct
             FROM leave_types t LEFT JOIN leave_balances b ON b.leave_type_id=t.id AND b.year=? GROUP BY t.id ORDER BY t.id",
            [$year]
        );
    }

    public static function payrollCost(): array
    {
        return DB::all(
            "SELECT r.period, r.status, COUNT(p.id) AS employees, SUM(p.gross) AS gross, SUM(p.epf_employer) AS epf_employer,
                    SUM(p.etf_employer) AS etf_employer, SUM(p.apit) AS apit, SUM(p.net) AS net,
                    SUM(p.gross+p.epf_employer+p.etf_employer) AS total_cost
             FROM payroll_runs r JOIN payslips p ON p.run_id=r.id WHERE r.status IN ('approved','locked')
             GROUP BY r.id ORDER BY r.period"
        );
    }

    public static function attendanceSummary(string $period): array
    {
        return AttendanceService::monthSummary($period);
    }
}
