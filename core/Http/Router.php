<?php
declare(strict_types=1);

namespace Sp\Core\Http;

/**
 * Yönlendirici.
 *   $r->get('/urun/{slug}', [ProductController::class, 'show'])->name('product');
 *   $r->group('/admin', ['auth', 'perm:catalog.manage'], function (Router $r) { ... });
 * Parametreler: {ad} bir bölüm, {ad:int} sayı, {ad*} kalan yolun tamamı.
 * Ara katmanlar (middleware) adla kaydedilir: 'auth', 'csrf', 'perm:x', 'api'.
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];
    /** @var array<string, Route> */
    private array $named = [];
    private string $prefix = '';
    /** @var list<string> */
    private array $groupMiddleware = [];

    public function get(string $path, callable|array $handler): Route
    {
        return $this->add(['GET', 'HEAD'], $path, $handler);
    }

    public function post(string $path, callable|array $handler): Route
    {
        return $this->add(['POST'], $path, $handler);
    }

    public function put(string $path, callable|array $handler): Route
    {
        return $this->add(['PUT', 'PATCH'], $path, $handler);
    }

    public function delete(string $path, callable|array $handler): Route
    {
        return $this->add(['DELETE'], $path, $handler);
    }

    /** @param list<string> $methods */
    public function add(array $methods, string $path, callable|array $handler): Route
    {
        $full = '/' . trim($this->prefix . '/' . trim($path, '/'), '/');
        $route = new Route($methods, $full, $handler, $this->groupMiddleware);
        $this->routes[] = $route;
        return $route;
    }

    /** @param list<string> $middleware */
    public function group(string $prefix, array $middleware, callable $define): void
    {
        [$p, $m] = [$this->prefix, $this->groupMiddleware];
        $this->prefix = rtrim($p . '/' . trim($prefix, '/'), '/');
        $this->groupMiddleware = array_merge($m, $middleware);
        $define($this);
        [$this->prefix, $this->groupMiddleware] = [$p, $m];
    }

    /**
     * @return array{0: Route|null, 1: array<string, string>, 2: bool} [rota, parametreler, yol var ama yöntem yanlış]
     */
    public function match(string $method, string $path): array
    {
        $methodMismatch = false;
        foreach ($this->routes as $route) {
            $params = $route->match($path);
            if ($params === null) {
                continue;
            }
            if (!in_array($method, $route->methods, true)) {
                $methodMismatch = true;
                continue;
            }
            return [$route, $params, false];
        }
        return [null, [], $methodMismatch];
    }

    /** @param array<string, string|int> $params */
    public function url(string $name, array $params = []): string
    {
        $route = $this->named[$name] ?? null;
        if (!$route) {
            foreach ($this->routes as $r) {
                if ($r->name === $name) {
                    $route = $this->named[$name] = $r;
                    break;
                }
            }
        }
        if (!$route) {
            throw new \RuntimeException("Rota adı bulunamadı: $name");
        }
        $path = preg_replace_callback('/\{(\w+)(?::\w+|\*)?\}/', function ($m) use (&$params) {
            $v = (string) ($params[$m[1]] ?? '');
            unset($params[$m[1]]);
            return str_replace('%2F', '/', rawurlencode($v));
        }, $route->path);
        return $path . ($params ? '?' . http_build_query($params) : '');
    }

    /** @return list<Route> */
    public function all(): array
    {
        return $this->routes;
    }
}
