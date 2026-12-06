<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    #[DataProvider('bad')]
    public function testRejects(string $pw, string $email = ''): void
    {
        $this->assertNotNull(PasswordPolicy::check($pw, $email));
    }

    public static function bad(): array
    {
        return [['short1'], ['onlylettersnodigits'], ['12345678901234'], ['password@123'], ['kasuni12345xx', 'kasuni@peoplehub.test'], [str_repeat('a1', 120)]];
    }

    public function testAccepts(): void
    {
        $this->assertNull(PasswordPolicy::check('Tr1cky-horse-battery', 'user@x.com'));
    }

    public function testGeneratedPasswordsAlwaysPassAndAreUnique(): void
    {
        $seen = [];
        for ($i = 0; $i < 50; $i++) {
            $p = PasswordPolicy::generate();
            $this->assertNull(PasswordPolicy::check($p));
            $this->assertSame(14, strlen($p));
            $this->assertDoesNotMatchRegularExpression('/[0Ol1I]/', $p);
            $seen[$p] = true;
        }
        $this->assertCount(50, $seen);
    }
}
