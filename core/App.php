<?php
declare(strict_types=1);

namespace Sp\Core;

use Sp\Core\Api\ApiAuth;
use Sp\Core\Api\RateLimiter;
use Sp\Core\Api\Webhooks;
use Sp\Core\Auth\Auth;
use Sp\Core\Database\Database;
use Sp\Core\Database\Migrator;
use Sp\Core\Events\EventDispatcher;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Http\Session;
use Sp\Core\Log\Logger;
use Sp\Core\Module\ModuleManager;
use Sp\Core\Queue\Queue;
use Sp\Core\Queue\Scheduler;
use Sp\Core\Support\Cache;
use Sp\Core\Support\Settings;
use Sp\Core\View\View;
use Throwable;

/**
 * Uygulama çekirdeği. Servisleri kurar, modülleri yükler, isteği
 * ara katmanlardan geçirip rotaya iletir ve hataları yönetir.
 */
final class App
{
    private static ?App $instance = null;
    public readonly Container $container;
    private bool $booted = false;
    /** @var array<string, callable(Request, callable): Response> */
    private array $middleware = [];

    public function __construct(public readonly Config $config, ?Session $session = null)
    {
        $this->container = new Container();
        $c = $this->container;
        $c->instance(App::class, $this);
        $c->instance('config', $config);
        $c->instance('session', $session ?? new Session(PHP_SAPI !== 'cli'));
        $c->set('db', fn() => new Database((array) $config->get('db', [])));
        $c->set('events', fn() => new EventDispatcher());
        $c->set('router', fn() => new Router());
        $c->set('migrator', fn(Container $c) => new Migrator($c->get('db')));
        $c->set('modules', fn(Container $c) => new ModuleManager($this->path('modules'), $c->get('db'), $c->get('migrator')));
        $c->set('settings', fn(Container $c) => new Settings($c->get('db'), (string) $config->get('app.key', '')));
        $c->set('auth', fn(Container $c) => new Auth($c->get('db'), $c->get('session')));
        $c->set('logger', fn() => new Logger($this->path('storage/logs')));
        $c->set('cache', fn() => new Cache((string) ($config->get('paths.cache') ?: $this->path('storage/cache'))));
        $c->set('http', fn() => new \Sp\Core\Http\Client());
        $c->set('mailer', fn(Container $c) => new \Sp\Core\Mail\Mailer($c->get('settings'), $c->get('logger')));
        $c->set('queue', fn(Container $c) => new Queue($c->get('db')));
        $c->set('scheduler', fn(Container $c) => new Scheduler($c->get('db')));
        $c->set('view', fn() => new View($this->path('themes'), 'default'));
        $c->set('api.auth', fn(Container $c) => new ApiAuth($c->get('db')));
        $c->set('ratelimit', fn(Container $c) => new RateLimiter($c->get('db')));
        $c->set('webhooks', fn(Container $c) => new Webhooks($c->get('db'), $c->get('queue')));
        self::$instance = $this;
    }

    public static function get(): self
    {
        return self::$instance ?? throw new \RuntimeException('Uygulama başlatılmadı.');
    }

    public function path(string $rel = ''): string
    {
        return SP_ROOT . ($rel === '' ? '' : '/' . ltrim($rel, '/'));
    }

    public function db(): Database { return $this->container->get('db'); }
    public function events(): EventDispatcher { return $this->container->get('events'); }
    public function router(): Router { return $this->container->get('router'); }
    public function modules(): ModuleManager { return $this->container->get('modules'); }
    public function settings(): Settings { return $this->container->get('settings'); }
    public function auth(): Auth { return $this->container->get('auth'); }
    public function session(): Session { return $this->container->get('session'); }
    public function view(): View { return $this->container->get('view'); }
    public function logger(): Logger { return $this->container->get('logger'); }
    public function cache(): Cache { return $this->container->get('cache'); }
    public function queue(): Queue { return $this->container->get('queue'); }
    public function scheduler(): Scheduler { return $this->container->get('scheduler'); }
    public function mailer(): \Sp\Core\Mail\Mailer { return $this->container->get('mailer'); }
    public function http(): \Sp\Core\Http\Client { return $this->container->get('http'); }

    public function installed(): bool
    {
        return $this->config->exists() && $this->db()->tableExists('modules');
    }

    /** Çekirdek migration'ları + modüller + rotalar. */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;
        $this->registerCoreMiddleware();
        $view = $this->view();
        $view->share('app', $this);
        if ($this->installed()) {
            $view->setTheme($this->settings()->get('theme', 'supurgeci'));
            $this->modules()->boot($this);
            foreach ($this->modules()->loaded() as $m) {
                if (is_dir($m->path . '/views')) {
                    $view->addNamespace($m->slug(), $m->path . '/views');
                }
            }
            foreach ($this->modules()->loaded() as $m) {
                $m->routes($this->router(), $this);
            }
            foreach ($this->modules()->loaded() as $m) {
                $m->boot($this);
            }
            $this->container->get('webhooks')->listen($this->events());
            $this->queue()->handle('webhook.deliver', fn(array $p, array $s) => $this->container->get('webhooks')->deliver($p));
        }
        $this->events()->dispatch('app.booted', []);
    }

    /** Çekirdek tablolarını oluşturur (kurulum ve güncellemede). @return list<string> */
    public function migrateCore(): array
    {
        return $this->container->get('migrator')->migrate('core', $this->path('database/migrations'));
    }

    public function handle(Request $request): Response
    {
        $this->boot();
        // SSL: adres https ile tanımlıysa http istekleri kalıcı olarak https'e yönlendirilir (yönlendirme adresi ayardaki alan adından kurulur)
        $base = (string) $this->config->get('app.url');
        if (!$request->isSecure() && str_starts_with($base, 'https://') && in_array($request->method, ['GET', 'HEAD'], true)
            && PHP_SAPI !== 'cli' && setting('security.force_https', '1') !== '0') {
            $qs = (string) ($request->server['QUERY_STRING'] ?? '');
            return new Response('', 301, ['Location' => rtrim($base, '/') . $request->path . ($qs !== '' ? '?' . $qs : '')]);
        }
        try {
            [$route, $params, $wrongMethod] = $this->router()->match($request->method, $request->path);
            // Ödeme sağlayıcılarının siteler arası POST dönüşlerinde oturum açılmaz: tarayıcı oturum çerezini
            // göndermediği için yeni bir oturum çerezi yazılıp müşterinin oturumu ezilmesin ('nosession').
            if (!$route || !in_array('nosession', $route->middleware, true)) {
                $this->session()->start($request->isSecure());
            }
            if (!$route) {
                $redirect = $this->events()->filter('http.not_found', null, ['request' => $request]);
                if ($redirect instanceof Response) {
                    return $redirect;
                }
                throw new HttpException($wrongMethod ? 405 : 404);
            }
            $request->params = $params;
            $this->events()->dispatch('http.request', ['request' => $request, 'route' => $route]);
            $middleware = $route->middleware;
            $isApi = (bool) array_filter($middleware, fn($m) => $m === 'api' || str_starts_with($m, 'api:'));
            if (!$isApi && !in_array('nocsrf', $middleware, true)) {
                array_unshift($middleware, 'csrf');
            }
            $handler = fn(Request $r): Response => $this->callHandler($route->handler, $r);
            foreach (array_reverse($middleware) as $name) {
                $handler = $this->wrap($name, $handler);
            }
            $response = $handler($request);
            return $this->securityHeaders($response, $request);
        } catch (HttpException $e) {
            return $this->securityHeaders($this->errorResponse($request, $e->status, $e->getMessage()), $request);
        } catch (Throwable $e) {
            $this->logger()->error($e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine(), 'path' => $request->path]);
            $msg = $this->config->get('app.debug') ? $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() : '';
            return $this->securityHeaders($this->errorResponse($request, 500, $msg), $request);
        }
    }

    /** @param callable(Request, callable(Request): Response): Response $fn */
    public function middleware(string $name, callable $fn): void
    {
        $this->middleware[$name] = $fn;
    }

    private function wrap(string $spec, callable $next): callable
    {
        [$name, $arg] = array_pad(explode(':', $spec, 2), 2, '');
        $mw = $this->middleware[$name] ?? throw new \RuntimeException("Ara katman bulunamadı: $name");
        return fn(Request $r): Response => $mw($r, $next, $arg);
    }

    private function callHandler(mixed $handler, Request $request): Response
    {
        if (is_array($handler) && is_string($handler[0])) {
            $handler = [new $handler[0]($this), $handler[1]];
        }
        $result = $handler($request, $this);
        if ($result instanceof Response) {
            return $result;
        }
        return is_array($result) ? Response::json($result) : Response::html((string) $result);
    }

    private function registerCoreMiddleware(): void
    {
        $this->middleware('nocsrf', fn(Request $r, callable $next) => $next($r));
        $this->middleware('nosession', fn(Request $r, callable $next) => $next($r));
        $this->middleware('csrf', function (Request $r, callable $next) {
            if (in_array($r->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
                && !$this->session()->validCsrf($r->post['_csrf'] ?? $r->header('X-CSRF-Token'))) {
                throw new HttpException(419, 'Oturum süresi doldu. Sayfayı yenileyip tekrar deneyin.');
            }
            return $next($r);
        });
        $this->middleware('auth', function (Request $r, callable $next) {
            if (!$this->auth()->check()) {
                if ($r->wantsJson()) {
                    throw new HttpException(401);
                }
                return Response::redirect(url('/yonetim/giris?donus=' . rawurlencode($r->path)));
            }
            return $next($r);
        });
        $this->middleware('perm', function (Request $r, callable $next, string $perm) {
            if (!$this->auth()->can($perm)) {
                throw new HttpException(403, 'Bu işlem için yetkiniz yok.');
            }
            return $next($r);
        });
        $this->middleware('api', function (Request $r, callable $next, string $scope) {
            $key = $this->container->get('api.auth')->authenticate($r->header('Authorization'));
            if (!$key) {
                return Response::json(['error' => ['code' => 'unauthorized', 'message' => 'Geçerli bir API anahtarı gerekli.']], 401)
                    ->withHeader('WWW-Authenticate', 'Bearer');
            }
            if ($scope !== '' && !$this->container->get('api.auth')->allows($key, $scope)) {
                return Response::json(['error' => ['code' => 'forbidden', 'message' => "Bu anahtarın '$scope' yetkisi yok."]], 403);
            }
            $r->attributes['api_key'] = $key;
            $limit = (int) ($key['rate_limit'] ?: 120);
            [$ok, $remaining, $reset] = $this->container->get('ratelimit')->hit('api:' . $key['id'], $limit, 60);
            if (!$ok) {
                return Response::json(['error' => ['code' => 'rate_limited', 'message' => 'Çok fazla istek.']], 429)
                    ->withHeader('Retry-After', (string) $reset);
            }
            return $next($r)->withHeader('X-RateLimit-Limit', (string) $limit)->withHeader('X-RateLimit-Remaining', (string) $remaining);
        });
        $this->middleware('throttle', function (Request $r, callable $next, string $arg) {
            [$max, $sec] = array_map('intval', explode(',', $arg . ',60'));
            [$ok, , $reset] = $this->container->get('ratelimit')->hit('ip:' . $r->ip() . ':' . $r->path, max(1, $max), max(1, $sec));
            if (!$ok) {
                throw new HttpException(429, "Çok fazla deneme. $reset saniye sonra tekrar deneyin.");
            }
            return $next($r);
        });
    }

    private function errorResponse(Request $r, int $status, string $message): Response
    {
        $titles = [401 => 'Giriş gerekli', 403 => 'Erişim engellendi', 404 => 'Sayfa bulunamadı', 405 => 'Yöntem desteklenmiyor',
            419 => 'Oturum süresi doldu', 429 => 'Çok fazla istek', 500 => 'Bir hata oluştu'];
        $title = $titles[$status] ?? 'Hata';
        if ($r->wantsJson()) {
            return Response::json(['error' => ['code' => $status, 'message' => $message ?: $title]], $status);
        }
        try {
            if ($this->installed() && $this->container->has('storefront') && $this->view()->exists('error')) {
                $this->view()->resetSections();
                return Response::html($this->view()->render('error', ['status' => $status, 'title' => $title, 'message' => $message]), $status);
            }
        } catch (Throwable) {
        }
        return Response::html('<!doctype html><meta charset="utf-8"><title>' . e($title) . '</title><h1>' . e($title) . '</h1><p>' . e($message) . '</p>', $status);
    }

    private function securityHeaders(Response $res, Request $r): Response
    {
        $res->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];
        if ($r->isSecure()) {
            $res->headers += ['Strict-Transport-Security' => 'max-age=31536000'];
        }
        if (str_starts_with($r->path, '/yonetim')) {
            $res->headers += ['Cache-Control' => 'no-store'];
        }
        return $res;
    }
}
