<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\{AttendanceService, PayrollService};
use Tests\DbTestCase;

/** October 2026 has 22 working days (Thu 1 Oct .. Sat 31 Oct, weekdays only). Daily rate = 90,000 / 30 = 3,000. */
final class PayrollAbsenceTest extends DbTestCase
{
    private const P = '2026-10';
    private int $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hr = $this->makeUser('abs' . uniqid() . '@t.com', 'x', 'hr');
    }

    private function emp(string $hire = '2020-01-01', float $basic = 90000): int
    {
        return DB::insert('employees', ['emp_no' => 'PA' . uniqid(), 'first_name' => 'A', 'last_name' => 'B', 'email' => uniqid() . '@t.com', 'hire_date' => $hire, 'basic_salary' => $basic]);
    }

    private function present(int $emp, string ...$dates): void
    {
        foreach ($dates as $d) {
            DB::insert('attendance', ['employee_id' => $emp, 'work_date' => $d, 'clock_in' => '09:00:00', 'clock_out' => '17:00:00', 'hours' => 8, 'status' => 'present']);
        }
    }

    private function slip(int $runId, int $emp): array
    {
        return DB::one('SELECT * FROM payslips WHERE run_id=? AND employee_id=?', [$runId, $emp]);
    }

    public function testOptInDeductsUnexplainedAbsencesAtDailyRate(): void
    {
        $a = $this->emp();
        $this->present($a, '2026-10-01', '2026-10-05', '2026-10-06'); // 3 of 22 days
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        $s = $this->slip($run, $a);
        $this->assertSame(19.0, (float) $s['absent_days']);
        $this->assertSame(19.0, (float) $s['no_pay_days']);
        $this->assertSame(57000.0, (float) $s['no_pay_amount']);   // 19 x 3,000
        $this->assertSame(33000.0, (float) $s['gross']);
        $this->assertSame(2640.0, (float) $s['epf_employee']);     // 8% of 33,000
        $this->assertSame(1, (int) DB::value('SELECT include_absences FROM payroll_runs WHERE id=?', [$run]));
    }

    public function testDefaultIsOffSoNothingIsDeducted(): void
    {
        $a = $this->emp();
        $this->present($a, '2026-10-01');
        $s = $this->slip(PayrollService::generate(self::P, $this->hr)['id'], $a);
        $this->assertNull($s['absent_days']);
        $this->assertSame(0.0, (float) $s['no_pay_days']);
        $this->assertSame(90000.0, (float) $s['gross']);
    }

    public function testEmployeeWithNoAttendanceDataIsSkippedNotDocked(): void
    {
        $tracked = $this->emp();
        $untracked = $this->emp();
        $this->present($tracked, '2026-10-01');
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        $this->assertSame(21.0, (float) $this->slip($run, $tracked)['absent_days']);
        $u = $this->slip($run, $untracked);
        $this->assertNull($u['absent_days'], 'flagged as not evaluated');
        $this->assertSame(90000.0, (float) $u['gross'], 'full pay: no data is not evidence of absence');
    }

    public function testOnlyCompletedMonthsAreAllowed(): void
    {
        $this->emp();
        foreach ([date('Y-m'), date('Y-m', strtotime('+1 month'))] as $p) {
            $r = PayrollService::generate($p, $this->hr, true);
            $this->assertStringContainsString('month has ended', $r['error']);
            $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM payroll_runs WHERE period=?', [$p]), 'no run is created');
        }
        $this->assertArrayHasKey('id', PayrollService::generate(date('Y-m'), $this->hr, false), 'without absences the current month is still fine');
    }

    public function testApprovedLeaveOfAnyKindExcusesTheDayAndNoPayLeaveIsNotCountedTwice(): void
    {
        $a = $this->emp();
        $paid = DB::insert('leave_types', ['code' => 'PD' . random_int(10, 99), 'name' => 'Annual', 'annual_days' => 14]);
        $nopay = DB::insert('leave_types', ['code' => 'NOPAY', 'name' => 'No-pay', 'annual_days' => 0, 'is_paid' => 0]);
        $this->present($a, '2026-10-01', '2026-10-05', '2026-10-06');                                   // 3 present
        DB::insert('leave_requests', ['employee_id' => $a, 'leave_type_id' => $paid, 'start_date' => '2026-10-07', 'end_date' => '2026-10-08', 'days' => 2, 'status' => 'approved']);   // 2 paid leave
        DB::insert('leave_requests', ['employee_id' => $a, 'leave_type_id' => $nopay, 'start_date' => '2026-10-12', 'end_date' => '2026-10-14', 'days' => 3, 'status' => 'approved']); // 3 no-pay leave
        DB::insert('leave_requests', ['employee_id' => $a, 'leave_type_id' => $paid, 'start_date' => '2026-10-15', 'end_date' => '2026-10-15', 'days' => 1, 'status' => 'pending_hr']);  // pending: not excused
        // 22 - 3 present - 2 paid leave - 3 no-pay leave = 14 unexplained
        $s = $this->slip(PayrollService::generate(self::P, $this->hr, true)['id'], $a);
        $this->assertSame(14.0, (float) $s['absent_days']);
        $this->assertSame(17.0, (float) $s['no_pay_days'], '14 absence + 3 no-pay leave, each day once');
        $this->assertSame(51000.0, (float) $s['no_pay_amount']);
    }

    public function testNewJoinerIsNotChargedTwiceForDaysBeforeJoining(): void
    {
        $j = $this->emp('2026-10-26');                  // joins Mon 26 Oct: 5 working days (26..30)
        $this->present($j, '2026-10-26');
        $this->assertSame(['2026-10-27', '2026-10-28', '2026-10-29', '2026-10-30'], AttendanceService::absentDates(self::P)[$j]);
        $s = $this->slip(PayrollService::generate(self::P, $this->hr, true)['id'], $j);
        $this->assertSame(4.0, (float) $s['absent_days']);
        $this->assertSame(29.0, (float) $s['no_pay_days'], '25 days before joining + 4 absent');
    }

    public function testFixingAttendanceThenRecalculatingChangesTheDraft(): void
    {
        $a = $this->emp();
        $this->present($a, '2026-10-01');
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        $this->assertSame(21.0, (float) $this->slip($run, $a)['absent_days']);
        AttendanceService::saveManual($a, '2026-10-05', '09:00', '17:00', false, 'Device was offline', $this->hr);
        AttendanceService::saveManual($a, '2026-10-06', '09:00', '17:00', false, 'Device was offline', $this->hr);
        $this->assertSame($run, PayrollService::generate(self::P, $this->hr, true)['id']);
        $this->assertSame(19.0, (float) $this->slip($run, $a)['absent_days']);
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM payslips WHERE run_id=? AND employee_id=?', [$run, $a]));
    }

    public function testRecalculatingWithoutAbsencesRemovesTheDeduction(): void
    {
        $a = $this->emp();
        $this->present($a, '2026-10-01');
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        PayrollService::generate(self::P, $this->hr, false);
        $s = $this->slip($run, $a);
        $this->assertNull($s['absent_days']);
        $this->assertSame(90000.0, (float) $s['gross']);
        $this->assertSame(0, (int) DB::value('SELECT include_absences FROM payroll_runs WHERE id=?', [$run]));
    }

    public function testApprovalFreezesTheAttendanceThatDroveTheDeduction(): void
    {
        $a = $this->emp();
        $this->present($a, '2026-10-01');
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        $approver = $this->makeUser('ap' . uniqid() . '@t.com', 'x', 'admin');
        $this->assertNull(PayrollService::approve($run, $approver));
        $this->assertStringContainsString('locked', AttendanceService::saveManual($a, '2026-10-05', '09:00', '17:00', false, 'late fix', $this->hr)['error']);
        $this->assertArrayHasKey('error', PayrollService::generate(self::P, $this->hr, false), 'an approved run cannot be recalculated');
    }

    public function testHolidaysAreNotAbsences(): void
    {
        $a = $this->emp();
        DB::insert('holidays', ['holiday_date' => '2026-10-02', 'name' => 'H']);
        $this->present($a, '2026-10-01');
        $this->assertSame(20.0, (float) $this->slip(PayrollService::generate(self::P, $this->hr, true)['id'], $a)['absent_days']); // 22 - 1 holiday - 1 present
    }
}
