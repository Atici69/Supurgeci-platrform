<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Modules\Catalog\CategoryAudit;

/**
 * Otomatik SEO: elle yazılmış SEO başlığı/açıklaması yoksa ürün adı, marka, kategori, tür ve fiyattan
 * arama sonuçlarına uygun başlık (≈60 karakter), açıklama (≈155 karakter) ve anahtar kelimeler üretir.
 * Her başlık ve açıklamada mağaza adı (Süpürgeci) geçer.
 */
final class Seo
{
    public const TITLE_MAX = 60;
    public const DESC_MAX = 158;

    public static function site(): string
    {
        return (string) (setting('site.name', 'Süpürgeci') ?: 'Süpürgeci');
    }

    /** Baştaki "Süpürgeci" ön ekini ve fazla boşlukları atar. */
    public static function cleanName(string $name): string
    {
        $site = self::site();
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        foreach (array_unique([$site, 'Süpürgeci']) as $prefix) {
            $name = (string) preg_replace('/^' . preg_quote($prefix, '/') . '\s+/iu', '', $name);
        }
        return trim($name, " -–|");
    }

    public static function cut(string $s, int $max): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', strip_tags($s)));
        if (mb_strlen($s) <= $max) {
            return $s;
        }
        $cut = mb_substr($s, 0, $max - 1);
        $sp = mb_strrpos($cut, ' ');
        if ($sp !== false && $sp > $max * 0.6) {
            $cut = mb_substr($cut, 0, $sp);
        }
        return rtrim($cut, " ,.;:-–(") . '…';
    }

    private static function tl(float $v): string
    {
        return number_format($v, 2, ',', '.') . ' TL';
    }

    /** @param array<string, mixed> $p ürün (brand_name, category adı isteğe bağlı) */
    public static function productTitle(array $p): string
    {
        if (trim((string) ($p['seo_title'] ?? '')) !== '') {
            return (string) $p['seo_title'];
        }
        $site = self::site();
        $name = self::cleanName((string) $p['name']);
        $brand = trim((string) ($p['brand_name'] ?? ''));
        if ($brand !== '' && mb_strtolower($brand) !== mb_strtolower($site) && !str_contains(mb_strtolower($name), mb_strtolower($brand))) {
            $name = $brand . ' ' . $name;
        }
        return self::cut($name, self::TITLE_MAX - mb_strlen(' | ' . $site)) . ' | ' . $site;
    }

    /** @param array<string, mixed> $p */
    public static function productDescription(array $p, string $category = ''): string
    {
        if (trim((string) ($p['seo_description'] ?? '')) !== '') {
            return (string) $p['seo_description'];
        }
        $site = self::site();
        $name = self::cleanName((string) $p['name']);
        $price = (float) ($p['price'] ?? 0);
        $inStock = ((int) ($p['stock'] ?? 0) > 0) || !((int) ($p['track_stock'] ?? 1));
        $type = class_exists(CategoryAudit::class) ? CategoryAudit::type((string) $p['name']) : '';
        $used = ($p['item_condition'] ?? 'new') !== 'new';
        $parts = [];
        if (in_array($type, ['part', 'batarya'], true)) {
            $parts[] = "$name $site'de" . ($price > 0 ? ' ' . self::tl($price) : '') . '.';
            $parts[] = 'Uymazsa ücretsiz değişim, hızlı kargo, güvenli ödeme.';
        } else {
            $parts[] = "$name " . ($used ? 'ikinci el ' : '') . "$site'de" . ($price > 0 ? ' ' . self::tl($price) : '') . '.';
            $parts[] = ($inStock ? 'Stokta, ' : '') . 'hızlı kargo, güvenli ödeme ve WhatsApp destek.';
        }
        $text = implode(' ', $parts);
        if (mb_strlen($text) > self::DESC_MAX) {
            // ad çok uzunsa adı kısaltıp kalıbı koru
            $tail = mb_substr($text, mb_strlen($name));
            $text = self::cut($name, max(40, self::DESC_MAX - mb_strlen($tail))) . $tail;
        }
        return self::cut($text, self::DESC_MAX + 20);
    }

    /** @param array<string, mixed> $p @return list<string> */
    public static function productKeywords(array $p, string $category = ''): array
    {
        $site = self::site();
        $name = self::cleanName((string) $p['name']);
        $brand = trim((string) ($p['brand_name'] ?? ''));
        $kw = [$name];
        if ($brand !== '' && mb_strtolower($brand) !== mb_strtolower($site)) {
            $kw[] = $brand;
        }
        if (preg_match('/^(.*?)\s+(?:Robot Süpürge|Şarjlı|Dikey|Islak|Kablolu|Kablosuz)?\s*(?:Uyumlu|ile Uyumlu)/u', $name, $m) && trim($m[1]) !== '') {
            $kw[] = trim($m[1]) . ' yedek parça';
        }
        if ($category !== '') {
            $kw[] = $category;
        }
        $kw[] = $site;
        return array_values(array_unique(array_filter(array_map('trim', $kw))));
    }

    public static function listingTitle(string $name, string $manual = ''): string
    {
        if (trim($manual) !== '') {
            return $manual;
        }
        $name = self::cleanName($name);
        $suffix = preg_match('/yedek par|batarya|deterjan|aksesuar/iu', $name) ? ' ve Fiyatları' : ' Modelleri ve Fiyatları';
        return self::cut($name . $suffix, self::TITLE_MAX - mb_strlen(' | ' . self::site())) . ' | ' . self::site();
    }

    public static function listingDescription(string $name, int $count, string $manual = ''): string
    {
        if (trim($manual) !== '') {
            return $manual;
        }
        $site = self::site();
        $name = self::cleanName($name);
        $n = $count > 0 ? "$count ürün, " : '';
        return self::cut("$name modelleri ve en uygun fiyatları $site'de. {$n}hızlı kargo, güvenli ödeme, uymazsa ücretsiz değişim.", self::DESC_MAX);
    }
}
