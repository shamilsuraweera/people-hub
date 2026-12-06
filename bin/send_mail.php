<?php
declare(strict_types=1);

/**
 * Deliver queued email. Schedule every minute:  * * * * * php /path/to/bin/send_mail.php
 * (Windows: Task Scheduler, repeat every 1 minute.) A message is retried up to 5 times, then marked failed.
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Core\DB;
use App\Services\Mailer;

$r = Mailer::flush(200);
$failed = (int) DB::value("SELECT COUNT(*) FROM mail_queue WHERE status='failed'");
echo "Sent: {$r['sent']}, deferred or failed this run: {$r['failed']}, permanently failed in queue: $failed\n";
