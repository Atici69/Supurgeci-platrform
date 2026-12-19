<?php
declare(strict_types=1);

namespace Sp\Core\Http;

/** Gelen HTTP isteği (değiştirilemez). */
final class Request
{
    /** @var array<string, string> rota parametreleri */
    public array $params = [];
    /** @var array<string, mixed> istek boyunca taşınan değerler (api anahtarı, kullanıcı…) */
    public array $attributes = [];
    /** @var array<string, mixed>|null */
    private ?array $jsonCache = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files
     * @param array<string, string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $server = [],
        public readonly array $files = [],
        public readonly array $cookies = [],
        public readonly string $body = '',
    ) {
    }

    public static function fromGlobals(string $basePath = ''): self
    {
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if ($basePath !== '' && str_starts_with($uri, $basePath)) {
            $uri = substr($uri, strlen($basePath));
        }
        $path = '/' . trim(rawurldecode($uri), '/');
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST' && isset($_POST['_method']) && in_array(strtoupper((string) $_POST['_method']), ['PUT', 'PATCH', 'DELETE'], true)) {
            $method = strtoupper((string) $_POST['_method']);
        }
        return new self($method, $path, $_GET, $_POST, $_SERVER, $_FILES, $_COOKIE, (string) file_get_contents('php://input'));
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $v = $this->post[$key] ?? $this->query[$key] ?? $this->json()[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    public function str(string $key, string $default = ''): string
    {
        $v = $this->input($key, $default);
        return is_scalar($v) ? (string) $v : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key);
        return is_numeric($v) ? (int) $v : $default;
    }

    public function param(string $key, string $default = ''): string
    {
        return $this->params[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->jsonCache === null) {
            $ct = (string) ($this->server['CONTENT_TYPE'] ?? '');
            $d = str_contains($ct, 'application/json') ? json_decode($this->body, true) : null;
            $this->jsonCache = is_array($d) ? $d : [];
        }
        return $this->jsonCache;
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return (string) ($this->server[$key] ?? ($name === 'Authorization' ? ($this->server['REDIRECT_HTTP_AUTHORIZATION'] ?? '') : ''));
    }

    public function ip(): string
    {
        return (string) ($this->server['HTTP_CF_CONNECTING_IP'] ?? $this->server['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function isSecure(): bool
    {
        // Natro/cPanel önünde Cloudflare ya da vekil sunucu olabilir
        return in_array(strtolower((string) ($this->server['HTTPS'] ?? '')), ['on', '1'], true)
            || ($this->server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            || ($this->server['HTTP_X_FORWARDED_SSL'] ?? '') === 'on'
            || str_contains((string) ($this->server['HTTP_CF_VISITOR'] ?? ''), '"https"');
    }

    public function wantsJson(): bool
    {
        return str_starts_with($this->path, '/api/') || str_contains((string) ($this->server['HTTP_ACCEPT'] ?? ''), 'application/json');
    }
}
