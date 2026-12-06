<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Nav;
use PHPUnit\Framework\TestCase;

final class IconHelperTest extends TestCase
{
    private const SPRITE = __DIR__ . '/../../public/assets/icons.svg';

    public function testRendersOutlineAndFilledReferences(): void
    {
        $this->assertStringContainsString('#i-home"', icon('home'));
        $this->assertStringContainsString('#i-home-filled"', icon('home', true));
        $this->assertStringContainsString('aria-hidden="true"', icon('home'));
        $this->assertStringContainsString('size-5', icon('home', false, 'size-5'));
    }

    public function testUnknownOrHostileNamesRenderNothing(): void
    {
        $this->assertSame('', icon('no_such_icon'));
        $this->assertSame('', icon('home"><script>'));
    }

    public function testEveryListedIconExistsInTheSpriteInBothVariants(): void
    {
        $sprite = (string) file_get_contents(self::SPRITE);
        foreach (icon_names() as $n) {
            $this->assertStringContainsString('id="i-' . $n . '"', $sprite, "$n outline missing: run npm run build:icons");
            $this->assertStringContainsString('id="i-' . $n . '-filled"', $sprite, "$n filled missing");
        }
    }

    public function testEveryIconUsedInViewsAndNavIsInTheCentralList(): void
    {
        $used = Nav::iconNames();
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../app/Views')) as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                preg_match_all("/\\bicon\\(\\s*'([a-z0-9_]+)'/", (string) file_get_contents($f->getPathname()), $m);
                $used = array_merge($used, $m[1]);
            }
        }
        $this->assertSame([], array_values(array_diff(array_unique($used), icon_names())), 'icons used but not in ui/icons.json');
    }

    public function testNavShowsOnlyWhatThePermissionsAllowAndHighlightsTheLongestMatch(): void
    {
        $perms = ['leave.request', 'leave.approve'];
        $sections = Nav::visible(7, '/leave/approvals', fn($p) => in_array($p, $perms, true));
        $rows = [];
        foreach ($sections as $s) { foreach ($s['items'] as $i) { $rows[$i['label']] = $i['active']; } }
        $this->assertTrue($rows['Leave approvals']);
        $this->assertFalse($rows['My leave'], 'longest prefix wins');
        $this->assertArrayNotHasKey('Payroll', $rows);
        $this->assertArrayNotHasKey('Users', $rows);
        $this->assertArrayHasKey('My profile', $rows);
        $noEmp = Nav::visible(null, '/', fn() => true);
        $labels = array_merge(...array_map(fn($s) => array_column($s['items'], 'label'), $noEmp));
        $this->assertNotContains('My leave', $labels, 'accounts without an employee record get no personal pages');
        $this->assertNotContains('My payslips', $labels);
    }
}
