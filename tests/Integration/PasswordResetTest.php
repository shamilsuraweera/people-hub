<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Mail\MailTransport;
use App\Services\{Mailer, PasswordResetService};
use Tests\DbTestCase;

final class PasswordResetTest extends DbTestCase
{
    private object $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = new class implements MailTransport {
            public array $sent = [];
            public function send(array $msg): void { $this->sent[] = $msg; }
        };
        Mailer::setTransport($this->t);
    }

    protected function tearDown(): void
    {
        Mailer::setTransport(null);
        parent::tearDown();
    }

    private function tokenFromMail(int $i = 0): string
    {
        preg_match('#/reset/([0-9a-f]{64})#', $this->t->sent[$i]['body'], $m);
        return $m[1] ?? '';
    }

    public function testUnknownAndDisabledAccountsGetNoEmailAndNoRow(): void
    {
        PasswordResetService::request('nobody@x.test');
        $off = $this->makeUser('off@x.test');
        DB::update('users', ['is_active' => 0], 'id=?', [$off]);
        PasswordResetService::request('off@x.test');
        $this->assertCount(0, $this->t->sent);
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM password_resets'));
    }

    public function testTokenIsStoredHashedAndWorksOnce(): void
    {
        $uid = $this->makeUser('u@x.test');
        PasswordResetService::request('U@x.test ');
        $token = $this->tokenFromMail();
        $this->assertNotSame('', $token);
        $this->assertSame(hash('sha256', $token), DB::value('SELECT token_hash FROM password_resets WHERE user_id=?', [$uid]));
        $this->assertNull(DB::value('SELECT 1 FROM password_resets WHERE token_hash=?', [$token]), 'raw token never stored');

        $this->assertNull(PasswordResetService::reset($token, 'BrandNew#2024x', 'BrandNew#2024x'));
        $hash = DB::value('SELECT password_hash FROM users WHERE id=?', [$uid]);
        $this->assertTrue(password_verify('BrandNew#2024x', $hash));
        $this->assertNotNull(PasswordResetService::reset($token, 'Another#2024xyz', 'Another#2024xyz'), 'second use rejected');
        $this->assertCount(2, $this->t->sent, 'reset link + "password changed" notice');
        $this->assertStringContainsString('was just changed', $this->t->sent[1]['body']);
    }

    public function testExpiredAndMalformedTokensAreRejected(): void
    {
        $uid = $this->makeUser('u@x.test');
        PasswordResetService::request('u@x.test');
        $token = $this->tokenFromMail();
        DB::run('UPDATE password_resets SET expires_at = (NOW() - INTERVAL 1 MINUTE) WHERE user_id=?', [$uid]);
        $this->assertFalse(PasswordResetService::valid($token));
        $this->assertNotNull(PasswordResetService::reset($token, 'BrandNew#2024x', 'BrandNew#2024x'));
        $this->assertFalse(PasswordResetService::valid("' OR 1=1 --"));
        $this->assertFalse(PasswordResetService::valid(str_repeat('z', 64)));
    }

    public function testPolicyAndMismatchAreEnforcedAndTokenSurvivesAFailedAttempt(): void
    {
        $this->makeUser('u@x.test');
        PasswordResetService::request('u@x.test');
        $token = $this->tokenFromMail();
        $this->assertNotNull(PasswordResetService::reset($token, 'short1', 'short1'));
        $this->assertNotNull(PasswordResetService::reset($token, 'BrandNew#2024x', 'Different#2024x'));
        $this->assertNotNull(PasswordResetService::reset($token, 'u@x.test1234', 'u@x.test1234'), 'must not contain email name');
        $this->assertTrue(PasswordResetService::valid($token), 'a typo does not burn the link');
    }

    public function testRequestsAreThrottledPerAccount(): void
    {
        $this->makeUser('u@x.test');
        for ($i = 0; $i < 6; $i++) { PasswordResetService::request('u@x.test'); }
        $this->assertCount(PasswordResetService::MAX_REQUESTS_PER_HOUR, $this->t->sent);
    }

    public function testResetKillsOtherLinksTokensAndLockoutAndClearsForcedChange(): void
    {
        $uid = $this->makeUser('u@x.test');
        DB::update('users', ['must_change_password' => 1], 'id=?', [$uid]);
        DB::insert('api_tokens', ['user_id' => $uid, 'name' => 't', 'token_hash' => hash('sha256', 'x')]);
        for ($i = 0; $i < 5; $i++) { DB::insert('login_attempts', ['email' => 'u@x.test', 'ip' => '1.1.1.1', 'success' => 0]); }
        PasswordResetService::request('u@x.test');
        PasswordResetService::request('u@x.test');
        [$a, $b] = [$this->tokenFromMail(0), $this->tokenFromMail(1)];
        $this->assertNull(PasswordResetService::reset($a, 'BrandNew#2024x', 'BrandNew#2024x'));
        $this->assertFalse(PasswordResetService::valid($b), 'sibling link dead');
        $this->assertSame(0, (int) DB::value('SELECT COUNT(*) FROM api_tokens WHERE user_id=?', [$uid]));
        $this->assertSame(0, (int) DB::value("SELECT COUNT(*) FROM login_attempts WHERE email='u@x.test'"));
        $this->assertSame(0, (int) DB::value('SELECT must_change_password FROM users WHERE id=?', [$uid]));
    }

    public function testResetMailIsSentEvenWhenUserOptedOutOfNotifications(): void
    {
        $uid = $this->makeUser('u@x.test');
        DB::update('users', ['notify_email' => 0], 'id=?', [$uid]);
        PasswordResetService::request('u@x.test');
        $this->assertCount(1, $this->t->sent);
    }
}
