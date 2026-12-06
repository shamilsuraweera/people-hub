<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\{Auth, DB};
use Tests\DbTestCase;

final class AuthTest extends DbTestCase
{
    public function testValidLoginSetsSessionAndRecordsAttempt(): void
    {
        $id = $this->makeUser('a@test.com');
        $this->assertNull(Auth::attempt('A@Test.com', 'Secret@123'));
        $this->assertSame($id, $_SESSION['uid']);
        $this->assertSame(1, (int) DB::value('SELECT COUNT(*) FROM login_attempts WHERE success=1'));
    }

    public function testWrongPasswordIsRejectedWithGenericMessage(): void
    {
        $this->makeUser('a@test.com');
        $known = Auth::attempt('a@test.com', 'nope');
        $unknown = Auth::attempt('ghost@test.com', 'nope');
        $this->assertSame($known, $unknown, 'must not reveal whether the account exists');
        $this->assertArrayNotHasKey('uid', $_SESSION);
    }

    public function testAccountLocksAfterFiveFailuresEvenWithCorrectPassword(): void
    {
        $this->makeUser('a@test.com');
        for ($i = 0; $i < Auth::MAX_FAILS; $i++) {
            Auth::attempt('a@test.com', 'bad');
        }
        $this->assertStringContainsString('Too many', (string) Auth::attempt('a@test.com', 'Secret@123'));
        $this->assertArrayNotHasKey('uid', $_SESSION);
    }

    public function testInactiveUserCannotLogIn(): void
    {
        $id = $this->makeUser('a@test.com');
        DB::update('users', ['is_active' => 0], 'id=?', [$id]);
        $this->assertNotNull(Auth::attempt('a@test.com', 'Secret@123'));
    }

    public function testPermissionsComeFromRole(): void
    {
        $this->makeUser('hr@test.com', 'Secret@123', 'hrtest');
        $rid = (int) DB::value("SELECT id FROM roles WHERE name='hrtest'");
        $pid = DB::insert('permissions', ['code' => 'x.do', 'label' => 'x']);
        DB::insert('role_permissions', ['role_id' => $rid, 'permission_id' => $pid]);
        Auth::attempt('hr@test.com', 'Secret@123');
        $this->assertTrue(Auth::can('x.do'));
        $this->assertFalse(Auth::can('y.do'));
    }
}
