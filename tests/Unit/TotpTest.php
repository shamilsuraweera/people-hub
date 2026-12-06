<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\{Crypto, Totp};
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    /** RFC 6238 appendix B secret "12345678901234567890" (SHA-1); the RFC lists 8-digit codes, we use the last 6. */
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function testRfc6238Vectors(): void
    {
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $t => $code) {
            $this->assertSame($code, Totp::code(self::SECRET, Totp::step($t)), "T=$t");
        }
    }

    public function testBase32RoundTrip(): void
    {
        $bin = random_bytes(20);
        $this->assertSame($bin, Totp::base32Decode(Totp::base32Encode($bin)));
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::SECRET));
        $this->assertSame(32, strlen(Totp::generateSecret()));
        $this->assertSame('', Totp::base32Decode('not*base32!'));
    }

    public function testVerifyAcceptsOneStepOfDriftAndNoMore(): void
    {
        $now = 1111111109;
        $step = Totp::step($now);
        $this->assertSame($step, Totp::verify(self::SECRET, Totp::code(self::SECRET, $step), null, $now));
        $this->assertSame($step - 1, Totp::verify(self::SECRET, Totp::code(self::SECRET, $step - 1), null, $now));
        $this->assertSame($step + 1, Totp::verify(self::SECRET, Totp::code(self::SECRET, $step + 1), null, $now));
        $this->assertNull(Totp::verify(self::SECRET, Totp::code(self::SECRET, $step - 2), null, $now));
        $this->assertNull(Totp::verify(self::SECRET, Totp::code(self::SECRET, $step + 2), null, $now));
    }

    public function testAUsedStepCannotBeReplayedAndOlderStepsAreRefused(): void
    {
        $now = 1111111109;
        $step = Totp::step($now);
        $code = Totp::code(self::SECRET, $step);
        $this->assertNull(Totp::verify(self::SECRET, $code, $step, $now), 'same step again');
        $this->assertNull(Totp::verify(self::SECRET, Totp::code(self::SECRET, $step - 1), $step, $now), 'older step');
        $this->assertSame($step + 1, Totp::verify(self::SECRET, Totp::code(self::SECRET, $step + 1), $step, $now), 'a newer step still works');
    }

    public function testMalformedInputIsRejectedAndSeparatorsAreIgnored(): void
    {
        $now = 59;
        $code = Totp::code(self::SECRET, Totp::step($now));
        foreach (['', '12345', '1234567', 'abcdef', "$code; DROP", '28 70 82x'] as $bad) {
            $this->assertNull(Totp::verify(self::SECRET, $bad, null, $now), $bad);
        }
        $this->assertNotNull(Totp::verify(self::SECRET, substr($code, 0, 3) . ' ' . substr($code, 3), null, $now));
        $this->assertNull(Totp::verify('!!!', $code, null, $now), 'bad secret');
    }

    public function testProvisioningUri(): void
    {
        $u = Totp::uri('a.b@x.test', 'PeopleHub', self::SECRET);
        $this->assertStringStartsWith('otpauth://totp/PeopleHub%3Aa.b%40x.test?secret=' . self::SECRET, $u);
        $this->assertStringContainsString('issuer=PeopleHub', $u);
        $this->assertStringContainsString('digits=6&period=30', $u);
    }

    public function testSecretboxRoundTripAndTamperDetection(): void
    {
        $this->assertTrue(Crypto::available());
        $sealed = Crypto::seal('JBSWY3DPEHPK3PXP');
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', $sealed);
        $this->assertNotSame($sealed, Crypto::seal('JBSWY3DPEHPK3PXP'), 'fresh nonce each time');
        $this->assertSame('JBSWY3DPEHPK3PXP', Crypto::open($sealed));
        $raw = base64_decode($sealed);
        $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] ^ "\x01";
        $this->assertNull(Crypto::open(base64_encode($raw)), 'a flipped bit is detected');
        $this->assertNull(Crypto::open('garbage'));
    }
}
