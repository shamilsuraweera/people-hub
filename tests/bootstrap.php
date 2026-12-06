<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Core\{DB, Env};

Env::load(__DIR__ . '/../.env');
date_default_timezone_set('Asia/Colombo');
// Point the app at the isolated test database and rebuild its schema once per run.
$_ENV['DB_NAME'] = Env::get('DB_NAME_TEST', 'peoplehub_test');
DB::setPdo(null);

$pdo = DB::pdo();
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (DB::all('SHOW TABLES') as $row) {
    $pdo->exec('DROP TABLE `' . array_values($row)[0] . '`');
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$files = glob(__DIR__ . '/../database/migrations/*.sql');
sort($files);
foreach ($files as $f) {
    $pdo->exec(file_get_contents($f));
}
