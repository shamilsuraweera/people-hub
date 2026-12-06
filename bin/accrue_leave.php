<?php
declare(strict_types=1);

/**
 * Yearly leave accrual. Schedule for 1 January 00:05:  5 0 1 1 * php bin/accrue_leave.php
 * Idempotent: existing balances are never touched, so it is safe to re-run or run mid-year for new hires.
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Core\DB;
use App\Services\LeaveService;

$year = (int) ($argv[1] ?? date('Y'));
$n = 0;
foreach (DB::all("SELECT id, hire_date FROM employees WHERE status IN ('active','probation')") as $e) {
    $before = (int) DB::value('SELECT COUNT(*) FROM leave_balances WHERE employee_id=? AND year=?', [$e['id'], $year]);
    LeaveService::initBalances((int) $e['id'], $e['hire_date'], $year);
    $n += (int) DB::value('SELECT COUNT(*) FROM leave_balances WHERE employee_id=? AND year=?', [$e['id'], $year]) - $before;
}
echo "Leave accrual $year: $n balance rows created.\n";
