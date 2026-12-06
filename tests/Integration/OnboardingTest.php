<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\OnboardingService;
use Tests\DbTestCase;

final class OnboardingTest extends DbTestCase
{
    public function testChecklistCreatedWithAssigneesDueDatesAndNotifications(): void
    {
        $hr = $this->makeUser('hr' . uniqid() . '@t.com', 'x', 'hr');
        $mgrUser = $this->makeUser('m' . uniqid() . '@t.com', 'x', 'manager');
        $empUser = $this->makeUser('e' . uniqid() . '@t.com');
        $mgr = DB::insert('employees', ['user_id' => $mgrUser, 'emp_no' => 'OM' . uniqid(), 'first_name' => 'M', 'last_name' => 'G', 'email' => uniqid() . '@t.com', 'hire_date' => '2020-01-01', 'basic_salary' => 1]);
        $emp = DB::insert('employees', ['user_id' => $empUser, 'manager_id' => $mgr, 'emp_no' => 'OE' . uniqid(), 'first_name' => 'N', 'last_name' => 'J', 'email' => uniqid() . '@t.com', 'hire_date' => '2026-12-01', 'basic_salary' => 1]);

        $n = OnboardingService::start($emp);
        $this->assertSame(6, $n);
        $this->assertSame($empUser, (int) DB::value("SELECT assignee_user_id FROM onboarding_tasks WHERE employee_id=? AND title LIKE 'Complete profile%'", [$emp]));
        $this->assertSame($mgrUser, (int) DB::value("SELECT assignee_user_id FROM onboarding_tasks WHERE employee_id=? AND title LIKE 'Welcome%'", [$emp]));
        $this->assertSame($hr, (int) DB::value("SELECT assignee_user_id FROM onboarding_tasks WHERE employee_id=? AND title LIKE 'Register%'", [$emp]));
        $this->assertSame('2026-12-31', DB::value("SELECT due_date FROM onboarding_tasks WHERE employee_id=? AND title LIKE '30-day%'", [$emp]));
        $this->assertGreaterThan(0, (int) DB::value('SELECT COUNT(*) FROM notifications WHERE user_id=?', [$mgrUser]));
    }

    public function testStartIsIdempotent(): void
    {
        $emp = DB::insert('employees', ['emp_no' => 'OI' . uniqid(), 'first_name' => 'N', 'last_name' => 'J', 'email' => uniqid() . '@t.com', 'hire_date' => '2026-12-01', 'basic_salary' => 1]);
        $this->assertSame(6, OnboardingService::start($emp));
        $this->assertSame(0, OnboardingService::start($emp));
        $this->assertSame(6, (int) DB::value('SELECT COUNT(*) FROM onboarding_tasks WHERE employee_id=?', [$emp]));
    }

    public function testOnlyAssigneeOrManagerCanComplete(): void
    {
        $a = $this->makeUser('a' . uniqid() . '@t.com');
        $b = $this->makeUser('b' . uniqid() . '@t.com');
        $emp = DB::insert('employees', ['emp_no' => 'OC' . uniqid(), 'first_name' => 'N', 'last_name' => 'J', 'email' => uniqid() . '@t.com', 'hire_date' => '2026-12-01', 'basic_salary' => 1]);
        $t = DB::insert('onboarding_tasks', ['employee_id' => $emp, 'title' => 'x', 'assignee_user_id' => $a, 'due_date' => '2026-12-05']);
        $this->assertNotNull(OnboardingService::complete($t, $b, false));
        $this->assertSame('open', DB::value('SELECT status FROM onboarding_tasks WHERE id=?', [$t]));
        $this->assertNull(OnboardingService::complete($t, $a, false));
        $this->assertSame('done', DB::value('SELECT status FROM onboarding_tasks WHERE id=?', [$t]));
    }
}
