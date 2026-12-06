<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRequiredFailsOnBlankAndWhitespace(): void
    {
        $e = Validator::check(['name' => '   '], ['name' => 'required']);
        $this->assertArrayHasKey('name', $e);
    }

    public function testOptionalBlankSkipsOtherRules(): void
    {
        $this->assertSame([], Validator::check(['email' => ''], ['email' => 'email']));
    }

    #[DataProvider('dates')]
    public function testDate(string $value, bool $valid): void
    {
        $this->assertSame($valid, Validator::check(['d' => $value], ['d' => 'date']) === []);
    }

    public static function dates(): array
    {
        return [['2026-02-28', true], ['2026-02-30', false], ['28-02-2026', false], ['abc', false]];
    }

    public function testNumericMinInAndMax(): void
    {
        $this->assertArrayHasKey('n', Validator::check(['n' => '-1'], ['n' => 'numeric|min:0']));
        $this->assertSame([], Validator::check(['n' => '0'], ['n' => 'numeric|min:0']));
        $this->assertArrayHasKey('s', Validator::check(['s' => 'x'], ['s' => 'in:a,b']));
        $this->assertArrayHasKey('t', Validator::check(['t' => str_repeat('a', 6)], ['t' => 'max:5']));
    }
}
