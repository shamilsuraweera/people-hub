<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, DB, SessionRegistry};
use App\Services\MfaService;

final class MfaController extends Controller
{
    // ---- second step of signing in (public routes: the user is not signed in yet) ----------------------------

    public function showLogin(): void
    {
        Auth::mfaPending() ?: $this->redirect('/login');
        $this->view('auth/mfa', [], 'layout/guest');
    }

    public function login(): void
    {
        $uid = Auth::mfaPending() ?: $this->redirect('/login');
        $r = MfaService::verify($uid, (string) ($_POST['code'] ?? ''));
        if (!$r['ok']) {
            flash('error', $r['error'] ?? 'That code is not right.');
            $this->redirect('/login/mfa');
        }
        Auth::completeMfa() ?: $this->redirect('/login');
        AuthController::afterLogin();
        if (!empty($r['recovery'])) {
            flash('success', 'Recovery code accepted. You have ' . MfaService::recoveryRemaining($uid) . ' left; consider making new ones.');
            $this->redirect('/account/security');
        }
        $this->redirect('/');
    }

    // ---- Account > Security ------------------------------------------------------------------------------------

    public function security(): void
    {
        $u = Auth::user();
        $enabled = MfaService::isEnabled((int) $u['id']);
        $secret = $qr = null;
        if (!$enabled && !empty($_SESSION['mfa_setup'])) {
            $secret = MfaService::beginSetup();
            $qr = $secret ? MfaService::qrSvg($u['email'], $secret) : null;
        }
        $codes = $_SESSION['mfa_codes'] ?? null;
        unset($_SESSION['mfa_codes']); // shown exactly once
        $this->view('account/security', [
            'enabled' => $enabled, 'available' => MfaService::available(), 'secret' => $secret, 'qr' => $qr, 'codes' => $codes,
            'since' => DB::value('SELECT mfa_enabled_at FROM users WHERE id=?', [$u['id']]),
            'remaining' => $enabled ? MfaService::recoveryRemaining((int) $u['id']) : 0,
            'sessions' => SessionRegistry::list((int) $u['id'], SessionRegistry::currentId()),
            'required' => MfaService::mustEnrol($u) || in_array($u['role'], MfaService::requiredRoles(), true),
        ]);
    }

    public function revokeSession(string $id): void
    {
        $ok = SessionRegistry::revoke((int) Auth::id(), (int) $id);
        flash($ok ? 'success' : 'error', $ok ? 'That device was signed out.' : 'That session no longer exists.');
        $this->redirect('/account/security');
    }

    public function revokeOtherSessions(): void
    {
        $n = SessionRegistry::revokeOthers((int) Auth::id(), SessionRegistry::currentId());
        flash('success', $n ? "Signed out of $n other " . ($n === 1 ? 'device.' : 'devices.') : 'No other devices were signed in.');
        $this->redirect('/account/security');
    }

    public function start(): void
    {
        if (!MfaService::available()) {
            flash('error', 'Two-factor authentication needs APP_KEY to be set by an administrator (php bin/make-key.php).');
            $this->redirect('/account/security');
        }
        if (MfaService::isEnabled((int) Auth::id())) {
            $this->redirect('/account/security');
        }
        MfaService::cancelSetup();
        MfaService::beginSetup();
        $this->redirect('/account/security');
    }

    public function cancel(): void
    {
        MfaService::cancelSetup();
        $this->redirect('/account/security');
    }

    public function enable(): void
    {
        $r = MfaService::confirmSetup((int) Auth::id(), (string) ($_POST['code'] ?? ''));
        if (isset($r['error'])) {
            flash('error', $r['error']);
        } else {
            $_SESSION['mfa_codes'] = $r['codes'];
            flash('success', 'Two-factor authentication is on. Save your recovery codes now.');
        }
        $this->redirect('/account/security');
    }

    public function disable(): void
    {
        $err = MfaService::disable((int) Auth::id(), (string) ($_POST['password'] ?? ''), (string) ($_POST['code'] ?? ''));
        flash($err ? 'error' : 'success', $err ?? 'Two-factor authentication is off.');
        $this->redirect('/account/security');
    }

    public function recovery(): void
    {
        $r = MfaService::regenerateRecovery((int) Auth::id(), (string) ($_POST['code'] ?? ''));
        if (isset($r['error'])) {
            flash('error', $r['error']);
        } else {
            $_SESSION['mfa_codes'] = $r['codes'];
            flash('success', 'New recovery codes created. The old ones no longer work.');
        }
        $this->redirect('/account/security');
    }
}
