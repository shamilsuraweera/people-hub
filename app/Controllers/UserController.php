<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, DB, SessionRegistry};
use App\Services\UserService;

final class UserController extends Controller
{
    public function resetMfa(string $id): void
    {
        $err = \App\Services\MfaService::adminReset((int) $id, (int) Auth::id());
        flash($err ? 'error' : 'success', $err ?? 'Two-factor authentication was reset. They can set it up again after signing in.');
        $this->redirect('/users');
    }

    public function revokeSessions(string $id): void
    {
        $u = DB::one('SELECT id,name FROM users WHERE id=?', [(int) $id]) ?? $this->abort(404, 'User not found.');
        $n = SessionRegistry::revokeAll((int) $id);
        \App\Core\Audit::log('revoke_sessions', 'user', (int) $id, ['count' => $n, 'by' => Auth::id()]);
        flash('success', $n ? "Signed {$u['name']} out of $n " . ($n === 1 ? 'session.' : 'sessions.') : "{$u['name']} has no active sessions.");
        $this->redirect('/users');
    }

    public function index(): void
    {
        $users = DB::all(
            "SELECT u.id,u.name,u.email,u.is_active,u.last_login_at,u.must_change_password,u.mfa_enabled_at,r.label AS role,
                    CONCAT(e.first_name,' ',e.last_name,' (',e.emp_no,')') AS employee
             FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN employees e ON e.user_id=u.id ORDER BY u.id"
        );
        $matrix = DB::all('SELECT p.code, p.label, GROUP_CONCAT(r.name) AS roles FROM permissions p
                           LEFT JOIN role_permissions rp ON rp.permission_id=p.id LEFT JOIN roles r ON r.id=rp.role_id GROUP BY p.id ORDER BY p.code');
        $temp = $_SESSION['temp_pw'] ?? null;
        unset($_SESSION['temp_pw']);
        $this->view('users/index', ['users' => $users, 'matrix' => $matrix, 'roles' => DB::all('SELECT name FROM roles ORDER BY id'), 'temp' => $temp, 'me' => Auth::id()]);
    }

    public function create(): void
    {
        $this->form(['role_id' => '', 'is_active' => 1], 'create');
    }

    public function store(): void
    {
        $res = UserService::create($_POST);
        if (isset($res['errors'])) {
            $_SESSION['errors'] = $res['errors'];
            $_SESSION['old'] = $_POST;
            $this->redirect('/users/new');
        }
        $_SESSION['temp_pw'] = ['name' => trim((string) $_POST['name']), 'email' => strtolower(trim((string) $_POST['email'])), 'password' => $res['password']];
        flash('success', 'User created. They must change this password at first sign-in.');
        $this->redirect('/users');
    }

    public function edit(string $id): void
    {
        $u = DB::one('SELECT u.*, (SELECT id FROM employees WHERE user_id=u.id) AS employee_id FROM users u WHERE u.id=?', [(int) $id]) ?? $this->abort(404, 'User not found.');
        $this->form($u, 'edit');
    }

    public function update(string $id): void
    {
        $errors = UserService::update((int) $id, (int) Auth::id(), $_POST);
        if ($errors) {
            $_SESSION['errors'] = $errors;
            $_SESSION['old'] = $_POST + ['id' => $id];
            $this->redirect("/users/$id/edit");
        }
        flash('success', 'User updated.');
        $this->redirect('/users');
    }

    public function resetPassword(string $id): void
    {
        $u = DB::one('SELECT id,name,email FROM users WHERE id=?', [(int) $id]) ?? $this->abort(404, 'User not found.');
        $pw = UserService::resetPassword((int) $id);
        $_SESSION['temp_pw'] = ['name' => $u['name'], 'email' => $u['email'], 'password' => $pw];
        flash('success', 'Password reset. The user must change it at next sign-in; their API tokens were revoked.');
        $this->redirect('/users');
    }

    private function form(array $u, string $mode): void
    {
        $old = $_SESSION['old'] ?? null;
        $errors = $_SESSION['errors'] ?? [];
        unset($_SESSION['old'], $_SESSION['errors']);
        $u = $old ? $old + $u : $u;
        $this->view('users/form', [
            'u' => $u, 'mode' => $mode, 'errors' => $errors,
            'roles' => DB::all('SELECT id,label FROM roles ORDER BY id'),
            'employees' => DB::all("SELECT id, CONCAT(first_name,' ',last_name,' (',emp_no,')') AS name FROM employees
                WHERE user_id IS NULL OR user_id=? ORDER BY first_name", [(int) ($u['id'] ?? 0)]),
        ]);
    }
}
