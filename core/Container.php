<?php
declare(strict_types=1);

namespace Sp\Core;

use Closure;
use RuntimeException;

/**
 * Basit servis kapsayıcısı. Servisler adla kaydedilir, ilk istekte
 * üretilir ve paylaşılır (singleton). Modüller kendi servislerini
 * register() içinde ekler.
 */
final class Container
{
    /** @var array<string, Closure> */
    private array $factories = [];
    /** @var array<string, mixed> */
    private array $instances = [];

    public function set(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function instance(string $id, mixed $value): void
    {
        $this->instances[$id] = $value;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->factories[$id]);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (!isset($this->factories[$id])) {
            throw new RuntimeException("Servis bulunamadı: $id");
        }
        return $this->instances[$id] = ($this->factories[$id])($this);
    }
}
