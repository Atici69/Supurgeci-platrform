<?php
declare(strict_types=1);

namespace Sp\Core\Module;

/**
 * module.json içeriği:
 * {
 *   "slug": "catalog",
 *   "name": "Katalog",
 *   "version": "1.0.0",
 *   "description": "Ürün, kategori, marka, varyant",
 *   "requires": { "core": ">=0.1.0", "modules": { "media": ">=1.0.0" } },
 *   "permissions": { "catalog.view": "Kataloğu görüntüle", "catalog.manage": "Kataloğu yönet" },
 *   "required": false            // true: kapatılamaz (çekirdek modül)
 * }
 */
final class Manifest
{
    /**
     * @param array<string, string> $modules bağımlılık => sürüm kısıtı
     * @param array<string, string> $permissions
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $version,
        public readonly string $description,
        public readonly string $coreConstraint,
        public readonly array $modules,
        public readonly array $permissions,
        public readonly bool $required,
        public readonly string $class,
    ) {
    }

    public static function fromFile(string $file): self
    {
        $d = json_decode((string) file_get_contents($file), true);
        if (!is_array($d) || empty($d['slug']) || empty($d['version'])) {
            throw new \RuntimeException("Geçersiz modül manifesti: $file");
        }
        $slug = (string) $d['slug'];
        if (!preg_match('/^[a-z][a-z0-9-]{1,40}$/', $slug) || $slug !== basename(dirname($file))) {
            throw new \RuntimeException("Modül kısa adı klasör adıyla aynı olmalı: $file");
        }
        $studly = str_replace(' ', '', ucwords(str_replace('-', ' ', $slug)));
        return new self(
            $slug,
            (string) ($d['name'] ?? $slug),
            (string) $d['version'],
            (string) ($d['description'] ?? ''),
            (string) ($d['requires']['core'] ?? '*'),
            (array) ($d['requires']['modules'] ?? []),
            (array) ($d['permissions'] ?? []),
            (bool) ($d['required'] ?? false),
            'Sp\\Modules\\' . $studly . '\\Module',
        );
    }

    /** ">=1.2.0", "^1.0", "*" kısıtlarını destekler. */
    public static function satisfies(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        foreach (preg_split('/\s*,\s*/', $constraint) ?: [] as $c) {
            if (str_starts_with($c, '^')) {
                $base = substr($c, 1);
                $major = (int) explode('.', $base)[0];
                if (version_compare($version, $base, '<') || (int) explode('.', $version)[0] !== $major) {
                    return false;
                }
                continue;
            }
            if (!preg_match('/^(>=|<=|>|<|=|==)?\s*(.+)$/', $c, $m)) {
                return false;
            }
            if (!version_compare($version, $m[2], ($m[1] ?: '=='))) {
                return false;
            }
        }
        return true;
    }
}
