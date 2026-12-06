<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, Validator};

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::user()) {
            $this->redirect('/');
        }
        $this->view('auth/login', [], 'layout/guest');
    }

    public function login(): void
    {
        $email = (string) ($_POST['email'] ?? '');
        $errors = Validator::check($_POST, ['email' => 'required|email', 'password' => 'required']);
        if ($errors) {
            flash('error', 'Enter a valid email and password.');
            $this->redirect('/login');
        }
        $err = Auth::attempt($email, (string) $_POST['password']);
        if ($err) {
            flash('error', $err);
            $this->redirect('/login');
        }
        $this->redirect('/');
    }

    public function logout(): void
    {
        Auth::logout();
        $this->redirect('/login');
    }
}
