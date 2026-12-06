<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Models\Employee;
use App\Services\LeaveService;
use Tests\DbTestCase;

final class EmployeeSearchTest extends DbTestCase
{
    private function emp(string $no, string $first, string $status = 'active', string $hire = '2024-01-01'): int
    {
        return DB::insert('employees', [
            'emp_no' => $no, 'first_name' => $first, 'last_name' => 'Doe', 'email' => "$no@t.com",
            'hire_date' => $hire, 'status' => $status, 'basic_salary' => 1000,
        ]);
    }

    public function testSearchFiltersByTextAndStatus(): void
    {
        $this->emp('T1', 'Alice');
        $this->emp('T2', 'Bob', 'resigned');
        $this->assertSame(1, Employee::search('alice', 0, '', 'emp_no', 'asc', 1)['total']);
        $this->assertSame(1, Employee::search('', 0, 'resigned', 'emp_no', 'asc', 1)['total']);
    }

    public function testSqlInjectionInSearchAndSortIsHarmless(): void
    {
        $this->emp('T1', 'Alice');
        $r = Employee::search("' OR 1=1 --", 0, '', 'emp_no; DROP TABLE employees', 'asc; DROP', 1);
        $this->assertSame(0, $r['total']);
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM employees'));
    }

    public function testNextEmpNo(): void
    {
        $this->emp('E041', 'A');
        $this->assertSame('E042', Employee::nextEmpNo());
    }

    public function testBalancesProratedInHireYear(): void
    {
        DB::insert('leave_types', ['code' => 'AL', 'name' => 'Annual', 'annual_days' => 14]);
        $id = $this->emp('T9', 'Zed', 'active', '2026-07-01');
        LeaveService::initBalances($id, '2026-07-01', 2026);
        $this->assertSame(7.0, (float) DB::value('SELECT entitled FROM leave_balances WHERE employee_id=?', [$id])); // Jul-Dec = 6/12*14 = 7
    }
}
