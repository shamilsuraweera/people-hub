<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\{ApiAuth, DB};
use Tests\DbTestCase;

final class ApiAuthTest extends DbTestCase
{
    private function token(int $uid): string
    {
        $t = ApiAuth::generate();
        DB::insert('api_tokens', ['user_id' => $uid, 'name' => 't', 'token_hash' => ApiAuth::hash($t)]);
        return $t;
    }

    public function testValidTokenResolvesUserAndTouchesLastUsed(): void
    {
        $u = $this->makeUser('a' . uniqid() . '@t.com');
        $t = $this->token($u);
        $this->assertSame($u, ApiAuth::userIdFromHeader("Bearer $t"));
        $this->assertNotNull(DB::value('SELECT last_used_at FROM api_tokens WHERE user_id=?', [$u]));
    }

    public function testTokenIsStoredHashedOnly(): void
    {
        $u = $this->makeUser('a' . uniqid() . '@t.com');
        $t = $this->token($u);
        $this->assertNull(DB::value('SELECT 1 FROM api_tokens WHERE token_hash=?', [$t]));
        $this->assertSame(64, strlen((string) DB::value('SELECT token_hash FROM api_tokens WHERE user_id=?', [$u])));
    }

    public function testRejectsMissingMalformedUnknownAndInjectedHeaders(): void
    {
        $this->assertNull(ApiAuth::userIdFromHeader(null));
        $this->assertNull(ApiAuth::userIdFromHeader('Basic abc'));
        $this->assertNull(ApiAuth::userIdFromHeader('Bearer ph_' . str_repeat('0', 48)));
        $this->assertNull(ApiAuth::userIdFromHeader("Bearer ph_' OR '1'='1"));
    }

    public function testDeactivatedUserTokenStopsWorking(): void
    {
        $u = $this->makeUser('a' . uniqid() . '@t.com');
        $t = $this->token($u);
        DB::update('users', ['is_active' => 0], 'id=?', [$u]);
        $this->assertNull(ApiAuth::userIdFromHeader("Bearer $t"));
    }

    public function testRevokedTokenStopsWorking(): void
    {
        $u = $this->makeUser('a' . uniqid() . '@t.com');
        $t = $this->token($u);
        DB::run('DELETE FROM api_tokens WHERE user_id=?', [$u]);
        $this->assertNull(ApiAuth::userIdFromHeader("Bearer $t"));
    }
}
