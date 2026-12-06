<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use App\Core\DB;

if (DB::value('SELECT COUNT(*) FROM roles') > 0) {
    exit("Already seeded. Run `php bin/migrate.php --fresh && php bin/seed.php` to reset.\n");
}

$roles = ['admin' => 'Administrator', 'hr' => 'HR Officer', 'manager' => 'Line Manager', 'employee' => 'Employee'];
$perms = [
    'employees.view' => 'View employee directory',
    'employees.manage' => 'Create, edit and import employees',
    'leave.request' => 'Request leave',
    'leave.approve' => 'Approve team leave (manager step)',
    'leave.manage' => 'HR leave approval and balances',
    'attendance.view' => 'View attendance',
    'attendance.manage' => 'Edit and import attendance',
    'payroll.manage' => 'Run and approve payroll',
    'reports.view' => 'View reports',
    'onboarding.manage' => 'Manage onboarding',
    'users.manage' => 'Manage users and API tokens',
    'audit.view' => 'View audit log',
    'holidays.manage' => 'Manage the holiday calendar',
];
$grants = [
    'admin' => array_keys($perms),
    'hr' => ['employees.view', 'employees.manage', 'leave.request', 'leave.manage', 'attendance.view', 'attendance.manage', 'payroll.manage', 'reports.view', 'onboarding.manage', 'holidays.manage'],
    'manager' => ['employees.view', 'leave.request', 'leave.approve', 'attendance.view', 'reports.view'],
    'employee' => ['leave.request'],
];

$roleId = $permId = [];
foreach ($roles as $n => $l) { $roleId[$n] = DB::insert('roles', ['name' => $n, 'label' => $l]); }
foreach ($perms as $c => $l) { $permId[$c] = (int) (DB::value('SELECT id FROM permissions WHERE code=?', [$c]) ?? DB::insert('permissions', ['code' => $c, 'label' => $l])); }
foreach ($grants as $r => $list) {
    foreach ($list as $c) { DB::insert('role_permissions', ['role_id' => $roleId[$r], 'permission_id' => $permId[$c]]); }
}

$deptId = [];
foreach (['Human Resources', 'Finance', 'Engineering', 'Operations', 'Sales'] as $d) { $deptId[$d] = DB::insert('departments', ['name' => $d]); }
$desId = [];
foreach (['Director', 'Manager', 'Senior Executive', 'Executive', 'Assistant'] as $d) { $desId[$d] = DB::insert('designations', ['name' => $d]); }

$pw = password_hash('Password@123', PASSWORD_ARGON2ID);
// emp_no, first, last, dept, designation, salary, hire, role (null = no login), manager emp_no
$people = [
    ['E001', 'Nimal', 'Perera', 'Human Resources', 'Director', 150000, '2019-03-01', 'admin', null],
    ['E002', 'Kasuni', 'Fernando', 'Human Resources', 'Senior Executive', 95000, '2020-06-15', 'hr', 'E001'],
    ['E003', 'Ruwan', 'Silva', 'Engineering', 'Manager', 180000, '2019-08-12', 'manager', 'E001'],
    ['E004', 'Amaya', 'Jayasinghe', 'Engineering', 'Executive', 85000, '2023-02-01', 'employee', 'E003'],
    ['E005', 'Dilshan', 'Wickramasinghe', 'Engineering', 'Executive', 90000, '2022-09-05', null, 'E003'],
    ['E006', 'Hasini', 'Rathnayake', 'Engineering', 'Assistant', 60000, '2024-04-01', null, 'E003'],
    ['E007', 'Chamara', 'Gunawardena', 'Finance', 'Manager', 160000, '2020-01-20', null, 'E001'],
    ['E008', 'Sanduni', 'Weerasinghe', 'Finance', 'Executive', 78000, '2023-07-10', null, 'E007'],
    ['E009', 'Pradeep', 'Madushanka', 'Operations', 'Senior Executive', 82000, '2021-11-01', null, 'E001'],
    ['E010', 'Tharushi', 'De Alwis', 'Sales', 'Executive', 72000, '2024-01-15', null, 'E001'],
    ['E011', 'Isuru', 'Bandara', 'Sales', 'Assistant', 55000, '2025-05-02', null, 'E010'],
    ['E012', 'Nethmi', 'Karunaratne', 'Operations', 'Assistant', 52000, '2025-10-01', null, 'E009'],
];
$empId = [];
foreach ($people as [$no, $fn, $ln, $dep, $des, $sal, $hire, $role, $mgr]) {
    $email = strtolower($fn . '.' . $ln) . '@peoplehub.test';
    $email = str_replace(' ', '', $email);
    $userId = null;
    if ($role) {
        $loginEmail = $role . '@peoplehub.test';
        $userId = DB::insert('users', ['role_id' => $roleId[$role], 'name' => "$fn $ln", 'email' => $loginEmail, 'password_hash' => $pw]);
        $email = $loginEmail;
    }
    $empId[$no] = DB::insert('employees', [
        'user_id' => $userId, 'emp_no' => $no, 'first_name' => $fn, 'last_name' => $ln, 'email' => $email,
        'department_id' => $deptId[$dep], 'designation_id' => $desId[$des], 'basic_salary' => $sal,
        'hire_date' => $hire, 'manager_id' => $mgr ? $empId[$mgr] : null,
        'phone' => '07' . random_int(10000000, 79999999), 'bank_name' => 'Commercial Bank',
        'bank_account' => (string) random_int(1000000000, 9999999999), 'epf_no' => 'EPF' . random_int(10000, 99999),
    ]);
}

$leave = [['AL', 'Annual', 14, 1], ['CAS', 'Casual', 7, 1], ['SICK', 'Sick', 7, 1], ['NOPAY', 'No-pay', 0, 0]];
foreach ($leave as [$c, $n, $d, $p]) { DB::insert('leave_types', ['code' => $c, 'name' => $n, 'annual_days' => $d, 'is_paid' => $p]); }
$year = (int) date('Y');
foreach ($empId as $id) {
    foreach (DB::all('SELECT id, annual_days FROM leave_types') as $t) {
        DB::insert('leave_balances', ['employee_id' => $id, 'leave_type_id' => $t['id'], 'year' => $year, 'entitled' => $t['annual_days']]);
    }
}
foreach ([[$year . '-02-04', 'Independence Day'], [$year . '-05-01', 'May Day'], [$year . '-12-25', 'Christmas Day']] as [$d, $n]) {
    DB::insert('holidays', ['holiday_date' => $d, 'name' => $n]);
}

echo "Seeded. Logins (password Password@123): admin@, hr@, manager@, employee@peoplehub.test\n";
