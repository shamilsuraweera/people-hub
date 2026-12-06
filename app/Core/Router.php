<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int,array{method:string,regex:string,handler:array,mw:array}> */
    private array $routes = [];

    public function add(string $method, string $path, array $handler, array $mw = []): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $path) . '$#';
        $this->routes[] = compact('method', 'regex', 'handler', 'mw');
    }

    public function get(string $p, array $h, array $mw = []): void  { $this->add('GET', $p, $h, $mw); }
    public function post(string $p, array $h, array $mw = []): void { $this->add('POST', $p, $h, $mw); }

    /** Resolve a request. Returns [handler, params, middleware] or null. */
    public function match(string $method, string $uri): ?array
    {
        $path = rtrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/') ?: '/';
        foreach ($this->routes as $r) {
            if ($r['method'] === $method && preg_match($r['regex'], $path, $m)) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return [$r['handler'], $params, $r['mw']];
            }
        }
        return null;
    }
}
