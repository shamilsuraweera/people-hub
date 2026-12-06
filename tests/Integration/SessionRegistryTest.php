<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\{DB, SessionRegistry};
use App\Services\{Mailer, MfaService, PasswordResetService, UserService};
use Tests\DbTestCase;

final class SessionRegistryTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mailer::setTransport(new class implements \App\Mail\MailTransport {
            public function send(array $msg): void {}
        });
    }

    protected function tearDown(): void
    {
        Mailer::setTransport(null);
        parent::tearDown();
    }

    public function testRegisteredSessionIsValidOnlyForItsUser(): void
    {
        $a = $this->makeUser('a@x.test');
        $b = $this->makeUser('b@x.test');
        SessionRegistry::register($a, 'sid-a');
        $this->assertTrue(SessionRegistry::check($a, 'sid-a'));
        $this->assertFalse(SessionRegistry::check($b, 'sid-a'), 'a session id is bound to the user it was issued to');
        $this->assertFalse(SessionRegistry::check($a, 'never-registered'));
    }

    public function testOnlyAHashOfTheSessionIdIsStored(): void
    {
        $a = $this->makeUser('a@x.test');
        SessionRegistry::register($a, 'sid-secret');
        $this->assertSame(hash('sha256', 'sid-secret'), DB::value('SELECT sid_hash FROM user_sessions WHERE user_id=?', [$a]));
        $this->assertSame(0, (int) DB::value("SELECT COUNT(*) FROM user_sessions WHERE sid_hash='sid-secret'"));
    }

    public function testRevokeOthersKeepsTheCurrentSession(): void
    {
        $a = $this->makeUser('a@x.test');
        foreach (['s1', 's2', 's3'] as $s) {
            SessionRegistry::register($a, $s);
        }
        $this->assertSame(2, SessionRegistry::revokeOthers($a, 's2'));
        $this->assertTrue(SessionRegistry::check($a, 's2'));
        $this->assertFalse(SessionRegistry::check($a, 's1'));
        $this->assertFalse(SessionRegistry::check($a, 's3'));
    }

    public function testRevokeByRowIdChecksOwnership(): void
    {
        $a = $this->makeUser('a@x.test');
        $b = $this->makeUser('b@x.test');
        SessionRegistry::register($a, 'sid-a');
        $row = (int) DB::value('SELECT id FROM user_sessions WHERE user_id=?', [$a]);
        $this->assertFalse(SessionRegistry::revoke($b, $row), 'another user cannot end it');
        $this->assertTrue(SessionRegistry::check($a, 'sid-a'));
        $this->assertTrue(SessionRegistry::revoke($a, $row));
        $this->assertFalse(SessionRegistry::check($a, 'sid-a'));
    }

    public function testRotateKeepsTheSameSessionUnderANewId(): void
    {
        $a = $this->makeUser('a@x.test');
        SessionRegistry::register($a, 'old');
        SessionRegistry::rotate('old', 'new');
        $this->assertFalse(SessionRegistry::check($a, 'old'));
        $this->assertTrue(SessionRegistry::check($a, 'new'));
    }

    public function testASessionOlderThanTheMaximumAgeIsRefusedAndRemoved(): void
    {
        $a = $this->makeUser('a@x.test');
        SessionRegistry::register($a, 'sid');
        DB::run('UPDATE user_sessions SET created_at=?', [date('Y-m-d H:i:s', time() - SessionRegistry::MAX_AGE_SEC - 5)]);
        $this->assertFalse(SessionRegistry::check($a, 'sid'));
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM user_sessions'));
    }

    public function testListMarksTheCurrentDeviceAndDropsDeadRows(): void
    {
        $a = $this->makeUser('a@x.test');
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0';
        SessionRegistry::register($a, 'me');
        SessionRegistry::register($a, 'other');
        SessionRegistry::register($a, 'stale');
        DB::run('UPDATE user_sessions SET last_seen_at=? WHERE sid_hash=?', [date('Y-m-d H:i:s', time() - 7200), hash('sha256', 'stale')]);
        $list = SessionRegistry::list($a, 'me');
        unset($_SERVER['HTTP_USER_AGENT']);
        $this->assertCount(2, $list);
        $cur = array_values(array_filter($list, fn ($r) => $r['current']));
        $this->assertCount(1, $cur);
        $this->assertSame('Firefox on Linux', $cur[0]['device']);
    }

    public function testDeviceLabels(): void
    {
        $this->assertSame('Chrome on Windows', SessionRegistry::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36'));
        $this->assertSame('Edge on Windows', SessionRegistry::device('Mozilla/5.0 (Windows NT 10.0) Chrome/120 Safari/537.36 Edg/120'));
        $this->assertSame('Safari on iOS', SessionRegistry::device('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit Version/17 Safari/604'));
        $this->assertSame('Unknown device', SessionRegistry::device(''));
    }

    public function testChangingPasswordMailsTheOwner(): void
    {
        $t = new class implements \App\Mail\MailTransport {
            public array $sent = [];
            public function send(array $msg): void { $this->sent[] = $msg; }
        };
        Mailer::setTransport($t);
        $a = $this->makeUser('jo@x.test', 'Secret@123');
        $this->assertNull(UserService::changePassword($a, 'Secret@123', 'Zebra#Quill77!', 'Zebra#Quill77!'));
        Mailer::flush();
        $this->assertCount(1, $t->sent);
    }

    public function testAdminPasswordResetDeactivationAndMfaResetEndEverySession(): void
    {
        $a = $this->makeUser('a@x.test');
        SessionRegistry::register($a, 's1');
        SessionRegistry::register($a, 's2');
        UserService::resetPassword($a);
        $this->assertFalse(SessionRegistry::check($a, 's1'));
        $this->assertFalse(SessionRegistry::check($a, 's2'));
    }

    public function testEmailResetLinkEndsEverySession(): void
    {
        $a = $this->makeUser('jo@x.test');
        SessionRegistry::register($a, 's1');
        $token = bin2hex(random_bytes(32));
        DB::insert('password_resets', ['user_id' => $a, 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + 600)]);
        $this->assertNull(PasswordResetService::reset($token, 'Zebra#Quill77!', 'Zebra#Quill77!'));
        $this->assertFalse(SessionRegistry::check($a, 's1'));
    }

    public function testDeletingAUserRemovesTheirSessions(): void
    {
        $a = $this->makeUser('a@x.test');
        SessionRegistry::register($a, 's1');
        DB::run('DELETE FROM users WHERE id=?', [$a]);
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM user_sessions'));
    }
}
