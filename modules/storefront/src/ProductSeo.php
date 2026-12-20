<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

/**
 * Ürün alanlarından güvenli, deterministik SEO metinleri üretir.
 * Elle girilmiş seo_title / seo_description değerleri önceliklidir.
 */
final class ProductSeo
{
    /** @param array<string, mixed> $product */
    public static function title(array $product): string
    {
        $name = self::clean((string) ($product['name'] ?? ''));
        $brand = self::clean((string) ($product['brand_name'] ?? ''));
        $model = self::clean((string) ($product['model'] ?? ''));
        $parts = [$name !== '' ? $name : 'Robot süpürge yedek parça ve aksesuarları'];

        if ($brand !== '' && !self::contains($name, $brand)) {
            $parts[] = $brand;
        }
        if ($model !== '' && !self::contains(implode(' ', $parts), $model)) {
            $parts[] = $model;
        }

        $suffix = ' | Süpürgeci';
        return self::limit(implode(' ', $parts), 65 - mb_strlen($suffix, 'UTF-8')) . $suffix;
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
        $parts[] = $name !== '' ? $name : 'ürün';
        $text = implode(' ', $parts);
        if ($short !== '' && !self::contains($text, $short)) {
            $text .= '. ' . $short;
        }

        return self::brandDescription($text);
    }

    /**
     * Başlıkta marka adını 65 karakter sınırı içinde garanti eder.
     * Uzun elle girilmiş başlıklarda marka sınırın dışında kalıyorsa sona taşınır.
     */
    public static function brandTitle(string $value): string
    {
        $value = self::clean($value);
        $visible = self::limit($value, 65);
        if (self::contains($visible, 'Süpürgeci')) {
            return $visible;
        }

        $base = preg_replace('/Süpürgeci/iu', '', $value) ?? $value;
        $suffix = ' | Süpürgeci';
        return self::limit($base, 65 - mb_strlen($suffix, 'UTF-8')) . $suffix;
    }

    /**
     * Meta açıklamasında marka adını 160 karakter sınırı içinde garanti eder.
     * HTML kaldırılır; marka yalnızca kırpılacak bölümün sonundaysa tekrar eklenir.
     */
    public static function brandDescription(string $value): string
    {
        $value = self::clean(strip_tags($value));
        $visible = self::limit($value, 160);
        if (self::contains($visible, 'Süpürgeci')) {
            return $visible;
        }

        $base = preg_replace('/Süpürgeci/iu', '', $value) ?? $value;
        $suffix = ' Süpürgeci’de keşfedin.';
        return self::limit($base, 160 - mb_strlen($suffix, 'UTF-8')) . $suffix;
    }

    private static function clean(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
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
        return rtrim(mb_substr($value, 0, max(0, $max - 1), 'UTF-8')) . '…';
    }
}
