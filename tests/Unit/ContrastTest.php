<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reads public/assets/css/tokens.css and fails when a colour change breaks WCAG AA (4.5:1) in either theme.
 */
final class ContrastTest extends TestCase
{
    private const AA = 4.5;
    private const CSS_DIR = __DIR__ . '/../../public/assets/css/';

    private string $css;

    protected function setUp(): void
    {
        $this->css = (string) file_get_contents(self::CSS_DIR . 'tokens.css');
    }

    // ---- colour maths -------------------------------------------------------------------------

    private static function hex(string $h): array
    {
        $h = ltrim($h, '#');
        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }

    private static function lin(float $c8): float
    {
        $c = $c8 / 255;
        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }

    private static function luminance(array $c): float
    {
        return 0.2126 * self::lin($c[0]) + 0.7152 * self::lin($c[1]) + 0.0722 * self::lin($c[2]);
    }

    private static function ratio(array $a, array $b): float
    {
        [$hi, $lo] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];
        return ($hi + 0.05) / ($lo + 0.05);
    }

    private static function toOklab(array $c): array
    {
        [$r, $g, $b] = [self::lin($c[0]), self::lin($c[1]), self::lin($c[2])];
        $l = ((0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3));
        $m = ((0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3));
        $s = ((0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3));
        return [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];
    }

    private static function fromOklab(array $lab): array
    {
        [$L, $a, $b] = $lab;
        $l = ($L + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($L - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($L - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
        $lin = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
        return array_map(static function (float $v): float {
            $v = max(0.0, min(1.0, $v));
            return 255 * ($v <= 0.0031308 ? 12.92 * $v : 1.055 * ($v ** (1 / 2.4)) - 0.055);
        }, $lin);
    }

    /** color-mix(in oklab, $a $pct%, $b) */
    private static function mix(array $a, float $pct, array $b): array
    {
        $la = self::toOklab($a);
        $lb = self::toOklab($b);
        $t = $pct / 100;
        return self::fromOklab([$la[0] * $t + $lb[0] * (1 - $t), $la[1] * $t + $lb[1] * (1 - $t), $la[2] * $t + $lb[2] * (1 - $t)]);
    }

    /** $fg painted at $alpha over $bg (browsers composite in sRGB) */
    private static function over(array $fg, float $alpha, array $bg): array
    {
        return [$fg[0] * $alpha + $bg[0] * (1 - $alpha), $fg[1] * $alpha + $bg[1] * (1 - $alpha), $fg[2] * $alpha + $bg[2] * (1 - $alpha)];
    }

    // ---- token loading ------------------------------------------------------------------------

    /** @return array<string,array{0:int,1:int,2:int}> tokens for theme 0 (light) or 1 (dark), incl. computed canvas */
    private function tokens(int $theme): array
    {
        $base = explode(":root[data-theme='light']", $this->css)[0];
        preg_match_all('/--cx-([a-z0-9-]+):\s*light-dark\(\s*(#[0-9a-f]{6})\s*,\s*(#[0-9a-f]{6})\s*\)/i', $base, $m, PREG_SET_ORDER);
        $t = [];
        foreach ($m as $row) {
            $t[$row[1]] = self::hex($row[2 + $theme]);
        }
        foreach (['brand', 'danger', 'success', 'warning'] as $k) {
            $t["$k-ink"] = self::mix($t[$k], 80, $t['fg']); // must match --cx-*-ink in tokens.css
        }
        $t['canvas'] = $theme === 0
            ? self::mix($t['surface-2'], 88, $t['border'])
            : self::mix($t['bg'], 70, [0, 0, 0]);
        return $t;
    }

    /** @return string[] palette names defined as :root[data-palette='x'] blocks */
    private function paletteNames(): array
    {
        preg_match_all("/\[data-palette='([a-z]+)'\]\s*\{/", $this->css, $m);
        return $m[1];
    }

    /** Tokens for a palette: the slate base with that palette's overrides applied. */
    private function paletteTokens(string $palette, int $theme): array
    {
        $t = $this->tokens($theme);
        if (!preg_match("/\[data-palette='$palette'\]\s*\{(.*?)\n\}/s", $this->css, $blk)) {
            $this->fail("palette $palette block not found");
        }
        preg_match_all('/--cx-([a-z0-9-]+):\s*light-dark\(\s*(#[0-9a-f]{6})\s*,\s*(#[0-9a-f]{6})\s*\)/i', $blk[1], $m, PREG_SET_ORDER);
        foreach ($m as $row) {
            $t[$row[1]] = self::hex($row[2 + $theme]);
        }
        foreach (['brand', 'danger', 'success', 'warning'] as $k) {
            $t["$k-ink"] = self::mix($t[$k], 80, $t['fg']);
        }
        $t['canvas'] = $theme === 0 ? self::mix($t['surface-2'], 88, $t['border']) : self::mix($t['bg'], 70, [0, 0, 0]);
        return $t;
    }

    /** @return string[] accent names defined as --cx-accent-NAME swatches */
    private function accentNames(): array
    {
        $names = [];
        foreach (array_keys($this->tokens(0)) as $k) {
            if (str_starts_with($k, 'accent-')) { $names[] = substr($k, 7); }
        }
        return $names;
    }

    /** every accent must actually be wired to --cx-brand */
    private function wiredAccents(): array
    {
        preg_match_all("/:root\[data-accent='([a-z]+)'\]\s*\{\s*--cx-brand:\s*var\(--cx-accent-([a-z]+)\)/", $this->css, $m, PREG_SET_ORDER);
        return array_map(fn($r) => $r[1] === $r[2] ? $r[1] : '!' . $r[1], $m);
    }

    public static function themes(): array
    {
        return ['light' => [0], 'dark' => [1]];
    }

    // ---- tests --------------------------------------------------------------------------------

    public function testAllExpectedTokensAndAccentsAreDefined(): void
    {
        $t = $this->tokens(0);
        foreach (['bg', 'surface', 'surface-2', 'border', 'fg', 'muted', 'brand', 'brand-fg', 'danger', 'success', 'warning', 'canvas'] as $k) {
            $this->assertArrayHasKey($k, $t, "token --cx-$k missing");
        }
        $this->assertCount(7, $this->accentNames(), 'seven accent choices');
        $this->assertEqualsCanonicalizing($this->accentNames(), $this->wiredAccents(), 'each swatch has a matching [data-accent] rule');
    }

    public function testCanvasDefinitionMatchesTheModelUsedHere(): void
    {
        $this->assertStringContainsString('color-mix(in oklab, var(--cx-surface-2) 88%, var(--cx-border))', $this->css);
        $this->assertStringContainsString('color-mix(in oklab, var(--cx-bg) 70%, black)', $this->css);
        foreach (['brand', 'danger', 'success', 'warning'] as $k) {
            $this->assertStringContainsString("--cx-$k-ink:", $this->css);
            $this->assertStringContainsString("color-mix(in oklab, var(--cx-$k) 80%, var(--cx-fg))", $this->css, "$k-ink formula drifted from the test model");
        }
    }

    #[DataProvider('themes')]
    public function testTextColoursMeetAaOnEverySurface(int $theme): void
    {
        $t = $this->tokens($theme);
        $fails = [];
        $check = function (string $fg, string $on) use ($t, &$fails): void {
            $r = self::ratio($t[$fg], $t[$on]);
            if ($r < self::AA) {
                $fails[] = sprintf('%s on %s = %.2f', $fg, $on, $r);
            }
        };
        foreach (['fg', 'muted'] as $fg) {
            foreach (['bg', 'surface', 'surface-2', 'canvas'] as $on) { $check($fg, $on); }
        }
        foreach (['brand', 'danger', 'success', 'warning'] as $fg) {
            foreach (['bg', 'surface', 'canvas'] as $on) { $check($fg, $on); }
        }
        $check('brand-fg', 'brand');
        $this->assertSame([], $fails, 'Below 4.5:1 in ' . ($theme ? 'dark' : 'light') . ' theme: ' . implode('; ', $fails));
    }

    public function testEveryAccentIsReadableAsTextAndAsAButtonFill(): void
    {
        $fails = [];
        foreach ([0, 1] as $theme) {
            $t = $this->tokens($theme);
            foreach ($this->accentNames() as $name) {
                $brand = $t["accent-$name"];
                foreach (['bg', 'surface', 'canvas'] as $on) {
                    $r = self::ratio($brand, $t[$on]);
                    if ($r < self::AA) { $fails[] = sprintf('%s/%s text on %s = %.2f', $name, $theme ? 'dark' : 'light', $on, $r); }
                }
                $r = self::ratio($t['brand-fg'], $brand);
                if ($r < self::AA) { $fails[] = sprintf('%s/%s brand-fg on fill = %.2f', $name, $theme ? 'dark' : 'light', $r); }
            }
        }
        $this->assertSame([], $fails, implode('; ', $fails));
    }

    #[DataProvider('themes')]
    public function testTintedBackgroundsKeepTextReadable(int $theme): void
    {
        $t = $this->tokens($theme);
        $fails = [];
        // soft buttons (12%, 20% on hover), status pills (12%), banners (9%): text uses the -ink colour on the tint
        $cases = [['brand', 0.12], ['brand', 0.20], ['danger', 0.12], ['success', 0.12], ['warning', 0.12], ['danger', 0.09]];
        foreach ($cases as [$colour, $alpha]) {
            foreach (['bg', 'surface'] as $under) {
                $tint = self::over($t[$colour], $alpha, $t[$under]);
                $r = self::ratio($t["$colour-ink"], $tint);
                if ($r < self::AA) { $fails[] = sprintf('%s-ink text on %d%% tint over %s = %.2f', $colour, $alpha * 100, $under, $r); }
            }
        }
        $this->assertSame([], $fails, implode('; ', $fails));
    }

    public function testComponentStylesheetsContainNoRawColours(): void
    {
        $files = array_filter(glob(self::CSS_DIR . '*.css') ?: [], fn($f) => !in_array(basename($f), ['tokens.css'], true));
        $bad = [];
        foreach ($files as $f) {
            $src = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($f));
            if (preg_match_all('/#[0-9a-f]{3,8}\b|\brgba?\(|\bhsla?\(/i', $src, $m)) {
                $bad[] = basename($f) . ': ' . implode(', ', array_unique($m[0]));
            }
        }
        $this->assertSame([], $bad, 'Colours belong in tokens.css only: ' . implode(' | ', $bad));
    }

    public function testSixPalettesExistSlateBeingTheDefault(): void
    {
        $this->assertEqualsCanonicalizing(['slate', 'neutral', 'warm', 'ocean', 'forest', 'plum'], $this->paletteNames());
    }

    /** Every palette x theme: text, brand, status colours, tints, and every accent on that palette's surfaces. */
    public function testEveryPaletteMeetsAaInBothThemesWithEveryAccent(): void
    {
        $fails = [];
        foreach ($this->paletteNames() as $pal) {
            foreach ([0, 1] as $theme) {
                $t = $this->paletteTokens($pal, $theme);
                $tag = "$pal/" . ($theme ? 'dark' : 'light');
                $chk = function (string $label, array $fg, array $bg) use (&$fails, $tag): void {
                    $r = self::ratio($fg, $bg);
                    if ($r < self::AA) { $fails[] = sprintf('%s %s = %.2f', $tag, $label, $r); }
                };
                foreach (['fg', 'muted'] as $fg) {
                    foreach (['bg', 'surface', 'surface-2', 'canvas'] as $on) { $chk("$fg on $on", $t[$fg], $t[$on]); }
                }
                foreach (['brand', 'danger', 'success', 'warning'] as $fg) {
                    foreach (['bg', 'surface', 'canvas'] as $on) { $chk("$fg on $on", $t[$fg], $t[$on]); }
                }
                $chk('brand-fg on brand', $t['brand-fg'], $t['brand']);
                foreach ([['brand', 0.12], ['brand', 0.20], ['danger', 0.12], ['success', 0.12], ['warning', 0.12]] as [$c, $a]) {
                    foreach (['bg', 'surface'] as $under) {
                        $chk(sprintf('%s-ink on %d%% tint over %s', $c, $a * 100, $under), $t["$c-ink"], self::over($t[$c], $a, $t[$under]));
                    }
                }
                foreach ($this->accentNames() as $acc) {
                    foreach (['bg', 'surface', 'canvas'] as $on) { $chk("accent $acc on $on", $t["accent-$acc"], $t[$on]); }
                    $chk("brand-fg on accent $acc", $t['brand-fg'], $t["accent-$acc"]);
                    $ink = self::mix($t["accent-$acc"], 80, $t['fg']);
                    foreach (['bg', 'surface'] as $under) { $chk("accent $acc ink on 12% tint over $under", $ink, self::over($t["accent-$acc"], 0.12, $t[$under])); }
                }
            }
        }
        $this->assertSame([], $fails, count($fails) . " failures:\n" . implode("\n", $fails));
    }
}
