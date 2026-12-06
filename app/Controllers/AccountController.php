<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, Controller, DB, Nav, SessionRegistry};
use App\Services\{UserPrefsService, UserService};

final class AccountController extends Controller
{
    public function passwordForm(): void
    {
        $must = (bool) DB::value('SELECT must_change_password FROM users WHERE id=?', [Auth::id()]);
        $this->view('account/password', ['must' => $must, 'notify' => (bool) DB::value('SELECT notify_email FROM users WHERE id=?', [Auth::id()])]);
    }

    public function appearance(): void
    {
        $this->view('account/appearance', ['prefs' => \App\Core\Prefs::fromRequest(), 'options' => \App\Core\Prefs::options()]);
    }

    public function saveAppearance(): void
    {
        $input = [];
        if (!isset($_POST['reset'])) {
            foreach (array_keys(\App\Core\Prefs::options()) as $k) {
                $input[$k] = (string) ($_POST[$k] ?? '');
            }
        }
        $stored = UserPrefsService::save((int) Auth::id(), $input);
        \App\Core\Prefs::setCookie(\App\Core\Prefs::encode($stored));
        if ($this->isAjax()) {
            $this->json(['ok' => true, 'prefs' => $stored]);
        }
        flash('success', isset($_POST['reset']) ? 'Appearance reset to the defaults.' : 'Appearance saved.');
        $this->redirect('/account/appearance');
    }

    public function togglePin(): void
    {
        $u = Auth::user();
        $sections = Nav::visible($u['employee_id'] ? (int) $u['employee_id'] : null, '', 'can');
        $r = UserPrefsService::togglePin((int) $u['id'], (string) ($_POST['href'] ?? ''), Nav::hrefs($sections));
        if ($this->isAjax()) {
            $this->json($r, isset($r['error']) ? 422 : 200);
        }
        if (isset($r['error'])) {
            flash('error', $r['error']);
        }
        // Back to where the click came from, but only to a same-site path (never "//host", which browsers treat as external).
        $back = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) ?: '/';
        $this->redirect(preg_match('#^/(?!/)[\w\-/.]*$#', $back) ? $back : '/');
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
        SessionRegistry::regenerate();
        $ended = SessionRegistry::revokeOthers((int) Auth::id(), SessionRegistry::currentId());
        flash('success', $ended ? "Password changed. {$ended} other " . ($ended === 1 ? 'session was' : 'sessions were') . ' signed out.' : 'Password changed.');
        $this->redirect('/');
    }
}
