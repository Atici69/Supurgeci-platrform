<?php
declare(strict_types=1);

namespace Sp\Core\Support;

/** Dosya tabanlı önbellek (paylaşımlı hostingde ek servis gerektirmez). */
final class Cache
{
    public function __construct(private string $dir)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $f = $this->path($key);
        if (!is_file($f)) {
            return $default;
        }
        $data = @unserialize((string) file_get_contents($f), ['allowed_classes' => false]);
        if (!is_array($data) || ($data['e'] !== 0 && $data['e'] < time())) {
            @unlink($f);
            return $default;
        }
        return $data['v'];
    }

    public function set(string $key, mixed $value, int $ttl = 3600): void
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        $tmp = $this->path($key) . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, serialize(['e' => $ttl > 0 ? time() + $ttl : 0, 'v' => $value]), LOCK_EX);
        rename($tmp, $this->path($key));
    }

    public function remember(string $key, int $ttl, callable $fn): mixed
    {
        $v = $this->get($key, $miss = new \stdClass());
        if ($v !== $miss) {
            return $v;
        }
        $v = $fn();
        $this->set($key, $v, $ttl);
        return $v;
    }

    public function forget(string $key): void
    {
        @unlink($this->path($key));
    }

    /** Bir önekle başlayan tüm anahtarları siler (ör. "catalog."). */
    public function flush(string $prefix = ''): void
    {
        foreach (glob($this->dir . '/*.cache') ?: [] as $f) {
            if ($prefix === '' || str_starts_with(basename($f), self::safe($prefix))) {
                @unlink($f);
            }
        }
    }

    private function path(string $key): string
    {
        return $this->dir . '/' . self::safe($key) . '_' . substr(md5($key), 0, 8) . '.cache';
    }

    private static function safe(string $k): string
    {
        return (string) preg_replace('/[^a-z0-9._-]/i', '_', $k);
    }
}
