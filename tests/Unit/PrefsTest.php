<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Prefs;
use PHPUnit\Framework\TestCase;

final class PrefsTest extends TestCase
{
    public function testValidValuesPassThrough(): void
    {
        $this->assertSame(['theme' => 'dark', 'accent' => 'teal', 'nav' => 'collapsed'], Prefs::parse('theme=dark&accent=teal&nav=collapsed'));
        $this->assertSame('data-theme="dark" data-accent="teal"', Prefs::htmlAttrs(['theme' => 'dark', 'accent' => 'teal']));
    }

    public function testHostileAndUnknownValuesAreDropped(): void
    {
        $evil = ['theme' => '"><script>alert(1)</script>', 'accent' => "teal\" onmouseover=\"x", 'nav' => 'collapsed;evil', 'bogus' => 'dark'];
        $this->assertSame([], Prefs::parse(http_build_query($evil)));
        $this->assertSame([], Prefs::parse('theme[]=dark&accent[a]=teal'));
        $this->assertSame([], Prefs::parse(str_repeat('a', 300)));
        $this->assertSame([], Prefs::parse(null));
        $this->assertSame([], Prefs::parse('theme=system'), '"system" is represented by the absence of the attribute');
    }

    public function testHtmlAttrsRefusesAnythingNotWhitelistedEvenIfPassedDirectly(): void
    {
        $out = Prefs::htmlAttrs(['theme' => '"><script>', 'onload' => 'x', 'accent' => 'rose']);
        $this->assertSame('data-accent="rose"', $out);
        $this->assertStringNotContainsString('<', $out);
    }
}
