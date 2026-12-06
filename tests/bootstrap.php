<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Core\{DB, Env};

Env::load(__DIR__ . '/../.env');
date_default_timezone_set('Asia/Colombo');
// Point the app at the isolated test database and rebuild its schema once per run.
$_ENV['DB_NAME'] = Env::get('DB_NAME_TEST', 'peoplehub_test');
DB::setPdo(null);
$_ENV['APP_KEY'] = base64_encode(str_repeat('k', 32)); // fixed test key for secretbox

$pdo = DB::pdo();
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (DB::all('SHOW TABLES') as $row) {
    $pdo->exec('DROP TABLE `' . array_values($row)[0] . '`');
}
$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
$files = glob(__DIR__ . '/../database/migrations/*.sql');
sort($files);
$pdo->exec('CREATE TABLE migrations (name VARCHAR(100) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
foreach ($files as $f) {
    $pdo->exec(file_get_contents($f));
    DB::insert('migrations', ['name' => basename($f)]); // same bookkeeping as bin/migrate.php
}

// Tests never write mail.log or touch SMTP; individual tests install a recording transport when they assert on mail.
App\Services\Mailer::setTransport(new class implements App\Mail\MailTransport {
    public function send(array $msg): void {}
});
