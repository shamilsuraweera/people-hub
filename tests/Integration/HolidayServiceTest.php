<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\{HolidayService, LeaveService};
use Tests\DbTestCase;

final class HolidayServiceTest extends DbTestCase
{
    public function testAddValidatesAndRejectsDuplicates(): void
    {
        $this->assertArrayHasKey('id', HolidayService::add('2031-05-01', ' May Day '));
        $this->assertSame('May Day', DB::value('SELECT name FROM holidays WHERE holiday_date="2031-05-01"'));
        $this->assertStringContainsString('already exists', HolidayService::add('2031-05-01', 'Again')['error']);
        $this->assertArrayHasKey('error', HolidayService::add('2031-02-30', 'Bad'));
        $this->assertArrayHasKey('error', HolidayService::add('2031-05-02', '  '));
        $this->assertArrayHasKey('error', HolidayService::add('2031-05-03', str_repeat('x', 101)));
    }

    public function testPendingLeaveIsRecalculatedButApprovedIsNot(): void
    {
        $t = DB::insert('leave_types', ['code' => 'H' . random_int(10, 99), 'name' => 'A', 'annual_days' => 14]);
        $e = DB::insert('employees', ['emp_no' => 'H' . uniqid(), 'first_name' => 'A', 'last_name' => 'B', 'email' => uniqid() . '@t.com', 'hire_date' => '2020-01-01', 'basic_salary' => 1]);
        // Mon 2031-06-02 .. Fri 2031-06-06 = 5 days
        $pending = DB::insert('leave_requests', ['employee_id' => $e, 'leave_type_id' => $t, 'start_date' => '2031-06-02', 'end_date' => '2031-06-06', 'days' => 5, 'status' => 'pending_manager']);
        $approved = DB::insert('leave_requests', ['employee_id' => $e, 'leave_type_id' => $t, 'start_date' => '2031-06-02', 'end_date' => '2031-06-06', 'days' => 5, 'status' => 'approved']);
        $r = HolidayService::add('2031-06-04', 'Poya');
        $this->assertSame(1, $r['recalculated']);
        $this->assertSame(4.0, (float) DB::value('SELECT days FROM leave_requests WHERE id=?', [$pending]));
        $this->assertSame(5.0, (float) DB::value('SELECT days FROM leave_requests WHERE id=?', [$approved]));
        $id = (int) DB::value('SELECT id FROM holidays WHERE holiday_date="2031-06-04"');
        $this->assertSame(1, HolidayService::delete($id)['recalculated']);
        $this->assertSame(5.0, (float) DB::value('SELECT days FROM leave_requests WHERE id=?', [$pending]));
    }

    public function testRequestThatWouldDropToZeroDaysIsLeftForTheApprover(): void
    {
        $t = DB::insert('leave_types', ['code' => 'Z' . random_int(10, 99), 'name' => 'A', 'annual_days' => 14]);
        $e = DB::insert('employees', ['emp_no' => 'Z' . uniqid(), 'first_name' => 'A', 'last_name' => 'B', 'email' => uniqid() . '@t.com', 'hire_date' => '2020-01-01', 'basic_salary' => 1]);
        $r = DB::insert('leave_requests', ['employee_id' => $e, 'leave_type_id' => $t, 'start_date' => '2031-07-07', 'end_date' => '2031-07-07', 'days' => 1, 'status' => 'pending_hr']);
        $this->assertSame(0, HolidayService::add('2031-07-07', 'Holiday')['recalculated']);
        $this->assertSame(1.0, (float) DB::value('SELECT days FROM leave_requests WHERE id=?', [$r]));
    }

    public function testLockedPayrollMonthBlocksChanges(): void
    {
        DB::insert('payroll_runs', ['period' => '2031-08', 'status' => 'approved']);
        $this->assertStringContainsString('locked', HolidayService::add('2031-08-15', 'X')['error']);
        DB::insert('holidays', ['holiday_date' => '2031-08-20', 'name' => 'Existing']);
        $id = (int) DB::value('SELECT id FROM holidays WHERE holiday_date="2031-08-20"');
        $this->assertStringContainsString('locked', HolidayService::delete($id)['error']);
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM holidays WHERE id=?', [$id]));
    }

    public function testCsvImportAddsSkipsAndReportsErrors(): void
    {
        DB::insert('holidays', ['holiday_date' => '2032-01-15', 'name' => 'Existing']);
        $f = tempnam(sys_get_temp_dir(), 'hol');
        file_put_contents($f, "date,name\n2032-01-15,Dup\n2032-02-04,Independence Day\n2032-13-01,Bad date\n2032-04-13,\n");
        $r = HolidayService::importCsv($f);
        unlink($f);
        $this->assertSame(1, $r['added']);
        $this->assertSame(1, $r['skipped']);
        $this->assertCount(2, $r['errors']);
        $bad = tempnam(sys_get_temp_dir(), 'hol');
        file_put_contents($bad, "when,what\n2032-01-01,x\n");
        $this->assertSame(1, HolidayService::importCsv($bad)['errors'][0]['line']);
        unlink($bad);
    }

    public function testUpcomingAndLeaveWorkingDaysUseTheCalendar(): void
    {
        DB::insert('holidays', ['holiday_date' => date('Y-m-d', strtotime('+3 days')), 'name' => 'Soon']);
        $this->assertContains('Soon', array_column(HolidayService::upcoming(50), 'name'));
        DB::insert('holidays', ['holiday_date' => '2033-03-02', 'name' => 'Wed']);
        $this->assertSame(4.0, LeaveService::workingDays('2033-02-28', '2033-03-04', LeaveService::holidaysBetween('2033-02-28', '2033-03-04')));
    }
}
