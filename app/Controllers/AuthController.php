<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, Validator};
use App\Services\{PasswordResetService, UserPrefsService};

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
        if (Auth::mfaPending()) {
            $this->redirect('/login/mfa');
        }
        self::afterLogin();
        $this->redirect('/');
    }

    /** Appearance follows the person: adopt their stored prefs on this browser, or save this browser's prefs on first sign-in. */
    public static function afterLogin(): void
    {
        $uid = (int) Auth::id();
        $stored = UserPrefsService::load($uid);
        if ($stored) {
            \App\Core\Prefs::setCookie(\App\Core\Prefs::encode($stored));
        } elseif ($local = \App\Core\Prefs::fromRequest()) {
            UserPrefsService::save($uid, $local);
        }
    }

    public function showForgot(): void
    {
        $this->view('auth/forgot', ['sent' => false], 'layout/guest');
    }

    public function forgot(): void
    {
        $email = (string) ($_POST['email'] ?? '');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            PasswordResetService::request($email, $_SERVER['REMOTE_ADDR'] ?? '');
        }
        // Same answer whether or not the account exists.
        $this->view('auth/forgot', ['sent' => true], 'layout/guest');
    }

    public function showReset(string $token): void
    {
        $this->view('auth/reset', ['token' => $token, 'valid' => PasswordResetService::valid($token)], 'layout/guest');
    }

    public function reset(string $token): void
    {
        $err = PasswordResetService::reset($token, (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? ''));
        if ($err) {
            flash('error', $err);
            $this->redirect(PasswordResetService::valid($token) ? '/reset/' . $token : '/forgot');
        }
        flash('success', 'Password changed. Sign in with your new password.');
        $this->redirect('/login');
    }

    public function logout(): void
    {
        Auth::logout();
        $this->redirect('/login');
    }
}
