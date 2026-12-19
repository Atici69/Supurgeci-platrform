<?php
declare(strict_types=1);

namespace Sp\Core;

/**
 * Yapılandırma. config/config.php bir dizi döndürür; nokta ile iç içe
 * anahtar okunur: $config->get('db.host').
 * Gizli değerler ortam değişkeniyle de verilebilir (SP_DB_PASS gibi).
 */
final class Config
{
    /** @param array<string, mixed> $items */
    public function __construct(private array $items = [])
    {
    }

    public static function load(?string $file = null): self
    {
        $file ??= getenv('SP_CONFIG') ?: SP_ROOT . '/config/config.php';
        $items = is_file($file) ? (array) require $file : [];
        foreach (['DB_HOST' => 'db.host', 'DB_NAME' => 'db.name', 'DB_USER' => 'db.user', 'DB_PASS' => 'db.pass', 'APP_KEY' => 'app.key'] as $env => $key) {
            $v = getenv('SP_' . $env);
            if ($v !== false && $v !== '') {
                self::setPath($items, $key, $v);
            }
        }
        return new self($items);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $cur = $this->items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return $default;
            }
            $cur = $cur[$part];
        }
        return $cur;
    }

    public function set(string $key, mixed $value): void
    {
        self::setPath($this->items, $key, $value);
    }

    public function exists(): bool
    {
        return $this->items !== [];
    }

    /** @param array<string, mixed> $items */
    private static function setPath(array &$items, string $key, mixed $value): void
    {
        $ref = &$items;
        foreach (explode('.', $key) as $part) {
            if (!isset($ref[$part]) || !is_array($ref[$part])) {
                $ref[$part] = [];
            }
            $ref = &$ref[$part];
        }
        $ref = $value;
    }
}
