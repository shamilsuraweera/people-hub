<?php
declare(strict_types=1);

namespace Tests;

use App\Core\{Auth, DB};
use PHPUnit\Framework\TestCase;

/** Wraps each test in a transaction that is rolled back. */
abstract class DbTestCase extends TestCase
{
    protected function setUp(): void
    {
        DB::pdo()->beginTransaction();
        $_SESSION = [];
        Auth::reset();
    }

    protected function tearDown(): void
    {
        if (DB::pdo()->inTransaction()) {
            DB::pdo()->rollBack();
        }
    }

    protected function makeUser(string $email, string $password = 'Secret@123', string $role = 'employee'): int
    {
        $roleId = DB::value('SELECT id FROM roles WHERE name=?', [$role])
            ?? DB::insert('roles', ['name' => $role, 'label' => $role]);
        return DB::insert('users', [
            'role_id' => $roleId, 'name' => 'Test ' . $role, 'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
        ]);
    }
}
