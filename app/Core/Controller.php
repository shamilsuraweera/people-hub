<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function view(string $view, array $data = [], string $layout = 'layout/main'): void
    {
        // A drawer asks for just the page content, without the shell around it.
        if ($layout === 'layout/main' && ($_SERVER['HTTP_X_DRAWER'] ?? '') === '1') {
            $layout = 'layout/bare';
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/../Views/' . $view . '.php';
        $content = ob_get_clean();
        require __DIR__ . '/../Views/' . $layout . '.php';
    }

    protected function redirect(string $to): never
    {
        header('Location: ' . $to);
        exit;
    }

    protected function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    protected function abort(int $code, string $msg = ''): never
    {
        if (str_starts_with(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/api/')) {
            $this->json(['error' => $msg ?: 'Error', 'status' => $code], $code);
        }
        http_response_code($code);
        $titles = [403 => 'Forbidden', 404 => 'Not found', 419 => 'Session expired'];
        $this->view('errors/error', ['code' => $code, 'title' => $titles[$code] ?? 'Error', 'msg' => $msg], Auth::user() ? 'layout/main' : 'layout/guest');
        exit;
    }

    protected function isAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }
}
