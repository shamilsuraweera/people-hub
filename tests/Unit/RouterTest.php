<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testStaticRouteWinsOverParameterRoute(): void
    {
        $r = new Router();
        $r->get('/employees/create', ['A', 'create']);
        $r->get('/employees/{id}', ['A', 'show']);
        $this->assertSame('create', $r->match('GET', '/employees/create')[0][1]);
        [$h, $params] = $r->match('GET', '/employees/42?x=1');
        $this->assertSame('show', $h[1]);
        $this->assertSame(['id' => '42'], $params);
    }

    public function testMethodMismatchAndUnknownReturnNull(): void
    {
        $r = new Router();
        $r->post('/login', ['A', 'login']);
        $this->assertNull($r->match('GET', '/login'));
        $this->assertNull($r->match('POST', '/nope'));
    }

    public function testTrailingSlashIgnored(): void
    {
        $r = new Router();
        $r->get('/employees', ['A', 'index']);
        $this->assertNotNull($r->match('GET', '/employees/'));
    }
}
