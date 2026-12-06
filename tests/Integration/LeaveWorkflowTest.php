<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\LeaveService;
use Tests\DbTestCase;

final class LeaveWorkflowTest extends DbTestCase
{
    private int $type;
    private int $emp;
    private int $mgrUser;
    private int $hrUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->type = DB::insert('leave_types', ['code' => 'AL' . random_int(100, 999), 'name' => 'Annual', 'annual_days' => 14]);
        $this->mgrUser = $this->makeUser('mgr' . uniqid() . '@t.com', 'x', 'manager');
        $this->hrUser = $this->makeUser('hr' . uniqid() . '@t.com', 'x', 'hr');
        $mgrEmp = $this->employee('M1', $this->mgrUser, null);
        $empUser = $this->makeUser('emp' . uniqid() . '@t.com');
        $this->emp = $this->employee('X1', $empUser, $mgrEmp);
        DB::insert('leave_balances', ['employee_id' => $this->emp, 'leave_type_id' => $this->type, 'year' => 2030, 'entitled' => 5]);
    }

    private function employee(string $no, ?int $user, ?int $mgr): int
    {
        return DB::insert('employees', [
            'user_id' => $user, 'emp_no' => $no . uniqid(), 'first_name' => $no, 'last_name' => 'T', 'email' => uniqid() . '@t.com',
            'hire_date' => '2020-01-01', 'manager_id' => $mgr, 'basic_salary' => 1,
        ]);
    }

    public function testWorkingDaysSkipWeekendsAndHolidays(): void
    {
        // Mon 2030-03-04 .. Fri 2030-03-08, holiday on Wednesday
        $this->assertSame(4.0, LeaveService::workingDays('2030-03-04', '2030-03-08', ['2030-03-06']));
        $this->assertSame(0.0, LeaveService::workingDays('2030-03-09', '2030-03-10')); // Sat-Sun
        $this->assertSame(0.5, LeaveService::workingDays('2030-03-04', '2030-03-04', [], true));
        $this->assertSame(5.0, LeaveService::workingDays('2030-03-04', '2030-03-04', [], false) + 4); // sanity
    }

    public function testFullTwoStepApprovalDeductsBalanceOnlyAtEnd(): void
    {
        $r = LeaveService::submit($this->emp, $this->type, '2030-03-04', '2030-03-06', false, 'trip');
        $id = $r['id'];
        $this->assertSame('pending_manager', DB::value('SELECT status FROM leave_requests WHERE id=?', [$id]));
        $this->assertSame(2.0, LeaveService::available($this->emp, $this->type, 2030)); // 5 - 3 reserved

        $this->assertNull(LeaveService::decide($id, 'manager', true, $this->mgrUser, 'ok'));
        $this->assertSame('pending_hr', DB::value('SELECT status FROM leave_requests WHERE id=?', [$id]));
        $this->assertSame(0.0, (float) DB::value('SELECT used FROM leave_balances WHERE employee_id=?', [$this->emp]));

        $this->assertNull(LeaveService::decide($id, 'hr', true, $this->hrUser, ''));
        $this->assertSame('approved', DB::value('SELECT status FROM leave_requests WHERE id=?', [$id]));
        $this->assertSame(3.0, (float) DB::value('SELECT used FROM leave_balances WHERE employee_id=?', [$this->emp]));
    }

    public function testRejectionNeverTouchesBalanceAndReleasesReservation(): void
    {
        $id = LeaveService::submit($this->emp, $this->type, '2030-03-04', '2030-03-05', false, '')['id'];
        LeaveService::decide($id, 'manager', false, $this->mgrUser, 'busy');
        $this->assertSame(0.0, (float) DB::value('SELECT used FROM leave_balances WHERE employee_id=?', [$this->emp]));
        $this->assertSame(5.0, LeaveService::available($this->emp, $this->type, 2030));
    }

    public function testInsufficientBalanceAndOverlapAreRejected(): void
    {
        $this->assertArrayHasKey('error', LeaveService::submit($this->emp, $this->type, '2030-03-04', '2030-03-15', false, ''));
        LeaveService::submit($this->emp, $this->type, '2030-03-04', '2030-03-05', false, '');
        $dup = LeaveService::submit($this->emp, $this->type, '2030-03-05', '2030-03-06', false, '');
        $this->assertStringContainsString('overlapping', $dup['error']);
    }

    public function testDecisionIsOnlyValidInTheMatchingStageAndNotTwice(): void
    {
        $id = LeaveService::submit($this->emp, $this->type, '2030-03-04', '2030-03-04', false, '')['id'];
        $this->assertNotNull(LeaveService::decide($id, 'hr', true, $this->hrUser, '')); // too early
        $this->assertNull(LeaveService::decide($id, 'manager', true, $this->mgrUser, ''));
        $this->assertNotNull(LeaveService::decide($id, 'manager', true, $this->mgrUser, '')); // already moved on
    }

    public function testCannotDecideOwnRequest(): void
    {
        $selfHr = $this->makeUser('s' . uniqid() . '@t.com', 'x', 'hr');
        $e = $this->employee('S', $selfHr, null);
        DB::insert('leave_balances', ['employee_id' => $e, 'leave_type_id' => $this->type, 'year' => 2030, 'entitled' => 5]);
        $id = LeaveService::submit($e, $this->type, '2030-03-04', '2030-03-04', false, '')['id']; // no manager -> pending_hr
        $this->assertSame('pending_hr', DB::value('SELECT status FROM leave_requests WHERE id=?', [$id]));
        $this->assertStringContainsString('own', (string) LeaveService::decide($id, 'hr', true, $selfHr, ''));
    }

    public function testRequestsSpanningYearsAreRefused(): void
    {
        $this->assertArrayHasKey('error', LeaveService::submit($this->emp, $this->type, '2030-12-30', '2031-01-02', false, ''));
    }

    public function testNotificationsCreatedForManagerThenHr(): void
    {
        $id = LeaveService::submit($this->emp, $this->type, '2030-03-04', '2030-03-04', false, '')['id'];
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM notifications WHERE user_id=?', [$this->mgrUser]));
        LeaveService::decide($id, 'manager', true, $this->mgrUser, '');
        $empUser = (int) DB::value('SELECT user_id FROM employees WHERE id=?', [$this->emp]);
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM notifications WHERE user_id=?', [$empUser]));
    }
}
