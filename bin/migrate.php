<?php
declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use App\Core\DB;

$fresh = in_array('--fresh', $argv, true);
$pdo = DB::pdo();

if ($fresh) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (DB::all('SHOW TABLES') as $row) {
        $pdo->exec('DROP TABLE `' . array_values($row)[0] . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    echo "Dropped all tables.\n";
}

$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
    name VARCHAR(100) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$done = array_column(DB::all('SELECT name FROM migrations'), 'name');

$files = glob(__DIR__ . '/../database/migrations/*.sql');
sort($files);
foreach ($files as $f) {
    $name = basename($f);
    if (in_array($name, $done, true)) {
        continue;
    }
    $pdo->exec(file_get_contents($f)); // DDL auto-commits in MariaDB
    DB::insert('migrations', ['name' => $name]);
    echo "Applied $name\n";
}
echo "Migrations up to date.\n";
