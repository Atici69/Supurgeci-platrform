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

    /** "Son X ürün" uyarısının eşiği; 0 uyarıyı kapatır. */
    public function lowStockLimit(): int
    {
        $v = trim((string) setting('store.low_stock_badge', '3'));
        return $v === '' ? 3 : max(0, (int) $v);
    }

    public function freeShippingLimit(): float
    {
        return setting_float('store.free_shipping_limit');
    }

    /**
     * Vitrinde kök kategori olarak gösterilecekler: aktif, menüde, ürünü olan kökler. Tedarikçinin açtığı
     * "Ev Aletleri & Yaşam > Süpürgeler > Cam Silme Robotu" gibi tek kollu boş dallarda kökün yerine ürünlerin
     * durduğu kategori gösterilir. Sıra: cihazlar, yedek parça, batarya, aksesuar, deterjan, diğerleri.
     * @return list<array<string, mixed>>
     */
    public function displayRoots(bool $menuOnly = true): array
    {
        $all = $this->catalog()->categories();
        $filled = $this->catalog()->filledCategoryIds();
        $direct = $this->catalog()->directFilledIds();
        $ok = fn(array $c) => $c['active'] && (!$menuOnly || $c['in_menu']) && isset($filled[(int) $c['id']]);
        $out = [];
        foreach ($all as $c) {
            if ($c['parent_id'] || !$ok($c)) {
                continue;
            }
            $guard = 0;
            // düzenin beş ana kategorisi adını korur; tek alt kategoriye inilmez
            $fixed = isset(\Sp\Modules\Catalog\CategoryLayout::ROOTS[(string) $c['slug']]);
            while (!$fixed && !isset($direct[(int) $c['id']]) && $guard++ < 10) {
                $kids = array_values(array_filter(array_map(fn($id) => $all[$id], $c['children']), fn($k) => $k['active'] && isset($filled[(int) $k['id']])));
                if (count($kids) !== 1) {
                    break;
                }
                $c = $kids[0];
            }
            $out[(int) $c['id']] = $c;
        }
        $out = array_values($out);
        usort($out, fn($a, $b) => [self::rootRank($a), (int) $a['sort'], tr_lower($a['name'])] <=> [self::rootRank($b), (int) $b['sort'], tr_lower($b['name'])]);
        return $out;
    }

    /** Kök kategorinin vitrindeki sırası: önce cihazlar, sonra parçalar. */
    public static function rootRank(array $c): int
    {
        $n = tr_lower((string) $c['name']);
        $slug = (string) $c['slug'];
        if ($slug === 'robot-supurgeler' || preg_match('/^robot süpürgeler?$/u', $n)) {
            return 0;
        }
        if ($slug === 'dikey-supurgeler' || preg_match('/^(şarjlı |kablosuz )?dikey süpürgeler?$/u', $n)) {
            return 1;
        }
        if (preg_match('/yedek|parça/u', $n)) {
            return 4;
        }
        if (preg_match('/batarya|pil/u', $n)) {
            return 5;
        }
        if (preg_match('/aksesuar/u', $n)) {
            return 6;
        }
        if (preg_match('/deterjan|temizlik/u', $n)) {
            return 7;
        }
        if (preg_match('/ıslak|kuru|süpürge|cam silme|hava temizleyici|airfryer/u', $n)) {
            return 2;
        }
        return 8;
    }

    /** Menü: vitrin kökleri + menüde gösterilen, ürünü olan alt kategorileri. @return list<array<string, mixed>> */
    public function menu(): array
    {
        $all = $this->catalog()->categories();
        $filled = $this->catalog()->filledCategoryIds();
        $out = [];
        foreach ($this->displayRoots() as $c) {
            // boş kategoriler (ürünleri başka yere taşınmış tedarikçi dalları) menüde görünmez
            $c['kids'] = array_values(array_filter(array_map(fn($id) => $all[$id], $c['children']), fn($k) => $k['active'] && $k['in_menu'] && isset($filled[(int) $k['id']])));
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

    /** @var array<int, true> Bu sayfada vitrinlerde zaten gösterilen ürünler (sekmeler aynı ürünleri tekrar etmesin). */
    private array $shown = [];

    /**
     * Ana sayfa ürün sekmesi. Aynı ürünün renk/koku seçeneklerini yan yana dizmemek için her ürün ailesinden
     * bir, her markadan en çok iki ürün seçilir; fotoğraflılar önce gelir. Satış verisi yokken "çok satanlar"
     * her gün değişen karışık bir seçkiye döner, böylece "yeni gelenler"le aynı listeyi göstermez.
     * @return list<array<string, mixed>>
     */
    public function products(string $tab, int $limit = 10): array
    {
        $f = match ($tab) {
            'yeni' => ['sort' => 'yeni'],
            'firsat' => ['discounted' => true, 'sort' => 'onerilen'],
            'one-cikan' => ['featured' => true],
            'used' => ['condition' => 'used', 'sort' => 'yeni'],
            default => ['sort' => 'cok-satan'],
        };
        if ($tab === 'cok-satan' && !$this->hasSales()) {
            $f['sort'] = 'karisik';
        }
        if ($tab !== 'used' && ($mixed = $this->mixedShowcase($f, $limit))) {
            foreach ($mixed as $r) {
                $this->shown[(int) $r['id']] = true;
            }
            return $mixed;
        }
        $pool = $this->catalog()->query($f + ['in_stock' => true, 'with_image' => true], 1, min(200, $limit * 8))['rows'];
        if (count($pool) < $limit) {   // fotoğraflı ürün azsa fotoğrafsızlar da girsin
            $ids = array_column($pool, 'id');
            foreach ($this->catalog()->query($f + ['in_stock' => true], 1, min(200, $limit * 8))['rows'] as $r) {
                if (!in_array($r['id'], $ids, true)) {
                    $pool[] = $r;
                }
            }
        }
        $picked = $this->diversify($pool, $limit);
        foreach ($picked as $r) {
            $this->shown[(int) $r['id']] = true;
        }
        return $picked;
    }

    /**
     * Ana sayfa vitrini için karışık liste: robot süpürge, parça, dikey süpürge, parça… sırasıyla.
     * Mop bezi, deterjan ve temizlik setleri vitrine girmez. Kökler yoksa boş döner (eski davranış).
     * @return list<array<string, mixed>>
     */
    private function mixedShowcase(array $f, int $limit): array
    {
        $layout = new \Sp\Modules\Catalog\CategoryLayout($this->app);
        $robot = $layout->rootId(\Sp\Modules\Catalog\CategoryLayout::ROBOT);
        $dikey = $layout->rootId(\Sp\Modules\Catalog\CategoryLayout::DIKEY);
        $rParts = $layout->rootId(\Sp\Modules\Catalog\CategoryLayout::ROBOT_PARTS);
        $dParts = $layout->rootId(\Sp\Modules\Catalog\CategoryLayout::DIKEY_PARTS);
        if (!$robot || !$rParts) {
            return [];
        }
        $clean = $layout->rootId(\Sp\Modules\Catalog\CategoryLayout::OTHER);
        $exclude = array_merge(
            $clean ? $this->catalog()->descendantIds($clean) : [],
            $layout->typeIds(\Sp\Modules\Catalog\CategoryLayout::ROBOT_PARTS, ['mop', 'deterjan']),
            $layout->typeIds(\Sp\Modules\Catalog\CategoryLayout::DIKEY_PARTS, ['mop'])
        );
        $noClean = fn(array $r) => !preg_match('/(?<!\pL)(mop|paspas|bez|bezi|deterjan\pL*)(?!\pL)/u', tr_lower((string) $r['name']));
        $group = function (int $root) use ($f, $limit, $exclude, $noClean): array {
            if (!$root) {
                return [];
            }
            $q = $f + ['category' => $root, 'in_stock' => true, 'with_image' => true, 'exclude_categories' => $exclude ?: [0]];
            $rows = array_values(array_filter($this->catalog()->query($q, 1, min(200, $limit * 6))['rows'], $noClean));
            return $this->diversify($rows, $limit);
        };
        $groups = ['robot' => $group($robot), 'rparts' => $group($rParts), 'dikey' => $group($dikey), 'dparts' => $group($dParts)];
        $pattern = ['robot', 'rparts', 'dikey', 'rparts', 'robot', 'rparts', 'dikey', 'dparts'];
        $out = [];
        $seen = [];
        $guard = 0;
        while (count($out) < $limit && $guard++ < $limit * 10) {
            $progress = false;
            foreach ($pattern as $g) {
                if (count($out) >= $limit) {
                    break;
                }
                while ($groups[$g]) {
                    $r = array_shift($groups[$g]);
                    if (!isset($seen[(int) $r['id']])) {
                        $seen[(int) $r['id']] = true;
                        $out[] = $r;
                        $progress = true;
                        break;
                    }
                }
            }
            if (!$progress) {
                break;
            }
        }
        return $out;
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    public function diversify(array $rows, int $limit): array
    {
        $family = function (array $r): string {
            $n = tr_lower((string) $r['name']);
            $n = preg_replace('/\s+[-–—|]\s+.*$/u', '', $n);   // "… - Lavanta", "… | Siyah" gibi seçenek ekleri
            $n = preg_replace('/\b\d+([.,]\d+)?\s*(ml|l|lt|litre|gr|g|kg|adet|li|lı|lu|lü)\b/u', '', $n);
            $words = array_slice(preg_split('/\s+/u', trim((string) $n)) ?: [], 0, 6);
            return implode(' ', $words);
        };
        // Öncelik: 1) bu sayfada henüz gösterilmemiş yeni bir ürün ailesi, 2) başka sekmede gösterilmiş ama bu listede
        // yeni bir aile, 3) aynı ailenin diğer seçenekleri. Her markadan en çok iki ürün (yetmezse sınır kalkar).
        $out = [];
        $families = [];
        $brands = [];
        $taken = [];
        $pass = function (bool $allowShown, bool $allowSameFamily, bool $brandCap) use (&$out, &$families, &$brands, &$taken, $rows, $limit, $family) {
            foreach ($rows as $r) {
                if (count($out) >= $limit) {
                    return;
                }
                $id = (int) $r['id'];
                if (isset($taken[$id]) || (!$allowShown && isset($this->shown[$id]))) {
                    continue;
                }
                $fam = $family($r);
                $brand = (int) ($r['brand_id'] ?? 0);
                if ((!$allowSameFamily && isset($families[$fam])) || ($brandCap && $brand && ($brands[$brand] ?? 0) >= 2)) {
                    continue;
                }
                $taken[$id] = true;
                $families[$fam] = true;
                if ($brand) {
                    $brands[$brand] = ($brands[$brand] ?? 0) + 1;
                }
                $out[] = $r;
            }
        };
        $pass(false, false, true);
        $pass(true, false, true);
        $pass(false, true, true);
        $pass(true, true, false);
        return $out;
    }

    private ?bool $hasSales = null;

    private function hasSales(): bool
    {
        return $this->hasSales ??= (int) $this->app->db()->value('SELECT COUNT(*) FROM products WHERE active = 1 AND sold_count > 0') >= 4;
    }

    /** Ana sayfadaki iki büyük kategori kartı (adresleri). */
    public const BIG_CATEGORIES = ['robot-supurgeler' => 'Akıllı haritalama, istasyonlu ve paspaslı modeller', 'dikey-supurgeler' => 'Şarjlı, kablosuz ve ıslak-kuru dikey süpürgeler'];

    /**
     * Robot Süpürgeler ve Dikey Süpürgeler için büyük kartlar. Görsel: kategorinin kendi görseli, yoksa
     * kategorideki en üst segment (en pahalı) fotoğraflı ürün. Ürünü olmasa da kart görünür ("Yakında").
     * @return list<array<string, mixed>>
     */
    public function bigCategories(): array
    {
        $all = $this->catalog()->categories();
        $out = [];
        foreach (self::BIG_CATEGORIES as $slug => $tagline) {
            $c = null;
            foreach ($all as $x) {
                if ($x['slug'] === $slug && $x['active']) {
                    $c = $x;
                    break;
                }
            }
            if (!$c) {
                continue;
            }
            $image = $c['image_id'] ? $this->app->db()->value('SELECT path FROM media WHERE id = ?', [$c['image_id']]) : null;
            $q = $this->catalog()->query(['category' => (int) $c['id'], 'with_image' => true, 'sort' => 'pahali'], 1, 1);
            $c['image'] = $image ?: ($q['rows'][0]['image'] ?? null);
            $c['product_count'] = (int) $this->catalog()->query(['category' => (int) $c['id']], 1, 1)['total'];
            $c['tagline'] = $tagline;
            $out[] = $c;
        }
        return $out;
    }

    /** Görseli olan kategoriler (yoksa kategorideki ilk ürünün fotoğrafı). @return list<array<string, mixed>> */
    public function categoryTiles(int $limit = 8): array
    {
        $out = [];
        foreach ($this->displayRoots(true) as $c) {
            if (isset(self::BIG_CATEGORIES[$c['slug']])) {
                continue;   // büyük kartlarda zaten var
            }
            $image = $c['image_id'] ? $this->app->db()->value('SELECT path FROM media WHERE id = ?', [$c['image_id']]) : null;
            $count = $this->catalog()->query(['category' => (int) $c['id']], 1, 1);
            if (!$image && $count['total']) {
                // fotoğraflı ürünlerden; yedek parça kökünde önce parça setlerinden (cihaz fotoğrafı görünmesin)
                $pick = null;
                foreach ($c['children'] as $kid) {
                    $k = $this->catalog()->categories()[$kid] ?? null;
                    if ($k && preg_match('/setler|fırça/u', tr_lower((string) $k['name']))) {
                        $pick = $this->catalog()->query(['category' => (int) $k['id'], 'with_image' => true], 1, 1)['rows'][0]['image'] ?? null;
                        if ($pick) {
                            break;
                        }
                    }
                }
                $image = $pick ?: ($this->catalog()->query(['category' => (int) $c['id'], 'with_image' => true], 1, 1)['rows'][0]['image'] ?? $count['rows'][0]['image'] ?? null);
            }
            if (!$count['total']) {
                continue;   // ürünü olmayan kategori kutusu gösterilmez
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
        // mağazanın kendi adıyla açılmış marka (tedarikçi dosyasından gelen) marka listesinde gösterilmez
        return $this->app->db()->all('SELECT b.*, m.path AS logo, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.active = 1) AS product_count
            FROM brands b LEFT JOIN media m ON m.id = b.logo_id WHERE b.active = 1 AND b.slug != ?' . ($featuredOnly ? ' AND b.featured = 1' : '') . ' ORDER BY b.sort, b.name',
            [slugify((string) setting('store.name', 'Süpürgeci'), 'magaza')]);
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
        $n = whatsapp_number(setting('site.whatsapp'));
        return $n ? 'https://wa.me/' . $n . ($text !== '' ? '?text=' . rawurlencode($text) : '') : '';
    }

    /** İndirimli (eski fiyatı olan) satıştaki ürün var mı? Yoksa "Kampanyalar" bağlantısı boş sayfaya götürmesin. */
    public function hasDeals(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $has = (bool) $this->app->db()->value('SELECT 1 FROM products WHERE active = 1 AND compare_price > price LIMIT 1');
            } catch (\Throwable) {
                $has = true;
            }
        }
        return $has;
    }

    public function cartCount(): int
    {
        return (int) $this->app->events()->filter('storefront.cart_count', 0);
    }
}
