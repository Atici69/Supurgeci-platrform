<?php
declare(strict_types=1);

namespace Sp\Modules\Compat;

use Sp\Core\App;
use Sp\Core\Database\Database;

/**
 * Cihaz modelleri ve ürün uyumluluğu.
 * Markalar katalogdaki `brands` tablosundan gelir; her markanın altında modeller (device_models) tutulur,
 * hangi ürünün hangi modele uyduğu product_models tablosundadır.
 */
final class Compat
{
    public function __construct(private App $app)
    {
    }

    private function db(): Database
    {
        return $this->app->db();
    }

    public static function brandUrl(array $b): string
    {
        return url('/yedek-parca/' . $b['slug']);
    }

    public static function modelUrl(array $b, array $m): string
    {
        return url('/yedek-parca/' . $b['slug'] . '/' . $m['slug']);
    }

    /** Yedek parça kategorisi ve alt kategorileri. @return list<int> */
    public function partsCategoryIds(): array
    {
        $slug = setting('compat.parts_category', 'yedek-parca-ve-aksesuar');
        $id = (int) $this->db()->value('SELECT id FROM categories WHERE slug = ?', [$slug]);
        return $id ? $this->app->container->get('catalog')->descendantIds($id) : [];
    }

    /**
     * Yedek parça sayfasında görünen markalar: modeli olan ya da yedek parça kategorisinde ürünü olan aktif markalar.
     * @return list<array<string, mixed>>
     */
    public function brands(): array
    {
        $cats = $this->partsCategoryIds();
        $partsSql = $cats ? '(SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.active = 1 AND ' . $this->inCategories($cats) . ')' : '0';
        $rows = $this->db()->all("SELECT b.id, b.name, b.slug, b.color, b.sort, m.path AS logo, c.path AS card_image,
                (SELECT COUNT(*) FROM device_models d WHERE d.brand_id = b.id AND d.active = 1) AS model_count,
                $partsSql AS parts_count
            FROM brands b LEFT JOIN media m ON m.id = b.logo_id LEFT JOIN media c ON c.id = b.card_image_id
            WHERE b.active = 1 ORDER BY b.sort, b.name");
        $rows = array_values(array_filter($rows, fn($b) => (int) $b['model_count'] > 0 || (int) $b['parts_count'] > 0));
        usort($rows, fn($a, $b) => [(int) $a['sort'], tr_lower($a['name'])] <=> [(int) $b['sort'], tr_lower($b['name'])]);
        return $rows;
    }

    /** Ürünün ana kategorisi ya da ek kategorilerinden biri listede. @param list<int> $cats */
    private function inCategories(array $cats): string
    {
        $in = implode(',', array_map('intval', $cats));
        return "(p.category_id IN ($in) OR EXISTS (SELECT 1 FROM product_categories pc WHERE pc.product_id = p.id AND pc.category_id IN ($in)))";
    }

    /** @return array<string, mixed>|null */
    public function findBrand(string $slug): ?array
    {
        return $this->db()->first('SELECT b.id, b.name, b.slug, b.color, b.seo_title, b.seo_description, m.path AS logo
            FROM brands b LEFT JOIN media m ON m.id = b.logo_id WHERE b.slug = ? AND b.active = 1', [$slug]);
    }

    /** @return list<array<string, mixed>> */
    public function models(int $brandId, bool $activeOnly = true): array
    {
        return $this->db()->all('SELECT d.*, (SELECT COUNT(*) FROM product_models pm JOIN products p ON p.id = pm.product_id
                WHERE pm.model_id = d.id AND pm.rejected = 0 AND p.active = 1) AS product_count
            FROM device_models d WHERE d.brand_id = ?' . ($activeOnly ? ' AND d.active = 1' : '') . ' ORDER BY d.sort, d.name', [$brandId]);
    }

    /** @return array<string, mixed>|null */
    public function findModel(int $brandId, string $slug): ?array
    {
        return $this->db()->first('SELECT * FROM device_models WHERE brand_id = ? AND slug = ? AND active = 1', [$brandId, $slug]);
    }

    /**
     * Seçici için marka → model listesi (yalnızca aktif modeli olan markalar).
     * @return list<array{slug: string, name: string, models: list<array{0: string, 1: string}>}>
     */
    public function selectorData(): array
    {
        return $this->app->cache()->remember('compat.selector', 600, function () {
            $out = [];
            foreach ($this->db()->all('SELECT b.id, b.slug, b.name FROM brands b WHERE b.active = 1
                    AND EXISTS (SELECT 1 FROM device_models d WHERE d.brand_id = b.id AND d.active = 1) ORDER BY b.sort, b.name') as $b) {
                $models = array_map(fn($m) => [$m['slug'], $m['name']],
                    $this->db()->all('SELECT slug, name FROM device_models WHERE brand_id = ? AND active = 1 ORDER BY sort, name', [$b['id']]));
                $out[] = ['slug' => $b['slug'], 'name' => $b['name'], 'models' => $models];
            }
            usort($out, fn($a, $b) => strcmp(tr_lower($a['name']), tr_lower($b['name'])));
            return $out;
        });
    }

    /** @return list<int> */
    public function productIdsForModel(int $modelId): array
    {
        return array_map('intval', array_column($this->db()->all('SELECT product_id FROM product_models WHERE model_id = ? AND rejected = 0', [$modelId]), 'product_id'));
    }

    /** Markanın modellerine uyan ürünler + yedek parça kategorisindeki o marka ürünleri. @return list<int> */
    public function productIdsForBrand(int $brandId): array
    {
        $ids = array_column($this->db()->all('SELECT DISTINCT pm.product_id FROM product_models pm JOIN device_models d ON d.id = pm.model_id
            WHERE d.brand_id = ? AND d.active = 1 AND pm.rejected = 0', [$brandId]), 'product_id');
        if ($cats = $this->partsCategoryIds()) {
            $ids = array_merge($ids, array_column($this->db()->all('SELECT p.id FROM products p WHERE p.brand_id = ? AND ' . $this->inCategories($cats), [$brandId]), 'id'));
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Marka kartı görseli yoksa: markanın en çok satan, fotoğraflı 2 parçası. @return list<string> */
    public function cardPhotos(int $brandId, int $limit = 2): array
    {
        $ids = $this->productIdsForBrand($brandId);
        if (!$ids) {
            return [];
        }
        return array_column($this->db()->all('SELECT m.path FROM products p
            JOIN product_images pi ON pi.product_id = p.id AND pi.sort = (SELECT MIN(sort) FROM product_images x WHERE x.product_id = p.id)
            JOIN media m ON m.id = pi.media_id
            WHERE p.active = 1 AND p.id IN (' . implode(',', $ids) . ') ORDER BY p.sold_count DESC, p.id DESC LIMIT ' . (int) $limit), 'path');
    }

    /** @return list<array<string, mixed>> */
    public function modelsForProduct(int $productId): array
    {
        return $this->db()->all('SELECT d.id, d.name, d.slug, pm.source, b.name AS brand_name, b.slug AS brand_slug
            FROM product_models pm JOIN device_models d ON d.id = pm.model_id JOIN brands b ON b.id = d.brand_id
            WHERE pm.product_id = ? AND pm.rejected = 0 AND d.active = 1 ORDER BY b.name, d.sort, d.name', [$productId]);
    }

    /** Ürün formundan gelen tam liste: seçilmeyenler kaldırılır (otomatikse reddedildi olarak işaretlenir). @param list<int> $modelIds */
    public function setProductModels(int $productId, array $modelIds, string $source = 'manual'): void
    {
        $modelIds = array_values(array_unique(array_filter(array_map('intval', $modelIds))));
        $db = $this->db();
        $db->transaction(function () use ($db, $productId, $modelIds, $source) {
            foreach ($db->all('SELECT id, model_id, source, rejected FROM product_models WHERE product_id = ?', [$productId]) as $row) {
                $keep = in_array((int) $row['model_id'], $modelIds, true);
                if (!$keep && !$row['rejected']) {
                    $row['source'] === 'auto' ? $db->update('product_models', ['rejected' => 1], ['id' => $row['id']]) : $db->delete('product_models', ['id' => $row['id']]);
                } elseif ($keep && $row['rejected']) {
                    $db->update('product_models', ['rejected' => 0, 'source' => $source], ['id' => $row['id']]);
                }
            }
            $this->addLinks($productId, $modelIds, $source);
        });
        $this->forget();
    }

    /** @param list<int> $modelIds */
    private function addLinks(int $productId, array $modelIds, string $source): int
    {
        $n = 0;
        foreach ($modelIds as $mid) {
            if (!$this->db()->value('SELECT id FROM product_models WHERE product_id = ? AND model_id = ?', [$productId, $mid])) {
                $this->db()->insert('product_models', ['product_id' => $productId, 'model_id' => $mid, 'source' => $source, 'rejected' => 0, 'created_at' => $this->db()->now()]);
                $n++;
            }
        }
        return $n;
    }

    /** @param list<int> $productIds */
    public function addProducts(int $modelId, array $productIds, string $source = 'manual'): int
    {
        $n = 0;
        foreach (array_unique(array_map('intval', $productIds)) as $pid) {
            $row = $this->db()->first('SELECT id, rejected FROM product_models WHERE product_id = ? AND model_id = ?', [$pid, $modelId]);
            if ($row && $row['rejected']) {
                $this->db()->update('product_models', ['rejected' => 0, 'source' => $source], ['id' => $row['id']]);
                $n++;
            } elseif (!$row) {
                $n += $this->addLinks($pid, [$modelId], $source);
            }
        }
        $this->forget();
        return $n;
    }

    public function removeProduct(int $modelId, int $productId): void
    {
        $row = $this->db()->first('SELECT id, source FROM product_models WHERE product_id = ? AND model_id = ?', [$productId, $modelId]);
        if ($row) {
            // otomatik eşleşme silinirse bir sonraki eşleştirmede geri gelmesin
            $row['source'] === 'auto' ? $this->db()->update('product_models', ['rejected' => 1], ['id' => $row['id']]) : $this->db()->delete('product_models', ['id' => $row['id']]);
        }
        $this->forget();
    }

    /** @param array<string, mixed> $data */
    public function saveModel(array $data, int $id = 0): int
    {
        $db = $this->db();
        $brandId = (int) $data['brand_id'];
        $name = trim(preg_replace('/\s+/u', ' ', (string) $data['name']));
        $slug = slugify((string) (($data['slug'] ?? '') ?: $name), 'model');
        $base = $slug;
        for ($i = 2; $db->value('SELECT id FROM device_models WHERE brand_id = ? AND slug = ? AND id != ?', [$brandId, $slug, $id]); $i++) {
            $slug = "$base-$i";
        }
        $row = ['brand_id' => $brandId, 'name' => mb_substr($name, 0, 120), 'slug' => $slug,
            'aliases' => implode(', ', array_filter(array_map('trim', explode(',', (string) ($data['aliases'] ?? ''))), 'strlen')),
            'active' => !empty($data['active']) ? 1 : 0, 'sort' => (int) ($data['sort'] ?? 0), 'updated_at' => $db->now()];
        if ($id) {
            $db->update('device_models', $row, ['id' => $id]);
        } else {
            $row['created_at'] = $db->now();
            $id = $db->insert('device_models', $row);
        }
        $this->forget();
        return $id;
    }

    public function deleteModel(int $id): void
    {
        $this->db()->delete('product_models', ['model_id' => $id]);
        $this->db()->delete('device_models', ['id' => $id]);
        $this->forget();
    }

    /**
     * Toplu model ekleme. Her satır: "Marka; Model; diğer ad, diğer ad". Marka yoksa oluşturulur, var olan model atlanır.
     * @return array{added: int, skipped: int, brands: int}
     */
    public function bulkAdd(string $text): array
    {
        $added = $skipped = $brands = 0;
        $db = $this->db();
        foreach (preg_split('/\R/u', $text) as $line) {
            $parts = array_map('trim', preg_split('/[;\t]/u', $line));
            if (count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
                continue;
            }
            [$brandName, $modelName] = $parts;
            $bslug = slugify($brandName, 'marka');
            $brandId = (int) $db->value('SELECT id FROM brands WHERE slug = ?', [$bslug]);
            if (!$brandId) {
                $brandId = $db->insert('brands', ['name' => mb_substr($brandName, 0, 120), 'slug' => $bslug, 'description' => '', 'active' => 1,
                    'created_at' => $db->now(), 'updated_at' => $db->now()]);
                $this->app->events()->dispatch('brand.saved', ['id' => $brandId]);
                $brands++;
            }
            if ($db->value('SELECT id FROM device_models WHERE brand_id = ? AND slug = ?', [$brandId, slugify($modelName, 'model')])) {
                $skipped++;
                continue;
            }
            $this->saveModel(['brand_id' => $brandId, 'name' => $modelName, 'aliases' => $parts[2] ?? '', 'active' => 1]);
            $added++;
        }
        return ['added' => $added, 'skipped' => $skipped, 'brands' => $brands];
    }

    public static function normalize(string $s): string
    {
        $s = tr_lower($s);
        $s = preg_replace('/[\-_\/\.,()+]+/u', ' ', $s);
        return ' ' . trim(preg_replace('/\s+/u', ' ', $s)) . ' ';
    }

    /**
     * Ürün adı ve model alanından otomatik eşleştirme.
     * Kural: ürün metninde markanın adı geçmeli (ya da ürünün markası o marka olmalı) ve modelin adı/diğer adı
     * tam kelime olarak geçmeli. "S7" ve "S7 MaxV" ikisi de geçiyorsa yalnızca uzun olan eşlenir.
     * Daha önce reddedilen eşleşmeler geri eklenmez.
     * @param list<int>|null $productIds null: tüm ürünler
     */
    public function autoMatch(?array $productIds = null): int
    {
        $db = $this->db();
        $byBrand = [];
        foreach ($db->all('SELECT d.id, d.name, d.aliases, d.brand_id, b.name AS brand_name FROM device_models d JOIN brands b ON b.id = d.brand_id WHERE d.active = 1') as $m) {
            $needles = array_filter(array_map(fn($x) => trim(self::normalize($x)), array_merge([$m['name']], explode(',', (string) $m['aliases']))), 'strlen');
            $byBrand[(int) $m['brand_id']]['name'] = trim(self::normalize($m['brand_name']));
            $byBrand[(int) $m['brand_id']]['models'][(int) $m['id']] = array_values(array_unique($needles));
        }
        if (!$byBrand) {
            return 0;
        }
        $sql = 'SELECT id, name, model, brand_id FROM products';
        if ($productIds !== null) {
            if (!$productIds) {
                return 0;
            }
            $sql .= ' WHERE id IN (' . implode(',', array_map('intval', $productIds)) . ')';
        }
        $added = 0;
        foreach ($db->all($sql) as $p) {
            $hay = self::normalize($p['name'] . ' ' . $p['model']);
            $found = [];
            foreach ($byBrand as $brandId => $brand) {
                if ((int) $p['brand_id'] !== $brandId && !str_contains($hay, ' ' . $brand['name'] . ' ')) {
                    continue;
                }
                $hits = [];
                foreach ($brand['models'] as $modelId => $needles) {
                    foreach ($needles as $n) {
                        $pos = mb_strpos($hay, ' ' . $n . ' ');
                        if ($pos !== false) {
                            $hits[$modelId] = [$pos, $pos + mb_strlen($n) + 1];
                            break;
                        }
                    }
                }
                // başka bir eşleşmenin içinde kalan kısa model adlarını at (S7 ⊂ S7 MaxV)
                foreach ($hits as $id => [$a, $b]) {
                    foreach ($hits as $id2 => [$a2, $b2]) {
                        if ($id !== $id2 && $a2 <= $a && $b2 >= $b && ($b2 - $a2) > ($b - $a)) {
                            continue 2;
                        }
                    }
                    $found[] = $id;
                }
            }
            if ($found) {
                $added += $this->addLinks((int) $p['id'], $found, 'auto');
            }
        }
        $this->forget();
        return $added;
    }

    public function forget(): void
    {
        $this->app->cache()->forget('compat.selector');
    }
}
