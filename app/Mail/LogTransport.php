<?php
declare(strict_types=1);

namespace App\Mail;

/** Development transport: appends the message to storage/logs/mail.log instead of sending it. */
final class LogTransport implements MailTransport
{
    public function send(array $msg): void
    {
        $entry = sprintf("--- %s\nTo: %s\nSubject: %s\n\n%s\n\n", date('c'), $msg['to_email'], $msg['subject'], $msg['body']);
        if (@file_put_contents(dirname(__DIR__, 2) . '/storage/logs/mail.log', $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write storage/logs/mail.log');
        }
    }
}
