<?php
declare(strict_types=1);

namespace Sp\Core\View;

/**
 * Şablon motoru: düz PHP şablonları, tema geçersiz kılma, düzen (layout)
 * ve bölümler. Çıktı her zaman e() ile kaçırılır; ham HTML için raw().
 *
 * Arama sırası "catalog::product/card" için:
 *   themes/<aktif tema>/modules/catalog/product/card.php   (tema geçersiz kılması)
 *   modules/catalog/views/product/card.php                 (modülün kendi şablonu)
 * Ad öneksizse ("home"): themes/<tema>/home.php, sonra themes/default/home.php
 */
final class View
{
    /** @var array<string, string> modül adı => views klasörü */
    private array $namespaces = [];
    /** @var array<string, mixed> tüm şablonlarda görünen değişkenler */
    private array $shared = [];
    /** @var array<string, string> */
    private array $sections = [];
    /** @var list<string> */
    private array $sectionStack = [];
    private ?string $layout = null;
    /** @var array<string, mixed> */
    private array $layoutData = [];

    public function __construct(private string $themesDir, private string $theme = 'default')
    {
    }

    public function addNamespace(string $ns, string $dir): void
    {
        $this->namespaces[$ns] = rtrim($dir, '/');
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    public function setTheme(string $theme): void
    {
        $this->theme = preg_replace('/[^a-z0-9_-]/', '', $theme) ?: 'default';
    }

    public function theme(): string
    {
        return $this->theme;
    }

    public function exists(string $name): bool
    {
        return $this->resolve($name) !== null;
    }

    /** @param array<string, mixed> $data */
    public function render(string $name, array $data = []): string
    {
        $file = $this->resolve($name);
        if ($file === null) {
            throw new \RuntimeException("Şablon bulunamadı: $name");
        }
        $prevLayout = $this->layout;
        $this->layout = null;
        $content = $this->evaluate($file, array_merge($this->shared, $data));
        if ($this->layout !== null) {
            $layout = $this->layout;
            $layoutData = $this->layoutData;
            $this->sections['content'] = $content;
            $content = $this->render($layout, array_merge($data, $layoutData, ['content' => $content]));
        }
        $this->layout = $prevLayout;
        return $content;
    }

    /** Şablon içinden: $this->extend('layout', ['title' => ...]) */
    public function extend(string $layout, array $data = []): void
    {
        $this->layout = $layout;
        $this->layoutData = $data;
    }

    public function start(string $section): void
    {
        $this->sectionStack[] = $section;
        ob_start();
    }

    public function stop(): void
    {
        $name = array_pop($this->sectionStack);
        $this->sections[(string) $name] = (string) ob_get_clean();
    }

    public function section(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /** Alt şablon (kısmi): $this->insert('catalog::product/card', ['p' => $p]) */
    public function insert(string $name, array $data = []): string
    {
        $file = $this->resolve($name);
        return $file ? $this->evaluate($file, array_merge($this->shared, $data)) : '';
    }

    public function resetSections(): void
    {
        $this->sections = [];
    }

    private function resolve(string $name): ?string
    {
        if (str_contains($name, '..')) {
            return null;
        }
        if (str_contains($name, '::')) {
            [$ns, $rel] = explode('::', $name, 2);
            $candidates = [
                "{$this->themesDir}/{$this->theme}/modules/$ns/$rel.php",
                isset($this->namespaces[$ns]) ? "{$this->namespaces[$ns]}/$rel.php" : '',
            ];
        } else {
            $candidates = ["{$this->themesDir}/{$this->theme}/$name.php", "{$this->themesDir}/default/$name.php"];
        }
        foreach ($candidates as $c) {
            if ($c !== '' && is_file($c)) {
                return $c;
            }
        }
        return null;
    }

    /** @param array<string, mixed> $__data */
    private function evaluate(string $__file, array $__data): string
    {
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            include $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
