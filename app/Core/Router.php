<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable|array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable|array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    private function add(string $method, string $path, callable|array $handler): void
    {
        $pattern = '#^' . preg_replace('/\{([a-zA-Z][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $path) . '/?$#';
        $this->routes[] = compact('method', 'pattern', 'handler');
    }

    public function dispatch(string $method, string $uri): void
    {
        if ($method === 'POST') {
            $limit = ini_parse_quantity((string) ini_get('post_max_size'));
            if ($limit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) {
                Security::audit('request_too_large');
                Security::errorPage(413, 'Upload too large', 'Select a smaller file and try again.');
                return;
            }
            Security::requireCsrf();
        }
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method || !preg_match($route['pattern'], $path, $matches)) {
                continue;
            }

            $parameters = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $parameters[] = $value;
                }
            }

            $handler = $route['handler'];
            if (is_array($handler) && is_string($handler[0])) {
                $controllerClass = $handler[0];
                $handler = [new $controllerClass(), $handler[1]];
            }
            $handler(...$parameters);
            return;
        }

        http_response_code(404);
        echo '<h1>404 — Page not found</h1><p><a href="/dashboard">Back to the app</a></p>';
    }
}
