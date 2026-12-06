<?php
declare(strict_types=1);

namespace App\Mail;

interface MailTransport
{
    /**
     * @param array{to_email:string,to_name:?string,subject:string,body:string} $msg
     * @throws \Throwable when the message could not be handed off
     */
    public function send(array $msg): void;
}
