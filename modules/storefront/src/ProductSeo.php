<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

/**
 * Ürün alanlarından güvenli, deterministik SEO metinleri üretir.
 * Elle girilmiş seo_title / seo_description değerleri her zaman önceliklidir.
 */
final class ProductSeo
{
    /** @param array<string, mixed> $product */
    public static function title(array $product): string
    {
        $name = self::clean((string) ($product['name'] ?? ''));
        $brand = self::clean((string) ($product['brand_name'] ?? ''));
        $model = self::clean((string) ($product['model'] ?? ''));
        $parts = [$name];
        if ($brand !== '' && !self::contains($name, $brand)) {
            $parts[] = $brand;
        }
        if ($model !== '' && !self::contains(implode(' ', $parts), $model)) {
            $parts[] = $model;
        }
        $title = trim(implode(' ', $parts));
        if ($title === '') {
            $title = 'Robot süpürge yedek parça ve aksesuarları';
        }
        $suffix = ' | Süpürgeci';
        $title = self::limit($title, 65 - mb_strlen($suffix, 'UTF-8'));
        return $title . $suffix;
    }

    /** @param array<string, mixed> $product */
    public static function description(array $product): string
    {
        $name = self::clean((string) ($product['name'] ?? 'ürün'));
        $brand = self::clean((string) ($product['brand_name'] ?? ''));
        $model = self::clean((string) ($product['model'] ?? ''));
        $short = self::clean(strip_tags((string) ($product['short_description'] ?? '')));
        $parts = [];
        if ($brand !== '' && !self::contains($name, $brand)) {
            $parts[] = $brand;
        }
        if ($model !== '' && !self::contains($name, $model)) {
            $parts[] = $model;
        }
        $parts[] = $name;
        $text = implode(' ', $parts);
        if ($short !== '' && !self::contains($text, $short)) {
            $text .= '. ' . $short;
        }
        $text .= '. Ürün özelliklerini ve uyumluluğunu inceleyin. Süpürgeci’de güvenle keşfedin.';
        return self::limit($text, 160);
    }

    private static function clean(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        return $value;
    }

    private static function contains(string $haystack, string $needle): bool
    {
        return $needle !== '' && mb_stripos($haystack, $needle, 0, 'UTF-8') !== false;
    }

    private static function limit(string $value, int $max): string
    {
        $value = self::clean($value);
        if (mb_strlen($value, 'UTF-8') <= $max) {
            return $value;
        }
        return rtrim(mb_substr($value, 0, $max - 1, 'UTF-8')) . '…';
    }
}
