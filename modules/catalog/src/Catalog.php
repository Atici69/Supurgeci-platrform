<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;
use Sp\Core\Database\Database;

/**
 * Katalog servisi: kategori ağacı, ürün sorgulama/kaydetme, varyant ve görseller.
 * Vitrin, panel, API ve içe aktarma modülleri ürünlere yalnızca bu sınıf
 * üzerinden erişir; böylece olaylar (product.updated…) her yoldan tetiklenir.
 */
final class Catalog
{
    public const SORTS = [
        'onerilen' => 'p.featured DESC, p.sort ASC, p.sold_count DESC, p.id DESC',
        'yeni' => 'p.id DESC',
        'ucuz' => 'p.price ASC',
        'pahali' => 'p.price DESC',
        'cok-satan' => 'p.sold_count DESC, p.id DESC',
        'puan' => 'p.rating DESC, p.review_count DESC',
    ];
    public const CONDITIONS = ['new' => 'Sıfır', 'used' => 'İkinci el', 'refurbished' => 'Yenilenmiş'];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $categories = null;

    public function __construct(private App $app)
    {
    }

    private function db(): Database
    {
        return $this->app->db();
    }

    /* ------------------------------------------------------------ kategoriler */

    /** @return array<int, array<string, mixed>> id => kategori (children dahil) */
    public function categories(): array
    {
        if ($this->categories === null) {
            $this->categories = $this->app->cache()->remember('catalog.categories', 600, function () {
                $all = [];
                foreach ($this->db()->all('SELECT * FROM categories ORDER BY sort, name') as $c) {
                    $c['children'] = [];
                    $all[(int) $c['id']] = $c;
                }
                foreach ($all as $id => $c) {
                    if ($c['parent_id'] && isset($all[(int) $c['parent_id']])) {
                        $all[(int) $c['parent_id']]['children'][] = $id;
                    }
                }
                return $all;
            });
        }
        return $this->categories;
    }

    /** @return list<array<string, mixed>> kök kategoriler (yalnızca aktif) */
    public function rootCategories(bool $onlyActive = true): array
    {
        return array_values(array_filter($this->categories(), fn($c) => !$c['parent_id'] && (!$onlyActive || $c['active'])));
    }

    /** @return list<int> kategorinin kendisi + tüm alt kategorileri */
    public function descendantIds(int $id): array
    {
        $all = $this->categories();
        $out = [];
        $stack = [$id];
        while ($stack) {
            $cur = array_pop($stack);
            if (!isset($all[$cur]) || in_array($cur, $out, true)) {
                continue;
            }
            $out[] = $cur;
            foreach ($all[$cur]['children'] as $ch) {
                $stack[] = $ch;
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> kökten kategoriye yol (kırıntı) */
    public function categoryPath(int $id): array
    {
        $all = $this->categories();
        $path = [];
        $guard = 0;
        while ($id && isset($all[$id]) && $guard++ < 20) {
            array_unshift($path, $all[$id]);
            $id = (int) $all[$id]['parent_id'];
        }
        return $path;
    }

    /** Panel seçim listesi için girintili kategori dizisi. @return array<int, string> */
    public function categoryOptions(): array
    {
        $all = $this->categories();
        $out = [];
        $walk = function (int $id, int $depth) use (&$walk, &$out, $all) {
            $out[$id] = str_repeat('— ', $depth) . $all[$id]['name'];
            foreach ($all[$id]['children'] as $ch) {
                $walk($ch, $depth + 1);
            }
        };
        foreach ($all as $id => $c) {
            if (!$c['parent_id'] || !isset($all[(int) $c['parent_id']])) {
                $walk($id, 0);
            }
        }
        return $out;
    }

    /**
     * Altında (kendisi ya da alt kategorilerinde) en az bir yayında ürün olan kategoriler.
     * Vitrin boş kategorileri menüde ve alt kategori listelerinde göstermez.
     * @return array<int, true>
     */
    /** Doğrudan (alt kategorisi üzerinden değil) aktif ürünü olan kategoriler. @return array<int, true> */
    public function directFilledIds(): array
    {
        return $this->app->cache()->remember('catalog.filled_direct', 600, function () {
            $direct = [];
            foreach ($this->db()->all('SELECT DISTINCT category_id AS id FROM products WHERE active = 1 AND category_id > 0') as $r) {
                $direct[(int) $r['id']] = true;
            }
            foreach ($this->db()->all('SELECT DISTINCT pc.category_id AS id FROM product_categories pc JOIN products p ON p.id = pc.product_id WHERE p.active = 1') as $r) {
                $direct[(int) $r['id']] = true;
            }
            return $direct;
        });
    }

    public function filledCategoryIds(): array
    {
        return $this->app->cache()->remember('catalog.filled', 600, function () {
            $direct = $this->directFilledIds();
            $all = $this->categories();
            $out = [];
            foreach (array_keys($direct) as $id) {
                $guard = 0;
                while ($id && isset($all[$id]) && !isset($out[$id]) && $guard++ < 20) {
                    $out[$id] = true;
                    $id = (int) $all[$id]['parent_id'];
                }
            }
            return $out;
        });
    }

    public function flush(): void
    {
        $this->categories = null;
        $this->app->cache()->flush('catalog.');
    }

    /* ------------------------------------------------------------ ürün sorgu */

    /**
     * Filtreli ürün listesi.
     * @param array{q?: string, category?: int, brand?: int|list<int>, min?: float, max?: float, in_stock?: bool,
     *              condition?: string, featured?: bool, discounted?: bool, ids?: list<int>, sort?: string, active?: bool|null,
     *              missing_images?: bool, supplier?: int,
     *              scopes?: list<array{cats: list<int>, brand?: int}>} $f
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, per: int}
     */
    public function query(array $f, int $page = 1, int $per = 24): array
    {
        $where = [];
        $p = [];
        $active = array_key_exists('active', $f) ? $f['active'] : true;
        if ($active !== null) {
            $where[] = 'p.active = ' . ($active ? 1 : 0);
        }
        if (!empty($f['q'])) {
            $terms = array_slice(array_filter(preg_split('/\s+/', tr_lower(trim((string) $f['q']))) ?: []), 0, 6);
            foreach ($terms as $i => $term) {
                // MySQL yerel hazırlanmış ifadelerde aynı adlı parametre tekrar kullanılamaz
                $where[] = "(LOWER(p.name) LIKE :qa$i OR LOWER(p.sku) LIKE :qb$i OR p.barcode = :b$i OR LOWER(p.model) LIKE :qc$i)";
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
                $p["qa$i"] = $p["qb$i"] = $p["qc$i"] = $like;
                $p["b$i"] = $term;
            }
        }
        if (!empty($f['category'])) {
            $ids = $this->descendantIds((int) $f['category']) ?: [0];
            $in = implode(',', array_map('intval', $ids));
            $where[] = "(p.category_id IN ($in) OR p.id IN (SELECT product_id FROM product_categories WHERE category_id IN ($in)))";
        }
        if (!empty($f['exclude_categories'])) {
            $ex = implode(',', array_map('intval', (array) $f['exclude_categories']));
            $where[] = "(p.category_id NOT IN ($ex) AND NOT EXISTS (SELECT 1 FROM product_categories xc WHERE xc.product_id = p.id AND xc.category_id IN ($ex)))";
        }
        if (!empty($f['scopes'])) {
            // marka sayfası başlıkları: kapsamlardan birine uyan ürünler (kategori ağacı, isteğe bağlı marka)
            $or = [];
            foreach ((array) $f['scopes'] as $s) {
                $cats = array_values(array_filter(array_map('intval', (array) ($s['cats'] ?? []))));
                if (!$cats) {
                    continue;
                }
                $in = implode(',', $cats);
                $cond = "(p.category_id IN ($in) OR p.id IN (SELECT product_id FROM product_categories WHERE category_id IN ($in)))";
                if (!empty($s['brand'])) {
                    $cond = '(p.brand_id = ' . (int) $s['brand'] . ' AND ' . $cond . ')';
                }
                $or[] = $cond;
            }
            $where[] = $or ? '(' . implode(' OR ', $or) . ')' : '1 = 0';
        }
        if (!empty($f['brand'])) {
            $where[] = 'p.brand_id IN (' . implode(',', array_map('intval', (array) $f['brand'])) . ')';
        }
        if (isset($f['min']) && $f['min'] > 0) {
            $where[] = 'p.price >= :min';
            $p['min'] = (float) $f['min'];
        }
        if (isset($f['max']) && $f['max'] > 0) {
            $where[] = 'p.price <= :max';
            $p['max'] = (float) $f['max'];
        }
        if (!empty($f['in_stock'])) {
            $where[] = '(p.track_stock = 0 OR p.stock > 0 OR p.allow_backorder = 1)';
        }
        if (!empty($f['condition']) && isset(self::CONDITIONS[$f['condition']])) {
            $where[] = 'p.item_condition = :cond';
            $p['cond'] = $f['condition'];
        }
        if (!empty($f['featured'])) {
            $where[] = 'p.featured = 1';
        }
        if (!empty($f['discounted'])) {
            $where[] = 'p.compare_price > p.price';
        }
        if (!empty($f['ids'])) {
            $where[] = 'p.id IN (' . implode(',', array_map('intval', $f['ids'])) . ')';
        }
        if (!empty($f['missing_images'])) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM product_images pi WHERE pi.product_id = p.id)';
        }
        if (!empty($f['updated_since']) && strtotime((string) $f['updated_since'])) {
            $where[] = 'p.updated_at >= :since';
            $p['since'] = date('Y-m-d H:i:s', (int) strtotime((string) $f['updated_since']));
        }
        if (!empty($f['supplier'])) {
            $where[] = 'p.supplier_id = :sup';
            $p['sup'] = (int) $f['supplier'];
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $order = self::SORTS[$f['sort'] ?? 'onerilen'] ?? self::SORTS['onerilen'];
        // önerilen sırada bu kategorilerdeki ürünler (ör. temizlik setleri) en sona
        $demote = array_values(array_filter(array_map('intval', (array) ($f['demote_categories'] ?? []))));
        $rank = array_values(array_filter(array_map('intval', (array) ($f['rank_categories'] ?? []))));
        if (($f['sort'] ?? 'onerilen') === 'onerilen') {
            $prefix = [];
            if ($demote) {
                $prefix[] = 'CASE WHEN p.category_id IN (' . implode(',', $demote) . ') THEN 1 ELSE 0 END';
            }
            if ($rank) {
                // tür sırası: ürünün bağlı olduğu ilk tür kategorisine göre
                $case = 'CASE';
                foreach ($rank as $i => $cid) {
                    $case .= ' WHEN EXISTS (SELECT 1 FROM product_categories rk WHERE rk.product_id = p.id AND rk.category_id = ' . $cid . ') THEN ' . $i;
                }
                $prefix[] = $case . ' ELSE ' . count($rank) . ' END';
            }
            if ($prefix) {
                $order = implode(', ', $prefix) . ', ' . $order;
            }
        }
        if (($f['sort'] ?? '') === 'karisik') {   // her gün değişen ama gün içinde sabit karışık sıra (vitrinlerde satış verisi yokken)
            $order = 'p.featured DESC, ((p.id * 37 + ' . ((int) date('z') * 101 + 13) . ') % 997), p.id DESC';
        }
        if (!empty($f['with_image'])) {
            $w .= ($w ? ' AND ' : 'WHERE ') . 'EXISTS (SELECT 1 FROM product_images pi2 WHERE pi2.product_id = p.id)';
        }
        $per = max(1, min(200, $per));
        $page = max(1, $page);
        $total = (int) $this->db()->value("SELECT COUNT(*) FROM products p $w", $p);
        $rows = $this->db()->all("SELECT p.*, b.name AS brand_name, b.slug AS brand_slug,
                (SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = p.id ORDER BY pi.sort, pi.id LIMIT 1) AS image,
                (SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = p.id ORDER BY pi.sort, pi.id LIMIT 1 OFFSET 1) AS image2
            FROM products p LEFT JOIN brands b ON b.id = p.brand_id $w ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $p);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'per' => $per];
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->hydrate($this->db()->first('SELECT p.*, b.name AS brand_name, b.slug AS brand_slug FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.id = ?', [$id]));
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug, bool $onlyActive = true): ?array
    {
        return $this->hydrate($this->db()->first('SELECT p.*, b.name AS brand_name, b.slug AS brand_slug FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.slug = ?'
            . ($onlyActive ? ' AND p.active = 1' : ''), [$slug]));
    }

    /** @param array<string, mixed>|null $p @return array<string, mixed>|null */
    private function hydrate(?array $p): ?array
    {
        if (!$p) {
            return null;
        }
        $p['specs'] = json_decode((string) $p['specs'], true) ?: [];
        $p['images'] = $this->db()->all('SELECT pi.id, pi.media_id, pi.alt, pi.sort, m.path, m.width, m.height FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = ? ORDER BY pi.sort, pi.id', [$p['id']]);
        $p['options'] = array_map(fn($o) => ['id' => (int) $o['id'], 'name' => $o['name'], 'values' => json_decode((string) $o['option_values'], true) ?: []],
            $this->db()->all('SELECT * FROM product_options WHERE product_id = ? ORDER BY sort, id', [$p['id']]));
        $p['variants'] = array_map(function ($v) {
            $v['options'] = json_decode((string) $v['option_map'], true) ?: [];
            return $v;
        }, $this->db()->all('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort, id', [$p['id']]));
        $p['category_ids'] = array_map('intval', array_column($this->db()->all('SELECT category_id FROM product_categories WHERE product_id = ?', [$p['id']]), 'category_id'));
        return $p;
    }

    /* ------------------------------------------------------------ fiyat & stok */

    /** Varyantın veya ürünün geçerli fiyatı. @param array<string, mixed> $p @param array<string, mixed>|null $variant */
    public static function price(array $p, ?array $variant = null): float
    {
        $price = $variant && (float) $variant['price'] > 0 ? (float) $variant['price'] : (float) $p['price'];
        return round($price, 2);
    }

    /** @param array<string, mixed> $p */
    public static function comparePrice(array $p, ?array $variant = null): float
    {
        $c = $variant && (float) $variant['compare_price'] > 0 ? (float) $variant['compare_price'] : (float) $p['compare_price'];
        return $c > self::price($p, $variant) ? round($c, 2) : 0.0;
    }

    /** @param array<string, mixed> $p */
    public static function discountPercent(array $p): int
    {
        $c = self::comparePrice($p);
        return $c > 0 ? (int) round((1 - (float) $p['price'] / $c) * 100) : 0;
    }

    /** @param array<string, mixed> $p @param array<string, mixed>|null $variant */
    public static function inStock(array $p, ?array $variant = null, int $qty = 1): bool
    {
        if (!$p['track_stock'] || $p['allow_backorder']) {
            return true;
        }
        return ($variant ? (int) $variant['stock'] : (int) $p['stock']) >= $qty;
    }

    /** Stoğu değiştirir (sipariş, iade, API). Negatif delta düşer. */
    public function adjustStock(int $productId, int $delta, ?int $variantId = null, string $reason = ''): void
    {
        $db = $this->db();
        if ($variantId) {
            $db->query('UPDATE product_variants SET stock = stock + ? WHERE id = ? AND product_id = ?', [$delta, $variantId, $productId]);
            // ürün stoğu = varyant stoklarının toplamı
            $db->query('UPDATE products SET stock = (SELECT COALESCE(SUM(stock), 0) FROM product_variants WHERE product_id = ? AND active = 1), updated_at = ? WHERE id = ?',
                [$productId, $db->now(), $productId]);
        } else {
            $db->query('UPDATE products SET stock = stock + ?, updated_at = ? WHERE id = ?', [$delta, $db->now(), $productId]);
        }
        $this->app->events()->dispatch('product.stock_changed', ['id' => $productId, 'variant_id' => $variantId, 'delta' => $delta, 'reason' => $reason,
            'stock' => (int) $db->value('SELECT stock FROM products WHERE id = ?', [$productId])]);
    }

    /* ------------------------------------------------------------ kaydetme */

    /**
     * Ürün oluşturur veya günceller. $data alanları products sütunlarıyla aynı;
     * ek olarak: category_ids (list), specs (list of {k,v}), options, variants.
     * @param array<string, mixed> $data
     * @return int ürün id
     */
    public function save(array $data, ?int $id = null): int
    {
        $db = $this->db();
        $cols = ['sku', 'barcode', 'name', 'slug', 'brand_id', 'category_id', 'model', 'short_description', 'description', 'price', 'compare_price',
            'cost', 'vat_rate', 'stock', 'track_stock', 'allow_backorder', 'item_condition', 'warranty_months', 'weight', 'desi', 'active', 'featured', 'sort',
            'seo_title', 'seo_description', 'supplier_id', 'supplier_code', 'price_locked', 'legacy_id'];
        $row = array_intersect_key($data, array_flip($cols));
        if (isset($data['specs'])) {
            $row['specs'] = json_encode(array_values(array_filter((array) $data['specs'], fn($s) => trim((string) ($s['k'] ?? '')) !== '')), JSON_UNESCAPED_UNICODE);
        }
        if (isset($row['description'])) {
            $row['description'] = clean_html((string) $row['description']);
        }
        if (isset($row['name']) && empty($row['slug'])) {
            $row['slug'] = $row['name'];
        }
        if (isset($row['slug'])) {
            $row['slug'] = $this->uniqueSlug('products', slugify((string) $row['slug'], 'urun'), $id ?? 0);
        }
        if (isset($row['item_condition']) && !isset(self::CONDITIONS[$row['item_condition']])) {
            $row['item_condition'] = 'new';
        }
        $row['updated_at'] = $db->now();
        $before = $id ? $db->first('SELECT price, stock FROM products WHERE id = ?', [$id]) : null;

        $id = $db->transaction(function (Database $db) use ($row, $data, $id) {
            if ($id) {
                $db->update('products', $row, ['id' => $id]);
            } else {
                if (empty($row['sku'])) {
                    $row['sku'] = 'SPG-' . strtoupper(bin2hex(random_bytes(3)));
                }
                $row['created_at'] = $row['updated_at'];
                $row += ['specs' => '[]', 'description' => ''];
                $id = $db->insert('products', $row);
            }
            if (isset($data['category_ids'])) {
                $db->delete('product_categories', ['product_id' => $id]);
                foreach (array_unique(array_map('intval', (array) $data['category_ids'])) as $cid) {
                    if ($cid > 0) {
                        $db->insert('product_categories', ['product_id' => $id, 'category_id' => $cid]);
                    }
                }
            }
            if (isset($data['options'])) {
                $this->saveOptions($id, (array) $data['options']);
            }
            if (isset($data['variants'])) {
                $this->saveVariants($id, (array) $data['variants']);
            }
            return $id;
        });

        $event = $before ? 'product.updated' : 'product.created';
        $this->app->events()->dispatch($event, ['id' => $id, 'sku' => $row['sku'] ?? null]);
        if ($before && isset($row['stock']) && (int) $before['stock'] !== (int) $row['stock']) {
            $this->app->events()->dispatch('product.stock_changed', ['id' => $id, 'stock' => (int) $row['stock'], 'delta' => (int) $row['stock'] - (int) $before['stock'], 'reason' => 'manual']);
        }
        return $id;
    }

    /** @param list<array{name: string, values: list<string>|string}> $options */
    private function saveOptions(int $productId, array $options): void
    {
        $db = $this->db();
        $db->delete('product_options', ['product_id' => $productId]);
        foreach (array_values($options) as $i => $o) {
            $name = trim((string) ($o['name'] ?? ''));
            $values = is_array($o['values'] ?? null) ? $o['values'] : explode(',', (string) ($o['values'] ?? ''));
            $values = array_values(array_unique(array_filter(array_map('trim', $values), 'strlen')));
            if ($name !== '' && $values) {
                $db->insert('product_options', ['product_id' => $productId, 'name' => mb_substr($name, 0, 80), 'option_values' => json_encode($values, JSON_UNESCAPED_UNICODE), 'sort' => $i]);
            }
        }
    }

    /** @param list<array<string, mixed>> $variants */
    private function saveVariants(int $productId, array $variants): void
    {
        $db = $this->db();
        $keep = [];
        foreach (array_values($variants) as $i => $v) {
            $opts = (array) ($v['options'] ?? []);
            $title = (string) ($v['title'] ?? implode(' / ', $opts));
            $sku = trim((string) ($v['sku'] ?? ''));
            $row = [
                'product_id' => $productId, 'title' => mb_substr($title, 0, 190), 'option_map' => json_encode($opts, JSON_UNESCAPED_UNICODE),
                'barcode' => (string) ($v['barcode'] ?? ''), 'price' => (float) ($v['price'] ?? 0), 'compare_price' => (float) ($v['compare_price'] ?? 0),
                'stock' => (int) ($v['stock'] ?? 0), 'image_id' => (int) ($v['image_id'] ?? 0), 'active' => !empty($v['active']) || !array_key_exists('active', $v) ? 1 : 0, 'sort' => $i,
            ];
            $vid = (int) ($v['id'] ?? 0);
            if ($vid && $db->value('SELECT id FROM product_variants WHERE id = ? AND product_id = ?', [$vid, $productId])) {
                if ($sku !== '') {
                    $row['sku'] = $this->uniqueVariantSku($sku, $vid);
                }
                $db->update('product_variants', $row, ['id' => $vid]);
            } else {
                $row['sku'] = $this->uniqueVariantSku($sku !== '' ? $sku : $db->value('SELECT sku FROM products WHERE id = ?', [$productId]) . '-' . ($i + 1), 0);
                $vid = $db->insert('product_variants', $row);
            }
            $keep[] = $vid;
        }
        $db->query('DELETE FROM product_variants WHERE product_id = ?' . ($keep ? ' AND id NOT IN (' . implode(',', array_map('intval', $keep)) . ')' : ''), [$productId]);
        if ($keep) {
            $db->query('UPDATE products SET stock = (SELECT COALESCE(SUM(stock), 0) FROM product_variants WHERE product_id = ? AND active = 1) WHERE id = ?', [$productId, $productId]);
        }
    }

    /** Seçenek değerlerinin tüm birleşimleri: Renk×Paket. @param list<array{name: string, values: list<string>}> $options @return list<array<string, string>> */
    public static function combinations(array $options): array
    {
        $result = [[]];
        foreach ($options as $o) {
            $next = [];
            foreach ($result as $combo) {
                foreach ($o['values'] as $val) {
                    $next[] = $combo + [$o['name'] => $val];
                }
            }
            $result = $next;
            if (count($result) > 300) {
                break;   // aşırı birleşimi engelle
            }
        }
        return array_values(array_filter($result));
    }

    public function attachImage(int $productId, int $mediaId, string $alt = ''): void
    {
        if ($this->db()->value('SELECT id FROM product_images WHERE product_id = ? AND media_id = ?', [$productId, $mediaId])) {
            return;
        }
        $sort = (int) $this->db()->value('SELECT COALESCE(MAX(sort), -1) + 1 FROM product_images WHERE product_id = ?', [$productId]);
        $this->db()->insert('product_images', ['product_id' => $productId, 'media_id' => $mediaId, 'alt' => $alt, 'sort' => $sort]);
    }

    public function delete(int $id): void
    {
        $db = $this->db();
        $p = $db->first('SELECT id, sku, slug FROM products WHERE id = ?', [$id]);
        if (!$p) {
            return;
        }
        // Silmeden önce tam kopya: çöp kutusundan geri getirmek isteyen modüller kullanır
        $snapshot = ['products' => [$db->first('SELECT * FROM products WHERE id = ?', [$id])]];
        foreach (['product_categories', 'product_images', 'product_options', 'product_variants'] as $t) {
            $snapshot[$t] = $db->all("SELECT * FROM $t WHERE product_id = ?", [$id]);
        }
        $this->app->events()->dispatch('product.deleting', ['id' => $id, 'snapshot' => $snapshot]);
        $db->transaction(function (Database $db) use ($id) {
            foreach (['product_categories', 'product_images', 'product_options', 'product_variants'] as $t) {
                $db->delete($t, ['product_id' => $id]);
            }
            $db->delete('products', ['id' => $id]);
        });
        $this->app->events()->dispatch('product.deleted', ['id' => $id, 'sku' => $p['sku'], 'slug' => $p['slug']]);
    }

    public function uniqueSlug(string $table, string $slug, int $exceptId = 0): string
    {
        $try = $slug;
        $i = 2;
        while ($this->db()->value('SELECT id FROM ' . $this->db()->ident($table) . ' WHERE slug = ? AND id != ?', [$try, $exceptId])) {
            $try = $slug . '-' . $i++;
        }
        return $try;
    }

    private function uniqueVariantSku(string $sku, int $exceptId): string
    {
        $try = mb_substr($sku, 0, 76);
        $i = 2;
        while ($this->db()->value('SELECT id FROM product_variants WHERE sku = ? AND id != ?', [$try, $exceptId])) {
            $try = mb_substr($sku, 0, 72) . '-' . $i++;
        }
        return $try;
    }

    /** Ürün adresi (vitrin). @param array<string, mixed> $p */
    public static function productUrl(array $p): string
    {
        return url('/urun/' . $p['slug']);
    }

    /** @param array<string, mixed> $c */
    public static function categoryUrl(array $c): string
    {
        return url('/kategori/' . $c['slug']);
    }

    /** @param array<string, mixed> $b */
    public static function brandUrl(array $b): string
    {
        return url('/marka/' . $b['slug']);
    }
}
