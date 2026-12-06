<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, DB};
use App\Services\UserService;

final class AccountController extends Controller
{
    public function passwordForm(): void
    {
        $must = (bool) DB::value('SELECT must_change_password FROM users WHERE id=?', [Auth::id()]);
        $this->view('account/password', ['must' => $must, 'notify' => (bool) DB::value('SELECT notify_email FROM users WHERE id=?', [Auth::id()])]);
    }

    public function emailPrefs(): void
    {
        DB::update('users', ['notify_email' => empty($_POST['notify_email']) ? 0 : 1], 'id=?', [Auth::id()]);
        flash('success', 'Email preference saved.');
        $this->redirect('/account/password');
    }

    public function changePassword(): void
    {
        $err = UserService::changePassword(
            (int) Auth::id(), (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? '')
        );
        if ($err) {
            flash('error', $err);
            $this->redirect('/account/password');
        }
        session_regenerate_id(true);
        flash('success', 'Password changed.');
        $this->redirect('/');
    }
}
