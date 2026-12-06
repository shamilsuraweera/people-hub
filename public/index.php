<?php
declare(strict_types=1);

use App\Core\{ApiAuth, Auth, Controller, Csrf, Env, Router, Session, SessionRegistry};

require __DIR__ . '/../app/bootstrap.php';

$debug = Env::get('APP_DEBUG') === 'true';
ini_set('display_errors', '0');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    header('Strict-Transport-Security: max-age=31536000'); // browsers ignore this over plain HTTP, so a spoofed header cannot hurt
}
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data:");

final class ErrorPage extends Controller
{
    public function show(int $code, string $msg = ''): void { $this->abort($code, $msg); }
}

try {
    $reqPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '';
    $isApi = str_starts_with($reqPath, '/api/');
    if ($isApi || $reqPath === '/health') {
        $_SESSION = []; // stateless: no session cookie (API: identity comes from the bearer token; /health: uptime probes)
    } else {
        Session::start();
        // A browser whose session was revoked (password change, "sign out other devices", deactivation) is signed out here.
        if (!empty($_SESSION['uid']) && !SessionRegistry::check((int) $_SESSION['uid'], SessionRegistry::currentId())) {
            unset($_SESSION['uid']);
            flash('error', 'You were signed out. Please sign in again.');
        }
    }
    $router = new Router();
    require __DIR__ . '/../app/routes.php';

    $method = $_SERVER['REQUEST_METHOD'];
    $uri = $_SERVER['REQUEST_URI'];
    $match = $router->match($method, $uri);
    $errors = new ErrorPage();

    if (!$match) {
        $errors->show(404, 'The page you requested does not exist.');
    }
    [$handler, $params, $middleware] = $match;

    foreach ($middleware as $mw) {
        if ($mw === 'api' && !ApiAuth::login()) {
            header('WWW-Authenticate: Bearer');
            $errors->show(401, 'Missing or invalid bearer token.');
        }
        if ($mw === 'auth' && !Auth::user()) {
            header('Location: /login');
            exit;
        }
        if (str_starts_with($mw, 'can:') && !Auth::can(substr($mw, 4))) {
            $errors->show(403, 'You do not have permission to view this page.');
        }
    }

    if (($u = Auth::user()) && $u['must_change_password']) {
        $p = parse_url($uri, PHP_URL_PATH);
        if ($isApi) {
            $errors->show(403, 'Password change required. Sign in to the web app to set a new password.');
        }
        if (!in_array($p, ['/account/password', '/logout'], true)) {
            header('Location: /account/password');
            exit;
        }
    }

    // Policy: roles listed in MFA_REQUIRED_ROLES must set up two-factor before using anything else.
    if (($u = Auth::user()) && App\Services\MfaService::mustEnrol($u)) {
        $p = parse_url($uri, PHP_URL_PATH);
        if ($isApi) {
            $errors->show(403, 'Two-factor authentication is required for your role. Set it up in the web app first.');
        }
        if (!str_starts_with((string) $p, '/account/security') && $p !== '/logout') {
            header('Location: /account/security');
            exit;
        }
    }

    if ($method === 'POST' && !$isApi && !Csrf::valid($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        $errors->show(419, 'Your session expired or the form was tampered with. Go back, refresh and try again.');
    }

    [$class, $action] = $handler;
    (new $class())->$action(...$params);
} catch (Throwable $e) {
    $line = sprintf("[%s] %s in %s:%d\n", date('c'), $e->getMessage(), $e->getFile(), $e->getLine());
    @file_put_contents(__DIR__ . '/../storage/logs/app.log', $line, FILE_APPEND);
    http_response_code(500);
    echo $debug ? '<pre>' . htmlspecialchars((string) $e) . '</pre>' : 'Something went wrong. It has been logged.';
}
