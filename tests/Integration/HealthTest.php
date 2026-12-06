<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\HealthService;
use Tests\DbTestCase;

final class HealthTest extends DbTestCase
{
    private string $dir;
    private ?string $dbPass = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/ph-health-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
        unset($_ENV['MFA_REQUIRED_ROLES'], $_ENV['APP_ENV'], $_ENV['APP_DEBUG'], $_ENV['APP_URL'], $_ENV['MAIL_TRANSPORT']);
        $this->dbPass === null ? null : $_ENV['DB_PASS'] = $this->dbPass;
        parent::tearDown();
    }

    public function testCriticalChecksPassOnAMigratedDatabase(): void
    {
        $r = HealthService::critical();
        $this->assertSame('ok', $r['status'], json_encode($r['checks']));
        $this->assertSame(['Database', 'Migrations', 'Storage'], array_column($r['checks'], 'name'));
    }

    public function testPendingMigrationIsAFailure(): void
    {
        DB::run("DELETE FROM migrations WHERE name='011_absence_queries.sql'");
        $c = HealthService::migrations();
        $this->assertSame('fail', $c['status']);
        $this->assertStringContainsString('011_absence_queries.sql', $c['detail']);
    }

    public function testBackupAgeRules(): void
    {
        $this->assertSame('warn', HealthService::backups($this->dir)['status'], 'none found');
        touch($this->dir . '/peoplehub-1.sql.gz', time() - 3600);
        $this->assertSame('ok', HealthService::backups($this->dir)['status']);
        touch($this->dir . '/peoplehub-1.sql.gz', time() - (HealthService::BACKUP_MAX_AGE_HOURS + 2) * 3600);
        $c = HealthService::backups($this->dir);
        $this->assertSame('warn', $c['status']);
        $this->assertStringContainsString('stale', $c['detail']);
    }

    public function testMailQueueFlagsFailedAndStuckMessages(): void
    {
        $_ENV['MAIL_TRANSPORT'] = 'smtp';
        $this->assertSame('ok', HealthService::mail()['status']);
        DB::insert('mail_queue', ['to_email' => 'a@x.test', 'subject' => 's', 'body' => 'b', 'status' => 'failed']);
        $this->assertSame('warn', HealthService::mail()['status']);
        DB::run('DELETE FROM mail_queue');
        $id = DB::insert('mail_queue', ['to_email' => 'a@x.test', 'subject' => 's', 'body' => 'b']);
        DB::run('UPDATE mail_queue SET created_at = (NOW() - INTERVAL 1 HOUR) WHERE id=?', [$id]);
        $c = HealthService::mail();
        $this->assertSame('warn', $c['status']);
        $this->assertStringContainsString('send_mail.php', $c['detail']);
    }

    public function testProductionConfigWarnings(): void
    {
        $_ENV['APP_ENV'] = 'production';
        $_ENV['APP_DEBUG'] = 'true';
        $_ENV['APP_URL'] = 'http://localhost:8080';
        $c = HealthService::config();
        $this->assertSame('warn', $c['status']);
        $this->assertStringContainsString('APP_DEBUG', $c['detail']);
        $this->assertStringContainsString('https://', $c['detail']);
        $_ENV['APP_DEBUG'] = 'false';
        $_ENV['APP_URL'] = 'https://hr.example.com';
        $this->dbPass = $_ENV['DB_PASS'] ?? null;
        $_ENV['DB_PASS'] = 'a-strong-production-secret';
        $_ENV['MFA_REQUIRED_ROLES'] = 'admin,hr';
        $this->assertSame('ok', HealthService::config()['status']);
    }

    public function testLogTransportOnlyWarnsInProduction(): void
    {
        $_ENV['MAIL_TRANSPORT'] = 'log';
        $_ENV['APP_ENV'] = 'local';
        $this->assertSame('ok', HealthService::mail()['status']);
        $_ENV['APP_ENV'] = 'production';
        $this->assertSame('warn', HealthService::mail()['status']);
    }

    public function testOverallStatusIsTheWorstCheck(): void
    {
        $mk = fn(string $s) => ['name' => $s, 'status' => $s, 'detail' => ''];
        $this->assertSame('ok', HealthService::summarise([$mk('ok')])['status']);
        $this->assertSame('warn', HealthService::summarise([$mk('ok'), $mk('warn')])['status']);
        $this->assertSame('fail', HealthService::summarise([$mk('warn'), $mk('fail'), $mk('ok')])['status']);
    }
}
