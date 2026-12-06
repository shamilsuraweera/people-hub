<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\{AbsenceService, PayrollService};
use Tests\DbTestCase;

/** October 2026: 22 working days, Thu 1 Oct first. Today (>= Dec 2026) is after the month, so absences can be deducted. */
final class AbsenceQueryTest extends DbTestCase
{
    private const P = '2026-10';
    private int $hr;
    private int $empId;
    private int $empUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hr = $this->makeUser('hrq' . uniqid() . '@t.com', 'x', 'hr');
        $permId = DB::value("SELECT id FROM permissions WHERE code='attendance.manage'") ?? DB::insert('permissions', ['code' => 'attendance.manage', 'label' => 'Edit attendance']);
        $roleId = (int) DB::value('SELECT role_id FROM users WHERE id=?', [$this->hr]);
        DB::run('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$roleId, $permId]);
        $this->empUser = $this->makeUser('emq' . uniqid() . '@t.com');
        $this->empId = DB::insert('employees', ['emp_no' => 'AQ' . uniqid(), 'first_name' => 'Q', 'last_name' => 'Tester', 'email' => uniqid() . '@t.com',
            'hire_date' => '2020-01-01', 'basic_salary' => 90000, 'user_id' => $this->empUser]);
        // Present on 3 days only, so the other 19 are unexplained absences and the employee counts as tracked.
        foreach (['2026-10-01', '2026-10-05', '2026-10-06'] as $d) {
            DB::insert('attendance', ['employee_id' => $this->empId, 'work_date' => $d, 'clock_in' => '09:00:00', 'clock_out' => '17:00:00', 'hours' => 8, 'status' => 'present']);
        }
    }

    public function testEmployeeSeesOwnAbsencesButUntrackedStaffSeeNone(): void
    {
        $this->assertCount(19, AbsenceService::datesFor($this->empId, self::P));
        $untracked = DB::insert('employees', ['emp_no' => 'UT' . uniqid(), 'first_name' => 'U', 'last_name' => 'T', 'email' => uniqid() . '@t.com', 'hire_date' => '2020-01-01', 'basic_salary' => 1]);
        $this->assertSame([], AbsenceService::datesFor($untracked, self::P), 'no attendance data: same rule as payroll');
    }

    public function testRaiseValidatesDateNoteAndDuplicates(): void
    {
        $this->assertNull(AbsenceService::raise($this->empId, '2026-10-07', 'At the client site'));
        $this->assertNotNull(AbsenceService::raise($this->empId, '2026-10-07', 'again'), 'duplicate');
        $this->assertNotNull(AbsenceService::raise($this->empId, '2026-10-08', 'x'), 'note too short');
        $this->assertNotNull(AbsenceService::raise($this->empId, '2026-10-05', 'I was here'), 'a present day is not an absence');
        $this->assertNotNull(AbsenceService::raise($this->empId, '2026-10-10', 'weekend'), 'Saturday is not a working day');
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM absence_queries WHERE employee_id=?', [$this->empId]));
    }

    public function testRaisingNotifiesHrAndResolvingNotifiesEmployee(): void
    {
        AbsenceService::raise($this->empId, '2026-10-07', 'At the client site');
        $this->assertSame(1, (int) DB::value("SELECT COUNT(*) FROM notifications WHERE user_id=? AND message LIKE '%queried an absence on 2026-10-07%'", [$this->hr]));
        $qid = (int) DB::value('SELECT id FROM absence_queries WHERE employee_id=?', [$this->empId]);
        $this->assertNotNull(AbsenceService::resolve($qid, $this->hr, 'x'), 'outcome required');
        $this->assertNull(AbsenceService::resolve($qid, $this->hr, 'Attendance corrected'));
        $this->assertNotNull(AbsenceService::resolve($qid, $this->hr, 'Attendance corrected'), 'cannot resolve twice');
        $this->assertSame(1, (int) DB::value("SELECT COUNT(*) FROM notifications WHERE user_id=? AND message LIKE '%was resolved: Attendance corrected%'", [$this->empUser]));
    }

    public function testApprovalIsBlockedWhileQueriesAreOpenThenAllowed(): void
    {
        $approver = $this->makeUser('apq' . uniqid() . '@t.com', 'x', 'admin');
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        AbsenceService::raise($this->empId, '2026-10-07', 'At the client site');
        $err = PayrollService::approve($run, $approver);
        $this->assertStringContainsString('still open', (string) $err);
        $this->assertSame('draft', DB::value('SELECT status FROM payroll_runs WHERE id=?', [$run]));
        AbsenceService::resolve((int) DB::value('SELECT id FROM absence_queries WHERE employee_id=?', [$this->empId]), $this->hr, 'Attendance corrected');
        $this->assertNull(PayrollService::approve($run, $approver));
    }

    public function testQueriesCannotBeRaisedOnceThePeriodIsApproved(): void
    {
        $approver = $this->makeUser('apq' . uniqid() . '@t.com', 'x', 'admin');
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        PayrollService::approve($run, $approver);
        $this->assertStringContainsString('already approved', (string) AbsenceService::raise($this->empId, '2026-10-07', 'Too late now'));
    }

    public function testRunsWithoutAbsenceDeductionAreNotBlockedByQueries(): void
    {
        $approver = $this->makeUser('apq' . uniqid() . '@t.com', 'x', 'admin');
        $run = PayrollService::generate(self::P, $this->hr, false)['id'];
        AbsenceService::raise($this->empId, '2026-10-07', 'At the client site');
        $this->assertNull(PayrollService::approve($run, $approver));
    }

    public function testNoticeGoesToEveryoneBeingDockedOnlyOncePerDayAndOnlyForDrafts(): void
    {
        $run = PayrollService::generate(self::P, $this->hr, true)['id'];
        $r = AbsenceService::notifyRun($run);
        $this->assertGreaterThanOrEqual(1, $r['notified']);
        $msg = DB::value("SELECT message FROM notifications WHERE user_id=? AND message LIKE 'Payroll for 2026-10 will deduct%'", [$this->empUser]);
        $this->assertStringContainsString('19 unexplained absence', (string) $msg);
        $this->assertSame(0, AbsenceService::notifyRun($run)['notified'], 'same-day repeat sends nothing');
        $this->assertNotNull(DB::value('SELECT absence_notice_at FROM payroll_runs WHERE id=?', [$run]));

        $off = PayrollService::generate('2026-09', $this->hr, false)['id'];
        $this->assertArrayHasKey('error', AbsenceService::notifyRun($off), 'run without absence deduction: nothing to announce');
    }
}
