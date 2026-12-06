<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{ApiAuth, Audit, Auth, Controller, DB};

final class TokenController extends Controller
{
    public function index(): void
    {
        $new = $_SESSION['new_token'] ?? null;
        unset($_SESSION['new_token']);
        $this->view('tokens/index', ['tokens' => DB::all('SELECT id,name,last_used_at,created_at FROM api_tokens WHERE user_id=? ORDER BY id DESC', [Auth::id()]), 'new' => $new]);
    }

    public function create(): void
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            flash('error', 'Give the token a name (max 80 characters).');
            $this->redirect('/tokens');
        }
        $token = ApiAuth::generate();
        $id = DB::insert('api_tokens', ['user_id' => Auth::id(), 'name' => $name, 'token_hash' => ApiAuth::hash($token)]);
        Audit::log('create', 'api_token', $id);
        $_SESSION['new_token'] = $token;
        $this->redirect('/tokens');
    }

    public function revoke(string $id): void
    {
        DB::run('DELETE FROM api_tokens WHERE id=? AND user_id=?', [(int) $id, Auth::id()]);
        Audit::log('revoke', 'api_token', (int) $id);
        flash('success', 'Token revoked.');
        $this->redirect('/tokens');
    }
}
