<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\{Audit, DB, PasswordPolicy, SessionRegistry, Validator};

final class UserService
{
    /**
     * @param array{name:string,email:string,role_id:int|string,employee_id?:int|string|null,password?:string|null} $d
     * @return array{id?:int,password?:string,errors?:array<string,string>}
     */
    public static function create(array $d): array
    {
        $d['email'] = strtolower(trim((string) ($d['email'] ?? '')));
        $errors = Validator::check($d, ['name' => 'required|max:120', 'email' => 'required|email|max:160', 'role_id' => 'required|int']);
        if (!isset($errors['role_id']) && !DB::value('SELECT 1 FROM roles WHERE id=?', [(int) $d['role_id']])) {
            $errors['role_id'] = 'Unknown role.';
        }
        if (!isset($errors['email']) && DB::value('SELECT 1 FROM users WHERE email=?', [$d['email']])) {
            $errors['email'] = 'A user with this email already exists.';
        }
        $empId = (int) ($d['employee_id'] ?? 0);
        if ($empId && ($e = self::employeeLinkError($empId, null))) {
            $errors['employee_id'] = $e;
        }
        $password = trim((string) ($d['password'] ?? ''));
        $temporary = $password === '';
        if (!$temporary && ($pe = PasswordPolicy::check($password, $d['email']))) {
            $errors['password'] = $pe;
        }
        if ($errors) {
            return ['errors' => $errors];
        }
        $password = $temporary ? PasswordPolicy::generate() : $password;
        $id = DB::transaction(function () use ($d, $password, $empId) {
            $id = DB::insert('users', [
                'role_id' => (int) $d['role_id'], 'name' => trim($d['name']), 'email' => $d['email'],
                'password_hash' => password_hash($password, PASSWORD_ARGON2ID),
                'must_change_password' => 1, // the admin knows the first password, so the user must replace it
            ]);
            if ($empId) {
                DB::update('employees', ['user_id' => $id], 'id=?', [$empId]);
            }
            Audit::log('create', 'user', $id, ['role_id' => (int) $d['role_id'], 'employee_id' => $empId ?: null]);
            return $id;
        });
        return ['id' => $id, 'password' => $password];
    }

    /** @return array<string,string> field => error */
    public static function update(int $id, int $actorId, array $d): array
    {
        $user = DB::one('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$id]);
        if (!$user) {
            return ['_' => 'User not found.'];
        }
        $d['email'] = strtolower(trim((string) ($d['email'] ?? '')));
        $errors = Validator::check($d, ['name' => 'required|max:120', 'email' => 'required|email|max:160', 'role_id' => 'required|int']);
        $newRole = DB::one('SELECT id, name FROM roles WHERE id=?', [(int) ($d['role_id'] ?? 0)]);
        if (!isset($errors['role_id']) && !$newRole) {
            $errors['role_id'] = 'Unknown role.';
        }
        if (!isset($errors['email']) && DB::value('SELECT 1 FROM users WHERE email=? AND id<>?', [$d['email'], $id])) {
            $errors['email'] = 'A user with this email already exists.';
        }
        $active = !empty($d['is_active']) ? 1 : 0;
        $empId = (int) ($d['employee_id'] ?? 0);
        if ($empId && ($e = self::employeeLinkError($empId, $id))) {
            $errors['employee_id'] = $e;
        }
        if ($newRole && $id === $actorId && ($newRole['id'] !== (int) $user['role_id'] || !$active)) {
            $errors['_'] = 'You cannot change your own role or deactivate yourself.';
        }
        if ($newRole && $user['role'] === 'admin' && $user['is_active'] && ($newRole['name'] !== 'admin' || !$active) && self::activeAdmins() <= 1) {
            $errors['_'] ??= 'This is the last active administrator.';
        }
        if ($errors) {
            return $errors;
        }
        DB::transaction(function () use ($id, $d, $active, $empId) {
            DB::update('users', ['name' => trim($d['name']), 'email' => $d['email'], 'role_id' => (int) $d['role_id'], 'is_active' => $active], 'id=?', [$id]);
            DB::run('UPDATE employees SET user_id=NULL WHERE user_id=? AND id<>?', [$id, $empId]);
            if ($empId) {
                DB::update('employees', ['user_id' => $id], 'id=?', [$empId]);
            }
            if (!$active) {
                SessionRegistry::revokeAll($id);
            }
            Audit::log('update', 'user', $id, ['role_id' => (int) $d['role_id'], 'active' => $active, 'employee_id' => $empId ?: null]);
        });
        return [];
    }

    /** Set a new temporary password; the user must change it at next login. */
    public static function resetPassword(int $id): ?string
    {
        if (!DB::value('SELECT 1 FROM users WHERE id=?', [$id])) {
            return null;
        }
        $pw = PasswordPolicy::generate();
        DB::update('users', ['password_hash' => password_hash($pw, PASSWORD_ARGON2ID), 'must_change_password' => 1], 'id=?', [$id]);
        DB::run('DELETE FROM login_attempts WHERE email=(SELECT email FROM users WHERE id=?)', [$id]); // lift any lockout
        DB::run('DELETE FROM api_tokens WHERE user_id=?', [$id]); // old tokens are no longer trusted
        SessionRegistry::revokeAll($id); // and nobody stays signed in on the old password
        Audit::log('reset_password', 'user', $id);
        return $pw;
    }

    /** @return string|null error */
    public static function changePassword(int $id, string $current, string $new, string $confirm): ?string
    {
        $u = DB::one('SELECT * FROM users WHERE id=?', [$id]);
        if (!$u || !password_verify($current, $u['password_hash'])) {
            return 'Your current password is incorrect.';
        }
        if ($new !== $confirm) {
            return 'The new passwords do not match.';
        }
        if ($new === $current) {
            return 'Choose a password different from the current one.';
        }
        if ($err = PasswordPolicy::check($new, $u['email'])) {
            return $err;
        }
        DB::update('users', [
            'password_hash' => password_hash($new, PASSWORD_ARGON2ID), 'must_change_password' => 0, 'password_changed_at' => date('Y-m-d H:i:s'),
        ], 'id=?', [$id]);
        Audit::log('change_password', 'user', $id);
        Mailer::toUser($id, 'Your PeopleHub password was changed', "Your password was just changed and your other signed-in devices were signed out. If this was not you, contact your administrator immediately.\n", true);
        return null;
    }

    public static function activeAdmins(): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='admin' AND u.is_active=1");
    }

    private static function employeeLinkError(int $employeeId, ?int $userId): ?string
    {
        $e = DB::one('SELECT user_id FROM employees WHERE id=?', [$employeeId]);
        if (!$e) {
            return 'Unknown employee.';
        }
        return $e['user_id'] !== null && (int) $e['user_id'] !== (int) $userId ? 'That employee already has a login.' : null;
    }
}
