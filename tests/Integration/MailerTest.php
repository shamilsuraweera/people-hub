<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Mail\MailTransport;
use App\Services\{Mailer, Notifier};
use Tests\DbTestCase;

final class MailerTest extends DbTestCase
{
    private object $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = new class implements MailTransport {
            public array $sent = [];
            public bool $fail = false;
            public function send(array $msg): void
            {
                if ($this->fail) { throw new \RuntimeException('smtp down'); }
                $this->sent[] = $msg;
            }
        };
        Mailer::setTransport($this->t);
    }

    protected function tearDown(): void
    {
        Mailer::setTransport(null);
        parent::tearDown();
    }

    public function testQueueSendsInlineWithNonSmtpTransportAndRecordsIt(): void
    {
        $id = Mailer::queue('a@x.test', 'A', "Hi\r\nBcc: evil@x.test", 'body');
        $this->assertCount(1, $this->t->sent);
        $this->assertStringNotContainsString("\n", $this->t->sent[0]['subject'], 'header injection stripped');
        $this->assertSame('sent', DB::value('SELECT status FROM mail_queue WHERE id=?', [$id]));
    }

    public function testFailureKeepsMessagePendingThenMarksFailedAfterMaxAttempts(): void
    {
        $this->t->fail = true;
        $id = Mailer::queue('a@x.test', null, 's', 'b');
        $this->assertSame('pending', DB::value('SELECT status FROM mail_queue WHERE id=?', [$id]));
        for ($i = 1; $i < Mailer::MAX_ATTEMPTS; $i++) { Mailer::flush(); }
        $row = DB::one('SELECT status, attempts, last_error FROM mail_queue WHERE id=?', [$id]);
        $this->assertSame('failed', $row['status']);
        $this->assertSame(Mailer::MAX_ATTEMPTS, (int) $row['attempts']);
        $this->assertSame('smtp down', $row['last_error']);
        $this->t->fail = false;
        Mailer::flush();
        $this->assertCount(0, $this->t->sent, 'failed messages are not retried forever');
    }

    public function testPendingMessagesSendOnFlushOnceRecovered(): void
    {
        $this->t->fail = true;
        $id = Mailer::queue('a@x.test', null, 's', 'b');
        $this->t->fail = false;
        $this->assertSame(['sent' => 1, 'failed' => 0], Mailer::flush());
        $this->assertSame('sent', DB::value('SELECT status FROM mail_queue WHERE id=?', [$id]));
    }

    public function testNotificationsAreEmailedUnlessUserOptedOut(): void
    {
        $uid = $this->makeUser('n@x.test');
        Notifier::user($uid, 'Your leave was approved.', '/leave');
        $this->assertCount(1, $this->t->sent);
        $this->assertSame('n@x.test', $this->t->sent[0]['to_email']);
        $this->assertStringContainsString('/leave', $this->t->sent[0]['body']);

        DB::update('users', ['notify_email' => 0], 'id=?', [$uid]);
        Notifier::user($uid, 'Another one.', '/leave');
        $this->assertCount(1, $this->t->sent, 'opted out: in-app only');
        $this->assertSame(2, (int) DB::value('SELECT COUNT(*) FROM notifications WHERE user_id=?', [$uid]));
    }

    public function testDisabledUsersAreNeverEmailed(): void
    {
        $uid = $this->makeUser('off@x.test');
        DB::update('users', ['is_active' => 0], 'id=?', [$uid]);
        Mailer::toUser($uid, 's', 'b', true);
        $this->assertCount(0, $this->t->sent);
    }
}
