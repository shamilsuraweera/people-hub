<?php
declare(strict_types=1);

/**
 * Operational health from the command line. Exit code: 0 healthy, 1 needs attention, 2 failing.
 * Schedule it (cron or Task Scheduler, every 15 minutes) and alert on a non-zero exit, or add --quiet to print only problems.
 */
require __DIR__ . '/../app/bootstrap.php';

use App\Services\HealthService;

$quiet = in_array('--quiet', $argv, true);
$r = HealthService::all();
foreach ($r['checks'] as $c) {
    if ($quiet && $c['status'] === 'ok') {
        continue;
    }
    printf("%-5s %-20s %s\n", strtoupper($c['status']), $c['name'], $c['detail']);
}
echo 'Overall: ' . strtoupper($r['status']) . "\n";
exit(['ok' => 0, 'warn' => 1, 'fail' => 2][$r['status']]);
