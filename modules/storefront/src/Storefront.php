<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\App;
use Sp\Modules\Catalog\Catalog;

/**
 * Vitrin verileri: menü, slider, ana sayfa bölümleri, sayfalar.
 * Şablonlarda $store olarak kullanılır.
 */
final class Storefront
{
    /**
     * ETBİS logo kodundan yalnızca güvenli parçaları alır: gov.tr üzerindeki bağlantı ve görsel (data:image ya da https).
     * Kodun geri kalanı (betik vb.) sayfaya basılmaz.
     * @return array{url: string, img: string}|null
     */
    public static function etbis(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $url = '';
        if (preg_match('~href\s*=\s*["\']([^"\']+)["\']~i', $code, $m)) {
            $url = html_entity_decode($m[1], ENT_QUOTES);
        } elseif (preg_match('~^https://\S+$~', $code)) {
            $url = $code;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!str_starts_with($url, 'https://') || !($host === 'gov.tr' || str_ends_with($host, '.gov.tr'))) {
            return null;
        }
        $img = '';
        if (preg_match('~src\s*=\s*["\'](data:image/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+|https://[^"\']+)["\']~i', $code, $m)) {
            $img = preg_replace('/\s+/', '', $m[1]) ?? '';
            if (str_starts_with($img, 'https://')) {
                $ih = strtolower((string) parse_url($img, PHP_URL_HOST));
                if (!($ih === 'gov.tr' || str_ends_with($ih, '.gov.tr'))) {
                    $img = '';
                }
            }
        }
        return ['url' => $url, 'img' => $img];
    }

    public function __construct(private App $app)
    {
    }

    public function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    public function img(?string $path, string $size = 'medium'): string
    {
        return $this->app->container->get('media')->url($path, $size);
    }

    /** Ürün görseli: filigran açıksa filigranlı kopya. Slider, banner ve logolar img() ile filigransız kalır. */
    public function productImg(?string $path, string $size = 'medium'): string
    {
        return $this->app->container->get('media')->productUrl($path, $size);
    }

    /** @return list<string> */
    public function announcements(): array
    {
        $raw = setting('store.announcements', "Uymazsa ücretsiz değişim\nWhatsApp ile hızlı destek\nGüvenli ödeme, orijinal ürün");
        return array_values(array_filter(array_map('trim', explode("\n", $raw))));
    }

    public function freeShippingLimit(): float
    {
        return (float) setting('store.free_shipping_limit', '0');
    }

    /** Menü: aktif ve menüde gösterilen kök kategoriler + alt kategorileri. @return list<array<string, mixed>> */
    public function menu(): array
    {
        $all = $this->catalog()->categories();
        $out = [];
        foreach ($all as $c) {
            if ($c['parent_id'] || !$c['active'] || !$c['in_menu']) {
                continue;
            }
            $c['kids'] = array_values(array_filter(array_map(fn($id) => $all[$id], $c['children']), fn($k) => $k['active'] && $k['in_menu']));
            $out[] = $c;
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function sliders(string $position): array
    {
        $now = date('Y-m-d H:i:s');
        return $this->app->db()->all('SELECT s.*, m.path AS image, mm.path AS mobile_image FROM sliders s
            LEFT JOIN media m ON m.id = s.media_id LEFT JOIN media mm ON mm.id = s.mobile_media_id
            WHERE s.position = ? AND s.active = 1 AND (s.starts_at IS NULL OR s.starts_at <= ?) AND (s.ends_at IS NULL OR s.ends_at >= ?)
            ORDER BY s.sort, s.id', [$position, $now, $now]);
    }

    /** @return list<array<string, mixed>> */
    public function sections(): array
    {
        return array_map(function ($s) {
            $s['config'] = json_decode((string) $s['config'], true) ?: [];
            return $s;
        }, $this->app->db()->all('SELECT * FROM home_sections WHERE active = 1 ORDER BY sort, id'));
    }

    /** Ana sayfa ürün sekmesi. @return list<array<string, mixed>> */
    public function products(string $tab, int $limit = 10): array
    {
        $f = match ($tab) {
            'yeni' => ['sort' => 'yeni'],
            'firsat' => ['discounted' => true, 'sort' => 'onerilen'],
            'one-cikan' => ['featured' => true],
            'used' => ['condition' => 'used', 'sort' => 'yeni'],
            default => ['sort' => 'cok-satan'],
        };
        return $this->catalog()->query($f + ['in_stock' => true], 1, $limit)['rows'];
    }

    /** Görseli olan kategoriler (yoksa kategorideki ilk ürünün fotoğrafı). @return list<array<string, mixed>> */
    public function categoryTiles(int $limit = 8): array
    {
        $out = [];
        foreach ($this->catalog()->rootCategories() as $c) {
            $image = $c['image_id'] ? $this->app->db()->value('SELECT path FROM media WHERE id = ?', [$c['image_id']]) : null;
            $count = $this->catalog()->query(['category' => (int) $c['id']], 1, 1);
            if (!$image && $count['rows']) {
                $image = $count['rows'][0]['image'];
            }
            $c['image'] = $image;
            $c['product_count'] = $count['total'];
            $out[] = $c;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function brands(bool $featuredOnly = false): array
    {
        return $this->app->db()->all('SELECT b.*, m.path AS logo, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.active = 1) AS product_count
            FROM brands b LEFT JOIN media m ON m.id = b.logo_id WHERE b.active = 1' . ($featuredOnly ? ' AND b.featured = 1' : '') . ' ORDER BY b.sort, b.name');
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function footerPages(): array
    {
        $out = [];
        foreach ($this->app->db()->all("SELECT slug, title, footer_group FROM pages WHERE active = 1 AND footer_group != '' ORDER BY sort, id") as $p) {
            $out[$p['footer_group']][] = $p;
        }
        return $out;
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function faqs(): array
    {
        $out = [];
        foreach ($this->app->db()->all('SELECT * FROM faqs WHERE active = 1 ORDER BY sort, id') as $f) {
            $out[$f['grp']][] = $f;
        }
        return $out;
    }

    public function whatsappLink(string $text = ''): string
    {
        $n = preg_replace('/\D/', '', setting('site.whatsapp'));
        return $n ? 'https://wa.me/' . $n . ($text !== '' ? '?text=' . rawurlencode($text) : '') : '';
    }

    public function cartCount(): int
    {
        return (int) $this->app->events()->filter('storefront.cart_count', 0);
    }
}
