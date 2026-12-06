<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\{Auth, DB};
use App\Services\UserService;
use Tests\DbTestCase;

final class UserAdminTest extends DbTestCase
{
    private function role(string $name): int
    {
        return (int) (DB::value('SELECT id FROM roles WHERE name=?', [$name]) ?? DB::insert('roles', ['name' => $name, 'label' => $name]));
    }

    private function emp(?int $user = null): int
    {
        return DB::insert('employees', ['user_id' => $user, 'emp_no' => 'U' . uniqid(), 'first_name' => 'A', 'last_name' => 'B', 'email' => uniqid() . '@t.com', 'hire_date' => '2020-01-01', 'basic_salary' => 1]);
    }

    public function testCreateGeneratesTemporaryPasswordLinksEmployeeAndForcesChange(): void
    {
        $e = $this->emp();
        $res = UserService::create(['name' => 'New One', 'email' => 'New.One@Test.com', 'role_id' => $this->role('employee'), 'employee_id' => $e, 'password' => '']);
        $this->assertArrayHasKey('id', $res);
        $row = DB::one('SELECT * FROM users WHERE id=?', [$res['id']]);
        $this->assertSame('new.one@test.com', $row['email']);
        $this->assertSame(1, (int) $row['must_change_password']);
        $this->assertTrue(password_verify($res['password'], $row['password_hash']));
        $this->assertSame($res['id'], (int) DB::value('SELECT user_id FROM employees WHERE id=?', [$e]));
        $this->assertSame('create', DB::value("SELECT action FROM audit_log WHERE entity='user' AND entity_id=?", [$res['id']]));
        $this->assertStringNotContainsString($res['password'], (string) DB::value("SELECT details FROM audit_log WHERE entity='user' AND entity_id=?", [$res['id']]) ?: '');
    }

    public function testCreateValidation(): void
    {
        $r = $this->role('employee');
        UserService::create(['name' => 'A', 'email' => 'dup@test.com', 'role_id' => $r]);
        $dup = UserService::create(['name' => 'B', 'email' => 'DUP@test.com', 'role_id' => $r]);
        $this->assertArrayHasKey('email', $dup['errors']);
        $weak = UserService::create(['name' => 'C', 'email' => 'c@test.com', 'role_id' => $r, 'password' => 'weak']);
        $this->assertArrayHasKey('password', $weak['errors']);
        $badRole = UserService::create(['name' => 'D', 'email' => 'd@test.com', 'role_id' => 999999]);
        $this->assertArrayHasKey('role_id', $badRole['errors']);
        $owner = $this->makeUser('owner' . uniqid() . '@t.com');
        $taken = UserService::create(['name' => 'E', 'email' => 'e@test.com', 'role_id' => $r, 'employee_id' => $this->emp($owner)]);
        $this->assertArrayHasKey('employee_id', $taken['errors']);
    }

    public function testCannotChangeOwnRoleOrDeactivateSelf(): void
    {
        $admin = $this->makeUser('a1' . uniqid() . '@t.com', 'x', 'admin');
        $this->makeUser('a2' . uniqid() . '@t.com', 'x', 'admin');
        $errs = UserService::update($admin, $admin, ['name' => 'x', 'email' => 'a1@t.com', 'role_id' => $this->role('employee'), 'is_active' => 1]);
        $this->assertArrayHasKey('_', $errs);
        $errs = UserService::update($admin, $admin, ['name' => 'x', 'email' => 'a1@t.com', 'role_id' => $this->role('admin'), 'is_active' => 0]);
        $this->assertArrayHasKey('_', $errs);
    }

    public function testLastActiveAdminIsProtected(): void
    {
        DB::run("UPDATE users SET is_active=0 WHERE role_id=?", [$this->role('admin')]);
        $only = $this->makeUser('only' . uniqid() . '@t.com', 'x', 'admin');
        $other = $this->makeUser('oth' . uniqid() . '@t.com', 'x', 'hr');
        $errs = UserService::update($only, $other, ['name' => 'x', 'email' => 'only@t.com', 'role_id' => $this->role('admin'), 'is_active' => 0]);
        $this->assertStringContainsString('last active administrator', $errs['_']);
        $second = $this->makeUser('sec' . uniqid() . '@t.com', 'x', 'admin');
        $this->assertSame([], UserService::update($only, $other, ['name' => 'x', 'email' => 'only2@t.com', 'role_id' => $this->role('admin'), 'is_active' => 0]));
        $this->assertSame(0, (int) DB::value('SELECT is_active FROM users WHERE id=?', [$only]));
        $this->assertGreaterThan(0, $second);
    }

    public function testDeactivatedUserCannotLogInAndRelinkMovesEmployee(): void
    {
        $actor = $this->makeUser('act' . uniqid() . '@t.com', 'x', 'admin');
        $u = $this->makeUser('u' . uniqid() . '@t.com');
        $e1 = $this->emp($u);
        $e2 = $this->emp();
        UserService::update($u, $actor, ['name' => 'N', 'email' => 'moved@t.com', 'role_id' => $this->role('employee'), 'employee_id' => $e2, 'is_active' => 1]);
        $this->assertNull(DB::value('SELECT user_id FROM employees WHERE id=?', [$e1]));
        $this->assertSame($u, (int) DB::value('SELECT user_id FROM employees WHERE id=?', [$e2]));
        UserService::update($u, $actor, ['name' => 'N', 'email' => 'moved@t.com', 'role_id' => $this->role('employee'), 'employee_id' => $e2, 'is_active' => 0]);
        $this->assertNotNull(Auth::attempt('moved@t.com', 'x'));
    }

    public function testResetPasswordRevokesTokensLiftsLockoutAndForcesChange(): void
    {
        $u = $this->makeUser('rp' . uniqid() . '@t.com', 'OldPass123x');
        DB::insert('api_tokens', ['user_id' => $u, 'name' => 't', 'token_hash' => str_repeat('a', 64)]);
        for ($i = 0; $i < 5; $i++) { Auth::attempt(DB::value('SELECT email FROM users WHERE id=?', [$u]), 'bad'); }
        $pw = UserService::resetPassword($u);
        $this->assertNotNull($pw);
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM api_tokens WHERE user_id=?', [$u]));
        $this->assertNull(Auth::attempt(DB::value('SELECT email FROM users WHERE id=?', [$u]), $pw), 'lockout must be lifted');
        $this->assertSame(1, (int) DB::value('SELECT must_change_password FROM users WHERE id=?', [$u]));
        $this->assertNull(UserService::resetPassword(99999999));
    }

    public function testChangePasswordRules(): void
    {
        $u = $this->makeUser('cp' . uniqid() . '@t.com', 'OldPass123x');
        DB::update('users', ['must_change_password' => 1], 'id=?', [$u]);
        $this->assertStringContainsString('incorrect', (string) UserService::changePassword($u, 'wrong', 'NewPass456yy', 'NewPass456yy'));
        $this->assertStringContainsString('match', (string) UserService::changePassword($u, 'OldPass123x', 'NewPass456yy', 'different'));
        $this->assertStringContainsString('different', (string) UserService::changePassword($u, 'OldPass123x', 'OldPass123x', 'OldPass123x'));
        $this->assertNotNull(UserService::changePassword($u, 'OldPass123x', 'short1', 'short1'));
        $this->assertNull(UserService::changePassword($u, 'OldPass123x', 'NewPass456yy', 'NewPass456yy'));
        $row = DB::one('SELECT * FROM users WHERE id=?', [$u]);
        $this->assertSame(0, (int) $row['must_change_password']);
        $this->assertTrue(password_verify('NewPass456yy', $row['password_hash']));
        $this->assertNotNull($row['password_changed_at']);
    }
}
