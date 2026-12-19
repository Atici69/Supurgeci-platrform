<?php
declare(strict_types=1);

namespace Sp\Core\Http;

final class Route
{
    public ?string $name = null;
    private ?string $regex = null;

    /**
     * @param list<string> $methods
     * @param list<string> $middleware
     */
    public function __construct(
        public readonly array $methods,
        public readonly string $path,
        public readonly mixed $handler,
        public array $middleware = [],
    ) {
    }

    public function name(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function middleware(string ...$names): self
    {
        $this->middleware = array_merge($this->middleware, $names);
        return $this;
    }

    /** @return array<string, string>|null */
    public function match(string $path): ?array
    {
        $this->regex ??= '#^' . preg_replace_callback('/\{(\w+)(:int|\*)?\}/', static function ($m) {
            return match ($m[2] ?? '') {
                ':int' => '(?P<' . $m[1] . '>\d+)',
                '*' => '(?P<' . $m[1] . '>.+)',
                default => '(?P<' . $m[1] . '>[^/]+)',
            };
        }, $this->escape($this->path)) . '$#u';
        if (!preg_match($this->regex, $path, $m)) {
            return null;
        }
        return array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
    }

    /** Parametre kalıpları dışındaki düzenli ifade karakterlerini kaçırır. */
    private function escape(string $path): string
    {
        $parts = preg_split('/(\{\w+(?::int|\*)?\})/', $path, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $out = '';
        foreach ($parts as $p) {
            $out .= preg_match('/^\{\w+(?::int|\*)?\}$/', $p) ? $p : preg_quote($p, '#');
        }
        return $out;
    }
}
