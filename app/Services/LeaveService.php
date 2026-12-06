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
}
