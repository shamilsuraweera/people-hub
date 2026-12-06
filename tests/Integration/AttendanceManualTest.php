<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\{AttendanceService, PayrollService};
use Tests\DbTestCase;

final class AttendanceManualTest extends DbTestCase
{
    private int $emp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emp = $this->employee('2020-01-01');
    }

    private function employee(string $hire, ?string $exit = null): int
    {
        return DB::insert('employees', ['emp_no' => 'AM' . uniqid(), 'first_name' => 'A', 'last_name' => 'B', 'email' => uniqid() . '@t.com', 'hire_date' => $hire, 'exit_date' => $exit, 'basic_salary' => 1]);
    }

    public function testCreateThenCorrectKeepsOneRowAndAuditsBeforeAfterAndReason(): void
    {
        $r = AttendanceService::saveManual($this->emp, '2026-10-05', '09:40', null, false, 'Forgot to clock', 1);
        $this->assertArrayHasKey('id', $r);
        $this->assertSame('late', DB::value('SELECT status FROM attendance WHERE id=?', [$r['id']]));
        $r2 = AttendanceService::saveManual($this->emp, '2026-10-05', '08:55', '17:30', false, 'Confirmed by manager', 1);
        $this->assertSame($r['id'], $r2['id']);
        $row = DB::one('SELECT * FROM attendance WHERE id=?', [$r['id']]);
        $this->assertSame('present', $row['status']);
        $this->assertSame('8.58', $row['hours']);
        $this->assertSame('manual', $row['source']);
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM attendance WHERE employee_id=?', [$this->emp]));
        $d = json_decode((string) DB::value("SELECT details FROM audit_log WHERE entity='attendance' AND action='update' ORDER BY id DESC LIMIT 1"), true);
        $this->assertSame('Confirmed by manager', $d['reason']);
        $this->assertSame('late', $d['before']['status']);
        $this->assertSame('present', $d['after']['status']);
    }

    public function testMarkAbsentClearsTimes(): void
    {
        $r = AttendanceService::saveManual($this->emp, '2026-10-06', '09:00', '17:00', true, 'No show', 1);
        $row = DB::one('SELECT * FROM attendance WHERE id=?', [$r['id']]);
        $this->assertSame('absent', $row['status']);
        $this->assertNull($row['clock_in']);
        $this->assertSame('0.00', $row['hours']);
    }

    public function testValidationRules(): void
    {
        $bad = fn(array $a) => $this->assertArrayHasKey('error', AttendanceService::saveManual(...$a));
        $bad([$this->emp, '2026-10-05', '09:00', '17:00', false, '   ', 1]);              // reason required
        $bad([$this->emp, '2099-01-01', '09:00', '17:00', false, 'x', 1]);                // future
        $bad([$this->emp, '2019-12-31', '09:00', '17:00', false, 'x', 1]);                // before hire
        $bad([$this->emp, '2026-10-05', '17:00', '09:00', false, 'x', 1]);                // out before in
        $bad([$this->emp, '2026-10-05', '25:00', null, false, 'x', 1]);                   // bad time
        $bad([$this->emp, '2026-10-05', null, null, false, 'x', 1]);                      // no in and not absent
        $bad([$this->emp, 'nope', '09:00', null, false, 'x', 1]);
        $bad([999999, '2026-10-05', '09:00', null, false, 'x', 1]);
        $left = $this->employee('2020-01-01', '2026-06-30');
        $bad([$left, '2026-10-05', '09:00', '17:00', false, 'after exit', 1]);
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM attendance'));
    }

    public function testApprovedPayrollLocksEditsDeletesAndImports(): void
    {
        $id = AttendanceService::saveManual($this->emp, '2026-10-05', '09:00', '17:00', false, 'ok', 1)['id'];
        DB::insert('payroll_runs', ['period' => '2026-10', 'status' => 'approved']);
        $this->assertStringContainsString('locked', AttendanceService::saveManual($this->emp, '2026-10-06', '09:00', null, false, 'x', 1)['error']);
        $this->assertStringContainsString('locked', (string) AttendanceService::deleteRecord($id, 'x'));
        $no = DB::value('SELECT emp_no FROM employees WHERE id=?', [$this->emp]);
        $f = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($f, "emp_no,date,clock_in,clock_out\n$no,2026-10-07,09:00,17:00\n$no,2026-09-07,09:00,17:00\n");
        $res = AttendanceService::importCsv($f);
        unlink($f);
        $this->assertSame(1, $res['imported']);
        $this->assertCount(1, $res['errors']);
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM attendance WHERE work_date="2026-10-07"'), 'row in the locked month is refused');
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM attendance WHERE work_date="2026-09-07" AND employee_id=?', [$this->emp]), 'row in an open month is imported');
    }

    public function testDeleteNeedsReasonAndAuditsIt(): void
    {
        $id = AttendanceService::saveManual($this->emp, '2026-10-05', '09:00', '17:00', false, 'ok', 1)['id'];
        $this->assertNotNull(AttendanceService::deleteRecord($id, ' '));
        $this->assertNull(AttendanceService::deleteRecord($id, 'Duplicate entry'));
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM attendance WHERE id=?', [$id]));
        $this->assertStringContainsString('Duplicate entry', (string) DB::value("SELECT details FROM audit_log WHERE action='delete' AND entity='attendance'"));
        $this->assertNotNull(AttendanceService::deleteRecord($id, 'again'));
    }

    /** October 2026: 22 working days (Thu 1 .. Sat 31). With "yesterday" far in the future of the month all days count. */
    public function testAbsentDaysCountsOnlyUnexplainedWorkingDays(): void
    {
        DB::insert('holidays', ['holiday_date' => '2026-10-02', 'name' => 'H']);                    // Fri: not a working day
        foreach (['2026-10-01', '2026-10-05', '2026-10-06'] as $d) {                                  // present three days
            DB::insert('attendance', ['employee_id' => $this->emp, 'work_date' => $d, 'clock_in' => '09:00:00', 'status' => 'present']);
        }
        DB::insert('attendance', ['employee_id' => $this->emp, 'work_date' => '2026-10-07', 'status' => 'absent']); // explicit absent: still absent
        $t = DB::insert('leave_types', ['code' => 'L' . random_int(10, 99), 'name' => 'L', 'annual_days' => 1]);
        DB::insert('leave_requests', ['employee_id' => $this->emp, 'leave_type_id' => $t, 'start_date' => '2026-10-08', 'end_date' => '2026-10-09', 'days' => 2, 'status' => 'approved']);
        DB::insert('leave_requests', ['employee_id' => $this->emp, 'leave_type_id' => $t, 'start_date' => '2026-10-12', 'end_date' => '2026-10-12', 'days' => 1, 'status' => 'pending_hr']); // pending does not excuse
        // 22 weekdays in Oct 2026 minus 1 holiday = 21; minus 3 present, 2 on approved leave => 16
        $this->assertSame(16, AttendanceService::absentDays('2026-10')[$this->emp]);
    }

    public function testAbsentDaysRespectsHireAndExitDates(): void
    {
        $joiner = $this->employee('2026-10-26');           // Mon 26 .. Fri 30 = 5 working days
        $leaver = $this->employee('2020-01-01', '2026-10-02'); // Thu 1, Fri 2 = 2 working days
        $r = AttendanceService::absentDays('2026-10');
        $this->assertSame(5, $r[$joiner]);
        DB::update('employees', ['status' => 'resigned'], 'id=?', [$leaver]);
        $this->assertArrayNotHasKey($leaver, AttendanceService::absentDays('2026-10'));
        $this->assertSame([], AttendanceService::absentDays(date('Y-m', strtotime('+2 months'))));
    }

    public function testPeriodLockedHelper(): void
    {
        $this->assertFalse(PayrollService::periodLocked('2026-09'));
        DB::insert('payroll_runs', ['period' => '2026-09', 'status' => 'draft']);
        $this->assertFalse(PayrollService::periodLocked('2026-09'));
        DB::update('payroll_runs', ['status' => 'locked'], 'period=?', ['2026-09']);
        $this->assertTrue(PayrollService::periodLocked('2026-09'));
    }
}
