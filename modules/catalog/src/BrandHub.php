<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Marka sayfası: bir markanın bütün ürünleri tek yerde, üç başlık altında.
 *
 *  - Robot Süpürge : markanın Robot Süpürgeler altındaki ürünleri
 *  - Dikey Süpürge : markanın Dikey Süpürgeler altındaki ürünleri
 *  - Yedek Parça   : yedek parça köklerinde adı marka adıyla başlayan kategoriler
 *                    ("Roborock Robot Süpürge Yedek Parçaları", "Dyson Süpürge Yedek Parçaları") ve
 *                    markası bu marka olarak kayıtlı parçalar
 *
 * Yedek parçaların çoğu tedarikçiden "Süpürgeci" markasıyla gelir; bu yüzden parça başlığı markaya değil
 * marka parça kategorisine bakar. Hiçbir ürün ya da kategori değiştirilmez: her şey sorgu anında hesaplanır,
 * böylece XML/tedarikçi güncellemesi düzeni bozmaz.
 *
 * Cihaz köklerinin altında adı tam olarak bir marka olan kategoriler (içe aktarmadan gelen "Roborock" gibi)
 * marka sayfasına yönlendirilir; o kategoride markanın yalnızca birkaç ürünü dururdu.
 */
final class BrandHub
{
    public const SECTIONS = ['robot' => 'Robot Süpürge', 'dikey' => 'Dikey Süpürge', 'parca' => 'Yedek Parça'];

    public function __construct(private App $app)
    {
    }

    private function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    /** Karşılaştırma için sade yazım: küçük harf, Türkçe ve aksanlı harfler düz, harf/rakam dışı boşluk. */
    public static function fold(string $s): string
    {
        $s = tr_lower($s);
        $s = strtr($s, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u',
            'ä' => 'a', 'ë' => 'e', 'é' => 'e', 'è' => 'e', 'à' => 'a', 'á' => 'a', 'ó' => 'o', 'ò' => 'o', 'í' => 'i', 'ñ' => 'n', 'ß' => 'ss']);
        $s = (string) preg_replace('/[^a-z0-9]+/u', ' ', $s);
        return trim($s);
    }

    /** Kategori adı bu markanın adıyla mı başlıyor ("Eufy - Anker Robot Süpürge…" ↔ "EUFY"). */
    public static function startsWithBrand(string $category, string $brand): bool
    {
        $c = self::fold($category);
        $b = self::fold($brand);
        return $b !== '' && ($c === $b || str_starts_with($c, $b . ' '));
    }

    /** @return array<string, int> kök adresi => kimlik */
    private function roots(): array
    {
        $out = [];
        foreach ($this->catalog()->categories() as $c) {
            if ((int) $c['parent_id'] === 0) {
                $out[(string) $c['slug']] = (int) $c['id'];
            }
        }
        return $out;
    }

    /** @return list<int> */
    private function tree(string $rootSlug): array
    {
        $id = $this->roots()[$rootSlug] ?? 0;
        return $id ? $this->catalog()->descendantIds($id) : [];
    }

    /**
     * Yedek parça köklerindeki marka kategorileri (alt kategorileriyle).
     * @return list<int>
     */
    public function partCategoryIds(string $brandName): array
    {
        $all = $this->catalog()->categories();
        $out = [];
        foreach ([CategoryLayout::ROBOT_PARTS, CategoryLayout::DIKEY_PARTS] as $slug) {
            $root = $this->roots()[$slug] ?? 0;
            if (!$root) {
                continue;
            }
            foreach ($this->catalog()->descendantIds($root) as $id) {
                if ($id !== $root && isset($all[$id]) && $all[$id]['active'] && self::startsWithBrand((string) $all[$id]['name'], $brandName)) {
                    foreach ($this->catalog()->descendantIds($id) as $d) {
                        $out[$d] = true;
                    }
                }
            }
        }
        return array_keys($out);
    }

    /**
     * Her başlığın sorgu kapsamı: ['cats' => kategoriler, 'brand' => marka (boşsa markaya bakılmaz)] listesi.
     * @param array<string, mixed> $brand
     * @return array<string, list<array{cats: list<int>, brand: int}>>
     */
    public function scopes(array $brand): array
    {
        $bid = (int) $brand['id'];
        $parts = array_values(array_unique(array_merge($this->tree(CategoryLayout::ROBOT_PARTS), $this->tree(CategoryLayout::DIKEY_PARTS))));
        $out = [
            'robot' => [['cats' => $this->tree(CategoryLayout::ROBOT), 'brand' => $bid]],
            'dikey' => [['cats' => $this->tree(CategoryLayout::DIKEY), 'brand' => $bid]],
            'parca' => [['cats' => $parts, 'brand' => $bid]],
        ];
        $brandParts = $this->partCategoryIds((string) $brand['name']);
        if ($brandParts) {
            $out['parca'][] = ['cats' => $brandParts, 'brand' => 0];
        }
        foreach ($out as $k => $list) {
            $out[$k] = array_values(array_filter($list, fn($s) => $s['cats'] !== []));
        }
        return $out;
    }

    /**
     * Başlıklar ve ürün sayıları (boş başlıklar dahil değil).
     * @param array<string, mixed> $brand @return array<string, int>
     */
    public function counts(array $brand): array
    {
        $out = [];
        foreach ($this->scopes($brand) as $key => $scope) {
            if (!$scope) {
                continue;
            }
            $n = (int) $this->catalog()->query(['scopes' => $scope], 1, 1)['total'];
            if ($n > 0) {
                $out[$key] = $n;
            }
        }
        return $out;
    }

    /**
     * Cihaz köklerinin altında, adı tam olarak bir marka olan kategorinin markası.
     * @param array<string, mixed> $category @return array<string, mixed>|null
     */
    public function brandForCategory(array $category): ?array
    {
        if ((int) $category['parent_id'] === 0) {
            return null;
        }
        $path = $this->catalog()->categoryPath((int) $category['id']);
        $root = (string) ($path[0]['slug'] ?? '');
        if (!in_array($root, [CategoryLayout::ROBOT, CategoryLayout::DIKEY], true)) {
            return null;
        }
        $name = self::fold((string) $category['name']);
        foreach ($this->app->db()->all('SELECT * FROM brands WHERE active = 1') as $b) {
            if (self::fold((string) $b['name']) === $name) {
                return $b;
            }
        }
        return null;
    }

    /**
     * Bir cihaz kökündeki markalar ve ürün sayıları (çoktan aza), marka bağlantıları için.
     * @return list<array{name: string, slug: string, count: int}>
     */
    public function brandsIn(string $rootSlug): array
    {
        $ids = $this->tree($rootSlug);
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $rows = $this->app->db()->all("SELECT b.name, b.slug, COUNT(DISTINCT p.id) AS n FROM products p JOIN brands b ON b.id = p.brand_id
            WHERE p.active = 1 AND b.active = 1 AND (p.category_id IN ($in) OR p.id IN (SELECT product_id FROM product_categories WHERE category_id IN ($in)))
            GROUP BY b.id, b.name, b.slug ORDER BY n DESC, b.name");
        $out = [];
        foreach ($rows as $r) {
            if (self::fold((string) $r['name']) === 'supurgeci') {
                continue;   // mağazanın kendi adı, marka değil
            }
            $out[] = ['name' => (string) $r['name'], 'slug' => (string) $r['slug'], 'count' => (int) $r['n']];
        }
        return $out;
    }
}
