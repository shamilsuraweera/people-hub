<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\{AttendanceService, PayrollService};
use Tests\DbTestCase;

final class PayrollRunTest extends DbTestCase
{
    private int $a;
    private int $b;
    private int $hr1;
    private int $hr2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hr1 = $this->makeUser('p1' . uniqid() . '@t.com', 'x', 'hr');
        $this->hr2 = $this->makeUser('p2' . uniqid() . '@t.com', 'x', 'hr');
        $this->a = $this->emp('PA', 100000, '2020-01-01');
        $this->b = $this->emp('PB', 60000, '2026-11-16'); // joins mid-month
    }

    private function emp(string $no, float $basic, string $hire): int
    {
        return DB::insert('employees', ['emp_no' => $no . uniqid(), 'first_name' => $no, 'last_name' => 'T', 'email' => uniqid() . '@t.com',
            'hire_date' => $hire, 'basic_salary' => $basic]);
    }

    public function testGenerateBuildsPayslipsForEligibleEmployees(): void
    {
        DB::insert('salary_components', ['employee_id' => $this->a, 'type' => 'allowance', 'name' => 'Transport', 'amount' => 10000]);
        DB::insert('salary_components', ['employee_id' => $this->a, 'type' => 'deduction', 'name' => 'Loan', 'amount' => 2000]);
        $res = PayrollService::generate('2026-11', $this->hr1);
        $slipA = DB::one('SELECT * FROM payslips WHERE run_id=? AND employee_id=?', [$res['id'], $this->a]);
        $this->assertSame(110000.0, (float) $slipA['gross']);
        $this->assertSame(8000.0, (float) $slipA['epf_employee']);
        $this->assertSame(100000.0 - 8000 + 10000 - 2000, (float) $slipA['net']);

        $slipB = DB::one('SELECT * FROM payslips WHERE run_id=? AND employee_id=?', [$res['id'], $this->b]);
        $this->assertSame(15.0, (float) $slipB['no_pay_days']);
        $this->assertSame(30000.0, (float) $slipB['gross']);
    }

    public function testNotYetHiredEmployeesAreExcluded(): void
    {
        $res = PayrollService::generate('2026-10', $this->hr1);
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM payslips WHERE run_id=? AND employee_id=?', [$res['id'], $this->b]));
    }

    public function testApprovedNoPayLeaveReducesPay(): void
    {
        $t = DB::insert('leave_types', ['code' => 'NOPAY', 'name' => 'No-pay', 'annual_days' => 0, 'is_paid' => 0]);
        // Mon 2026-11-09 to Wed 2026-11-11 = 3 working days
        DB::insert('leave_requests', ['employee_id' => $this->a, 'leave_type_id' => $t, 'start_date' => '2026-11-09', 'end_date' => '2026-11-11', 'days' => 3, 'status' => 'approved']);
        // pending request must NOT count
        DB::insert('leave_requests', ['employee_id' => $this->a, 'leave_type_id' => $t, 'start_date' => '2026-11-16', 'end_date' => '2026-11-17', 'days' => 2, 'status' => 'pending_hr']);
        $res = PayrollService::generate('2026-11', $this->hr1);
        $this->assertSame(3.0, (float) DB::value('SELECT no_pay_days FROM payslips WHERE run_id=? AND employee_id=?', [$res['id'], $this->a]));
    }

    public function testFourEyesApprovalAndLifecycle(): void
    {
        $id = PayrollService::generate('2026-11', $this->hr1)['id'];
        $this->assertNotNull(PayrollService::approve($id, $this->hr1), 'creator must not approve own run');
        $this->assertNotNull(PayrollService::lock($id), 'cannot lock a draft');
        $this->assertNull(PayrollService::approve($id, $this->hr2));
        $this->assertNotNull(PayrollService::approve($id, $this->hr2), 'cannot approve twice');
        $this->assertNull(PayrollService::lock($id));
        $this->assertArrayHasKey('error', PayrollService::generate('2026-11', $this->hr1), 'locked run is immutable');
    }

    public function testRegeneratingDraftReplacesRatherThanDuplicates(): void
    {
        $id = PayrollService::generate('2026-11', $this->hr1)['id'];
        $before = (int) DB::value('SELECT COUNT(*) FROM payslips WHERE run_id=?', [$id]);
        $this->assertSame($id, PayrollService::generate('2026-11', $this->hr1)['id']);
        $this->assertSame($before, (int) DB::value('SELECT COUNT(*) FROM payslips WHERE run_id=?', [$id]));
    }

    public function testInvalidPeriodRejected(): void
    {
        $this->assertArrayHasKey('error', PayrollService::generate('2026-13', $this->hr1));
        $this->assertArrayHasKey('error', PayrollService::generate("2026-11'; DROP", $this->hr1));
    }

    public function testAttendanceCsvImportValidatesAndUpserts(): void
    {
        $no = DB::value('SELECT emp_no FROM employees WHERE id=?', [$this->a]);
        $f = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($f, "emp_no,date,clock_in,clock_out\n$no,2026-11-02,08:58,17:30\n$no,2026-11-03,09:40,18:00\nNOPE,2026-11-02,09:00,17:00\n$no,2026-13-01,09:00,17:00\n$no,2026-11-04,17:00,09:00\n$no,2026-11-02,09:00,15:00\n");
        $r = AttendanceService::importCsv($f);
        unlink($f);
        $this->assertSame(3, $r['imported']); // lines 2, 3 and the final overwrite of 2 Nov
        $this->assertCount(3, $r['errors']);
        $row = DB::one('SELECT status, hours FROM attendance WHERE employee_id=? AND work_date="2026-11-02"', [$this->a]);
        $this->assertSame('short', $row['status']); // overwritten by the last line
        $this->assertSame('late', DB::value('SELECT status FROM attendance WHERE employee_id=? AND work_date="2026-11-03"', [$this->a]));
        $this->assertSame(2, (int) DB::value('SELECT COUNT(*) FROM attendance WHERE employee_id=?', [$this->a]));
    }
}
