<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, DB};

/**
 * Sri Lankan payroll rules (verify rates against the current statutes before real use):
 *  - EPF: employee 8% / employer 12% of basic (after no-pay deduction)
 *  - ETF: employer 3% of the same base
 *  - APIT: progressive monthly slabs held in apit_slabs (first slab is the tax-free band)
 *  - Daily rate for no-pay = basic / 30
 */
final class PayrollService
{
    public const EPF_EMPLOYEE = 0.08;
    public const EPF_EMPLOYER = 0.12;
    public const ETF_EMPLOYER = 0.03;
    public const DAY_BASIS = 30;

    /**
     * Pure calculation: no database access.
     * @param array<int,array{lower:float|string,upper:float|string|null,rate:float|string}> $slabs
     */
    public static function calculate(float $basic, float $allowances, float $otherDeductions, float $noPayDays, array $slabs): array
    {
        $noPayAmount = min($basic, round($basic / self::DAY_BASIS * $noPayDays, 2));
        $epfBase = $basic - $noPayAmount;
        $gross = round($epfBase + $allowances, 2);
        $epfEmp = round($epfBase * self::EPF_EMPLOYEE, 2);
        $epfEr = round($epfBase * self::EPF_EMPLOYER, 2);
        $etf = round($epfBase * self::ETF_EMPLOYER, 2);
        $apit = self::apit($gross, $slabs);
        $net = round($gross - $epfEmp - $apit - $otherDeductions, 2);
        return [
            'basic' => $basic, 'allowances' => $allowances, 'no_pay_days' => $noPayDays, 'no_pay_amount' => $noPayAmount,
            'gross' => $gross, 'epf_employee' => $epfEmp, 'epf_employer' => $epfEr, 'etf_employer' => $etf,
            'apit' => $apit, 'other_deductions' => $otherDeductions, 'net' => $net,
        ];
    }

    public static function apit(float $taxable, array $slabs): float
    {
        $tax = 0.0;
        foreach ($slabs as $s) {
            $lower = (float) $s['lower'];
            $upper = $s['upper'] === null ? PHP_FLOAT_MAX : (float) $s['upper'];
            if ($taxable > $lower) {
                $tax += (min($taxable, $upper) - $lower) * ((float) $s['rate'] / 100);
            }
        }
        return round($tax, 2);
    }

    /** Days of the month before the hire date count as no-pay (30-day basis). */
    public static function joinerNoPayDays(string $hireDate, string $period): float
    {
        if (substr($hireDate, 0, 7) !== $period) {
            return 0.0;
        }
        return (float) min(self::DAY_BASIS, (int) substr($hireDate, 8, 2) - 1);
    }

    /** Approved no-pay leave working days that fall inside the month. */
    public static function noPayLeaveDays(int $employeeId, string $period): float
    {
        $first = $period . '-01';
        $last = date('Y-m-t', strtotime($first));
        $total = 0.0;
        foreach (DB::all(
            "SELECT r.start_date, r.end_date, r.half_day FROM leave_requests r JOIN leave_types t ON t.id=r.leave_type_id
             WHERE r.employee_id=? AND r.status='approved' AND t.code='NOPAY' AND r.start_date<=? AND r.end_date>=?",
            [$employeeId, $last, $first]
        ) as $r) {
            $s = max($r['start_date'], $first);
            $e = min($r['end_date'], $last);
            $total += LeaveService::workingDays($s, $e, LeaveService::holidaysBetween($s, $e), (bool) $r['half_day']);
        }
        return $total;
    }

    /**
     * Calculate (or recalculate a draft) payroll for a month.
     * $includeAbsences deducts unexplained absences as no-pay days; allowed only for completed months, and only for
     * employees who have attendance data that month (otherwise they are skipped and flagged, not docked).
     * @return array{id?:int,error?:string}
     */
    public static function generate(string $period, int $userId, bool $includeAbsences = false): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            return ['error' => 'Period must look like 2026-11.'];
        }
        if ($includeAbsences && $period >= date('Y-m')) {
            return ['error' => 'Absences can only be deducted once the month has ended. Calculate without them, or wait until ' . date('Y-m-01', strtotime('first day of next month')) . '.'];
        }
        return DB::transaction(function () use ($period, $userId, $includeAbsences) {
            $run = DB::one('SELECT * FROM payroll_runs WHERE period=? FOR UPDATE', [$period]);
            if ($run && $run['status'] !== 'draft') {
                return ['error' => "Payroll for $period is {$run['status']} and can no longer be regenerated."];
            }
            if ($run) {
                DB::run('DELETE FROM payslips WHERE run_id=?', [$run['id']]);
                DB::update('payroll_runs', ['include_absences' => $includeAbsences ? 1 : 0], 'id=?', [$run['id']]);
                $runId = (int) $run['id'];
            } else {
                $runId = DB::insert('payroll_runs', ['period' => $period, 'created_by' => $userId, 'include_absences' => $includeAbsences ? 1 : 0]);
            }
            $absent = $includeAbsences ? AttendanceService::absentDays($period) : [];
            $tracked = $includeAbsences ? AttendanceService::trackedEmployees($period) : [];
            $slabs = DB::all('SELECT lower, upper, rate FROM apit_slabs ORDER BY lower');
            $first = $period . '-01';
            $last = date('Y-m-t', strtotime($first));
            $emps = DB::all(
                "SELECT * FROM employees WHERE status IN ('active','probation') AND hire_date<=?
                 AND (exit_date IS NULL OR exit_date>=?) ORDER BY emp_no",
                [$last, $first]
            );
            foreach ($emps as $e) {
                $allow = (float) DB::value("SELECT COALESCE(SUM(amount),0) FROM salary_components WHERE employee_id=? AND type='allowance'", [$e['id']]);
                $ded = (float) DB::value("SELECT COALESCE(SUM(amount),0) FROM salary_components WHERE employee_id=? AND type='deduction'", [$e['id']]);
                $abs = ($includeAbsences && isset($tracked[(int) $e['id']])) ? (float) ($absent[(int) $e['id']] ?? 0) : null;
                $noPay = min(self::DAY_BASIS, self::noPayLeaveDays((int) $e['id'], $period) + self::joinerNoPayDays($e['hire_date'], $period) + ($abs ?? 0));
                DB::insert('payslips', ['run_id' => $runId, 'employee_id' => $e['id'], 'absent_days' => $abs]
                    + self::calculate((float) $e['basic_salary'], $allow, $ded, $noPay, $slabs));
            }
            Audit::log('generate', 'payroll_run', $runId, ['period' => $period, 'employees' => count($emps), 'include_absences' => $includeAbsences]);
            return ['id' => $runId];
        });
    }

    /** True when payroll for 'YYYY-MM' has been approved or locked: inputs for that month must no longer change. */
    public static function periodLocked(string $period): bool
    {
        return (bool) DB::value("SELECT 1 FROM payroll_runs WHERE period=? AND status IN ('approved','locked')", [$period]);
    }

    /** Segregation of duties: whoever generated the run cannot approve it. */
    public static function approve(int $runId, int $userId): ?string
    {
        $run = DB::one('SELECT * FROM payroll_runs WHERE id=?', [$runId]);
        if (!$run || $run['status'] !== 'draft') {
            return 'Only a draft payroll run can be approved.';
        }
        if ((int) $run['created_by'] === $userId) {
            return 'A different user must approve this run (four-eyes control).';
        }
        if ($run['include_absences'] && ($open = AbsenceService::openCount($run['period'])) > 0) {
            return "$open absence quer" . ($open === 1 ? 'y is' : 'ies are') . ' still open for ' . $run['period'] . '. Resolve them under Attendance, then recalculate the draft and approve.';
        }
        DB::update('payroll_runs', ['status' => 'approved', 'approved_by' => $userId], 'id=?', [$runId]);
        Audit::log('approve', 'payroll_run', $runId);
        foreach (DB::all('SELECT e.user_id FROM payslips p JOIN employees e ON e.id=p.employee_id WHERE p.run_id=? AND e.user_id IS NOT NULL', [$runId]) as $r) {
            Notifier::user((int) $r['user_id'], 'Your payslip for ' . $run['period'] . ' is now available.', '/payslips');
        }
        return null;
    }

    public static function lock(int $runId): ?string
    {
        $n = DB::update('payroll_runs', ['status' => 'locked'], "id=? AND status='approved'", [$runId]);
        if ($n === 0) {
            return 'Only an approved run can be locked.';
        }
        Audit::log('lock', 'payroll_run', $runId);
        return null;
    }
}
