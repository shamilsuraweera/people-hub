<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\{Auth, Crypto, DB, Totp};
use App\Mail\MailTransport;
use App\Services\{Mailer, MfaService};
use Tests\DbTestCase;

final class MfaTest extends DbTestCase
{
    private object $mail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mail = new class implements MailTransport {
            public array $sent = [];
            public function send(array $msg): void { $this->sent[] = $msg; }
        };
        Mailer::setTransport($this->mail);
    }

    protected function tearDown(): void
    {
        Mailer::setTransport(new class implements MailTransport { public function send(array $msg): void {} });
        unset($_ENV['MFA_REQUIRED_ROLES']);
        parent::tearDown();
    }

    /** Enrol a user end to end through the service; returns [userId, secret, recoveryCodes]. */
    private function enrolled(string $email = 'm@x.test', string $role = 'employee'): array
    {
        $id = $this->makeUser($email, 'Secret@123', $role);
        $secret = MfaService::beginSetup();
        $r = MfaService::confirmSetup($id, Totp::code($secret, Totp::step()));
        $this->assertArrayHasKey('codes', $r, json_encode($r));
        return [$id, $secret, $r['codes']];
    }

    private function nextCode(string $secret): string
    {
        return Totp::code($secret, Totp::step() + 1); // a step ahead of anything already used
    }

    public function testEnrolmentStoresAnEncryptedSecretAndTenHashedRecoveryCodes(): void
    {
        [$id, $secret, $codes] = $this->enrolled();
        $stored = (string) DB::value('SELECT mfa_secret FROM users WHERE id=?', [$id]);
        $this->assertStringNotContainsString($secret, $stored);
        $this->assertSame($secret, Crypto::open($stored));
        $this->assertTrue(MfaService::isEnabled($id));
        $this->assertCount(MfaService::RECOVERY_CODES, $codes);
        $this->assertSame(MfaService::RECOVERY_CODES, MfaService::recoveryRemaining($id));
        $raw = str_replace('-', '', $codes[0]);
        $this->assertNull(DB::value('SELECT 1 FROM mfa_recovery_codes WHERE code_hash=?', [$raw]), 'codes are stored hashed');
        $this->assertNotNull(DB::value('SELECT 1 FROM mfa_recovery_codes WHERE code_hash=?', [hash('sha256', $raw)]));
        $this->assertArrayNotHasKey('mfa_setup', $_SESSION, 'pending secret is gone from the session');
        $this->assertStringContainsString('turned on', $this->mail->sent[0]['subject']);
    }

    public function testWrongCodeDuringSetupDoesNotEnable(): void
    {
        $id = $this->makeUser('m@x.test');
        MfaService::beginSetup();
        $this->assertArrayHasKey('error', MfaService::confirmSetup($id, '000000'));
        $this->assertFalse(MfaService::isEnabled($id));
        $this->assertArrayHasKey('error', MfaService::confirmSetup($id, 'abcdef'));
    }

    public function testSetupExpires(): void
    {
        $id = $this->makeUser('m@x.test');
        $secret = MfaService::beginSetup();
        $_SESSION['mfa_setup']['at'] = time() - MfaService::SETUP_TTL - 1;
        $this->assertStringContainsString('expired', MfaService::confirmSetup($id, Totp::code($secret, Totp::step()))['error']);
    }

    public function testPasswordAloneDoesNotSignInAnMfaUser(): void
    {
        [$id] = $this->enrolled();
        $_SESSION = [];
        Auth::reset();
        $this->assertNull(Auth::attempt('m@x.test', 'Secret@123'));
        $this->assertArrayNotHasKey('uid', $_SESSION, 'no session identity yet');
        $this->assertSame($id, Auth::mfaPending());
        $this->assertNull(Auth::user());
    }

    public function testCorrectCodeCompletesSignInAndWrongOneDoesNot(): void
    {
        [$id, $secret] = $this->enrolled();
        $_SESSION = [];
        Auth::attempt('m@x.test', 'Secret@123');
        $this->assertFalse(MfaService::verify($id, '123456')['ok']);
        $this->assertFalse(Auth::completeMfa(), 'a wrong code never completes sign-in');
        $this->assertArrayNotHasKey('uid', $_SESSION);
        $this->assertTrue(MfaService::verify($id, $this->nextCode($secret))['ok']);
        $this->assertTrue(Auth::completeMfa());
        $this->assertSame($id, $_SESSION['uid']);
        $this->assertArrayNotHasKey('mfa_pending', $_SESSION);
    }

    public function testCompleteMfaRefusesWithoutProofOfASecondFactor(): void
    {
        [$id, $secret] = $this->enrolled();
        $_SESSION = [];
        Auth::attempt('m@x.test', 'Secret@123');
        $this->assertFalse(Auth::completeMfa(), 'password only');
        $this->assertArrayNotHasKey('uid', $_SESSION);
        $_SESSION['mfa_proof'] = ['uid' => $id + 999, 'at' => time()];
        $this->assertFalse(Auth::completeMfa(), 'proof for somebody else');
        MfaService::verify($id, $this->nextCode($secret));
        $this->assertTrue(Auth::completeMfa());
        $this->assertArrayNotHasKey('mfa_proof', $_SESSION);
    }

    public function testAnAcceptedCodeCannotBeReplayed(): void
    {
        [$id, $secret] = $this->enrolled();
        $code = $this->nextCode($secret);
        $this->assertTrue(MfaService::verify($id, $code)['ok']);
        $this->assertFalse(MfaService::verify($id, $code)['ok'], 'same code, second time');
    }

    public function testFiveWrongCodesLockVerificationEvenForTheRightCode(): void
    {
        [$id, $secret] = $this->enrolled();
        for ($i = 0; $i < Auth::MAX_FAILS; $i++) {
            $this->assertFalse(MfaService::verify($id, '000000')['ok']);
        }
        $r = MfaService::verify($id, $this->nextCode($secret));
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('Too many', $r['error']);
    }

    public function testRecoveryCodeWorksOnceThenIsSpentAndTheOwnerIsTold(): void
    {
        [$id, , $codes] = $this->enrolled();
        $this->mail->sent = [];
        $r = MfaService::verify($id, strtoupper($codes[3])); // case and the dash do not matter
        $this->assertTrue($r['ok']);
        $this->assertTrue($r['recovery']);
        $this->assertSame(MfaService::RECOVERY_CODES - 1, MfaService::recoveryRemaining($id));
        $this->assertFalse(MfaService::verify($id, $codes[3])['ok'], 'single use');
        $this->assertStringContainsString('recovery code', $this->mail->sent[0]['subject']);
    }

    public function testAnotherUsersRecoveryCodeDoesNotWork(): void
    {
        [$a, , $codesA] = $this->enrolled('a@x.test');
        $_SESSION = [];
        [$b] = $this->enrolled('b@x.test');
        $this->assertFalse(MfaService::verify($b, $codesA[0])['ok']);
    }

    public function testDisableNeedsPasswordAndCodeAndClearsEverything(): void
    {
        [$id, $secret] = $this->enrolled();
        $this->assertNotNull(MfaService::disable($id, 'wrong', $this->nextCode($secret)));
        $this->assertTrue(MfaService::isEnabled($id));
        $this->assertNotNull(MfaService::disable($id, 'Secret@123', '000000'));
        $this->assertNull(MfaService::disable($id, 'Secret@123', $this->nextCode($secret)));
        $this->assertFalse(MfaService::isEnabled($id));
        $this->assertNull(DB::value('SELECT mfa_secret FROM users WHERE id=?', [$id]));
        $this->assertSame(0, MfaService::recoveryRemaining($id));
    }

    public function testRegeneratingRecoveryCodesRetiresTheOldOnes(): void
    {
        [$id, $secret, $old] = $this->enrolled();
        $r = MfaService::regenerateRecovery($id, $this->nextCode($secret));
        $this->assertCount(MfaService::RECOVERY_CODES, $r['codes']);
        $this->assertFalse(MfaService::verify($id, $old[0])['ok']);
        $this->assertTrue(MfaService::verify($id, $r['codes'][0])['ok']);
        $this->assertArrayHasKey('error', MfaService::regenerateRecovery($id, '000000'));
    }

    public function testAdminResetClearsMfaLiftsTheLockoutAndNotifiesButNotOnSelf(): void
    {
        [$id] = $this->enrolled('victim@x.test');
        $admin = $this->makeUser('adm@x.test', 'Secret@123', 'admin');
        for ($i = 0; $i < Auth::MAX_FAILS; $i++) { MfaService::verify($id, '000000'); }
        $this->assertTrue(MfaService::throttled($id));
        $this->mail->sent = [];
        $this->assertNull(MfaService::adminReset($id, $admin));
        $this->assertFalse(MfaService::isEnabled($id));
        $this->assertFalse(MfaService::throttled($id));
        $this->assertStringContainsString('reset', $this->mail->sent[0]['subject']);
        $this->assertNotNull(MfaService::adminReset($id, $admin), 'nothing left to reset');
        [$self] = $this->enrolled('self@x.test');
        $this->assertNotNull(MfaService::adminReset($self, $self), 'not on yourself');
        $this->assertTrue(MfaService::isEnabled($self));
    }

    public function testRequiredRolesPolicy(): void
    {
        $_ENV['MFA_REQUIRED_ROLES'] = 'admin, hr';
        $this->assertSame(['admin', 'hr'], MfaService::requiredRoles());
        $admin = $this->makeUser('adm@x.test', 'Secret@123', 'admin');
        $emp = $this->makeUser('emp@x.test');
        $this->assertTrue(MfaService::mustEnrol(['id' => $admin, 'role' => 'admin']));
        $this->assertFalse(MfaService::mustEnrol(['id' => $emp, 'role' => 'employee']));
        $secret = MfaService::beginSetup();
        MfaService::confirmSetup($admin, Totp::code($secret, Totp::step()));
        $this->assertFalse(MfaService::mustEnrol(['id' => $admin, 'role' => 'admin']), 'enrolled admins are fine');
    }

    public function testQrCodeIsAnInlineSvgWithoutAnXmlProlog(): void
    {
        $svg = MfaService::qrSvg('a@x.test', Totp::generateSecret());
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
    }

    public function testNonMfaUsersStillSignInWithJustAPassword(): void
    {
        $id = $this->makeUser('plain@x.test');
        $this->assertNull(Auth::attempt('plain@x.test', 'Secret@123'));
        $this->assertSame($id, $_SESSION['uid']);
        $this->assertNull(Auth::mfaPending());
    }

    public function testPendingStateExpires(): void
    {
        [$id] = $this->enrolled();
        $_SESSION = [];
        Auth::attempt('m@x.test', 'Secret@123');
        $_SESSION['mfa_pending']['at'] = time() - Auth::MFA_WINDOW_SEC - 1;
        $this->assertNull(Auth::mfaPending());
        $this->assertFalse(Auth::completeMfa());
    }
}
