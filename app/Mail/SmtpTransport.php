<?php
declare(strict_types=1);

namespace App\Mail;

use App\Core\Env;
use PHPMailer\PHPMailer\PHPMailer;

/** SMTP via PHPMailer. Configure MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS, MAIL_ENCRYPTION (tls|ssl|none), MAIL_FROM. */
final class SmtpTransport implements MailTransport
{
    public function send(array $msg): void
    {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = (string) Env::get('MAIL_HOST', 'localhost');
        $m->Port = (int) Env::get('MAIL_PORT', '587');
        $enc = strtolower((string) Env::get('MAIL_ENCRYPTION', 'tls'));
        $m->SMTPSecure = $enc === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($enc === 'none' ? '' : PHPMailer::ENCRYPTION_STARTTLS);
        $m->SMTPAutoTLS = $enc !== 'none';
        $user = (string) Env::get('MAIL_USER', '');
        $m->SMTPAuth = $user !== '';
        $m->Username = $user;
        $m->Password = (string) Env::get('MAIL_PASS', '');
        $m->Timeout = 10;
        $m->CharSet = 'UTF-8';
        $m->setFrom((string) Env::get('MAIL_FROM', 'peoplehub@localhost'), (string) Env::get('MAIL_FROM_NAME', 'PeopleHub'));
        $m->addAddress($msg['to_email'], (string) ($msg['to_name'] ?? ''));
        $m->Subject = $msg['subject'];
        $m->Body = $msg['body'];
        $m->isHTML(false);
        $m->send();
    }
}
