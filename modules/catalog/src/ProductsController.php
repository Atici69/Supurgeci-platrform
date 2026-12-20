<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Media\MediaController;
use Sp\Modules\Media\MediaException;
use Sp\Modules\System\AdminController;

final class ProductsController extends AdminController
{
    private function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    public function index(Request $r): Response
    {
        $f = [
            'q' => $r->str('q'),
            'category' => $r->int('kategori'),
            'brand' => $r->int('marka') ?: null,
            'active' => match ($r->str('durum')) { 'aktif' => true, 'pasif' => false, default => null },
            'missing_images' => $r->str('gorsel') === 'yok',
            'condition' => $r->str('kondisyon'),
            'sort' => $r->str('sirala', 'yeni'),
        ];
        $result = $this->catalog()->query(array_filter($f, fn($v) => $v !== null && $v !== '' && $v !== 0 && $v !== false) + ['active' => $f['active']], $r->int('sayfa', 1), 50);
        if ($r->str('stok') === 'yok') {
            $result = $this->outOfStock($r);
        }
        return $this->page('catalog::admin/products', 'Ürünler', $result + [
            'filters' => $r->query,
            'categories' => $this->catalog()->categoryOptions(),
            'brands' => $this->app->db()->all('SELECT id, name FROM brands ORDER BY name'),
            'media' => $this->app->container->get('media'),
        ]);
    }

    public function missingImages(Request $r): Response
    {
        $result = $this->catalog()->query(['missing_images' => true, 'active' => null, 'sort' => 'yeni'], $r->int('sayfa', 1), 100);
        return $this->page('catalog::admin/missing', 'Görseli eksik ürünler', $result);
    }

    /** Görseli eksik ürünlere "ürün no;adres" satırlarıyla adresten fotoğraf ekler. */
    public function fetchImages(Request $r): Response
    {
        $lines = ImageFetcher::parse((string) $r->input('lines', ''));
        if (!$lines) {
            return $this->redirect('/yonetim/urunler/eksik-gorsel', 'Satır bulunamadı. Her satıra "ürün no;https://… adres" yazın.', 'error');
        }
        @set_time_limit(300);
        $res = (new ImageFetcher($this->app))->apply($lines, (int) ($this->app->auth()->id() ?? 0));
        Activity::log('catalog.fetch_images', 'product', 0, ['products' => $res['products'], 'images' => $res['images']]);
        $msg = $res['products'] . ' ürüne ' . $res['images'] . ' fotoğraf eklendi.';
        if ($res['failed']) {
            $msg .= ' Eklenemeyenler: ' . implode('; ', array_slice($res['failed'], 0, 8)) . (count($res['failed']) > 8 ? '…' : '');
        }
        return $this->redirect('/yonetim/urunler/eksik-gorsel', $msg, $res['products'] ? 'success' : 'error');
    }

    public function create(Request $r): Response
    {
        return $this->form(null);
    }

    public function edit(Request $r): Response
    {
        $p = $this->catalog()->find((int) $r->param('id'));
        return $p ? $this->form($p) : $this->redirect('/yonetim/urunler', 'Ürün bulunamadı.', 'error');
    }

    public function store(Request $r): Response
    {
        [$data, $errors] = $this->input($r, null);
        if ($errors) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect('/yonetim/urunler/yeni', implode(' ', $errors), 'error');
        }
        $id = $this->catalog()->save($data);
        $this->app->events()->dispatch('catalog.product_form.saved', ['id' => $id, 'request' => $r]);
        $this->storeImages($r, $id);
        Activity::log('product.create', 'product', $id, ['sku' => $data['sku'], 'name' => $data['name']]);
        $this->app->session()->clearOld();
        return $this->redirect("/yonetim/urunler/$id", 'Ürün oluşturuldu.');
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $before = $this->catalog()->find($id);
        if (!$before) {
            return $this->redirect('/yonetim/urunler', 'Ürün bulunamadı.', 'error');
        }
        [$data, $errors] = $this->input($r, $id);
        if ($errors) {
            return $this->redirect("/yonetim/urunler/$id", implode(' ', $errors), 'error');
        }
        $this->catalog()->save($data, $id);
        $this->app->events()->dispatch('catalog.product_form.saved', ['id' => $id, 'request' => $r]);
        $after = $this->app->db()->first('SELECT slug, price FROM products WHERE id = ?', [$id]);
        if ($after && $after['slug'] !== $before['slug']) {
            $this->app->events()->dispatch('product.slug_changed', ['id' => $id, 'old' => $before['slug'], 'new' => $after['slug']]);
        }
        $this->storeImages($r, $id);
        Activity::log('product.update', 'product', $id, ['price' => [$before['price'], $data['price']], 'stock' => [$before['stock'], $data['stock'] ?? null]]);
        return $this->redirect("/yonetim/urunler/$id", 'Ürün kaydedildi.');
    }

    public function uploadImages(Request $r): Response
    {
        $id = (int) $r->param('id');
        $n = $this->storeImages($r, $id);
        return $this->redirect("/yonetim/urunler/$id#gorseller", $n ? "$n görsel eklendi." : 'Görsel seçilmedi.', $n ? 'success' : 'error');
    }

    public function removeImage(Request $r): Response
    {
        $id = (int) $r->param('id');
        $this->app->db()->delete('product_images', ['id' => (int) $r->param('imageId'), 'product_id' => $id]);
        $this->app->events()->dispatch('product.updated', ['id' => $id]);
        return $this->redirect("/yonetim/urunler/$id#gorseller", 'Görsel üründen kaldırıldı (medya kütüphanesinde duruyor).');
    }

    public function sortImages(Request $r): Response
    {
        $id = (int) $r->param('id');
        foreach ((array) $r->input('order', []) as $imgId => $sort) {
            $this->app->db()->update('product_images', ['sort' => (int) $sort], ['id' => (int) $imgId, 'product_id' => $id]);
        }
        return $this->redirect("/yonetim/urunler/$id#gorseller", 'Görsel sırası kaydedildi.');
    }

    public function destroy(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $this->app->db()->first('SELECT sku, name FROM products WHERE id = ?', [$id]);
        $this->catalog()->delete($id);
        Activity::log('product.delete', 'product', $id, (array) $p);
        return $this->redirect('/yonetim/urunler', 'Ürün silindi; eski adresi ürün listesine yönlendirildi.');
    }

    public function duplicate(Request $r): Response
    {
        $p = $this->catalog()->find((int) $r->param('id'));
        if (!$p) {
            return $this->redirect('/yonetim/urunler', 'Ürün bulunamadı.', 'error');
        }
        $data = array_diff_key($p, array_flip(['id', 'sku', 'slug', 'created_at', 'updated_at', 'views', 'sold_count', 'images', 'variants', 'brand_name', 'brand_slug', 'legacy_id']));
        $data['name'] = $p['name'] . ' (kopya)';
        $data['active'] = 0;
        $data['sku'] = '';
        $data['options'] = $p['options'];
        $newId = $this->catalog()->save($data);
        foreach ($p['images'] as $img) {
            $this->catalog()->attachImage($newId, (int) $img['media_id'], (string) $img['alt']);
        }
        Activity::log('product.duplicate', 'product', $newId, ['from' => $p['id']]);
        return $this->redirect("/yonetim/urunler/$newId", 'Ürün kopyalandı (pasif). Kontrol edip yayına alın.');
    }

    /** Toplu işlemler: aç/kapat, sil, fiyat %, kategori ata, öne çıkar. */
    public function bulk(Request $r): Response
    {
        $ids = array_values(array_filter(array_map('intval', (array) $r->input('ids', []))));
        if (!$ids) {
            return $this->redirect('/yonetim/urunler', 'Ürün seçilmedi.', 'error');
        }
        $db = $this->app->db();
        $in = implode(',', $ids);
        $action = $r->str('action');
        $n = count($ids);
        switch ($action) {
            case 'activate':
            case 'deactivate':
                $db->query("UPDATE products SET active = ?, updated_at = ? WHERE id IN ($in)", [$action === 'activate' ? 1 : 0, $db->now()]);
                $msg = "$n ürün " . ($action === 'activate' ? 'yayına alındı.' : 'yayından kaldırıldı.');
                break;
            case 'feature':
            case 'unfeature':
                $db->query("UPDATE products SET featured = ? WHERE id IN ($in)", [$action === 'feature' ? 1 : 0]);
                $msg = "$n ürün güncellendi.";
                break;
            case 'price':
                if (!$this->app->auth()->can('catalog.prices')) {
                    return $this->redirect('/yonetim/urunler', 'Toplu fiyat değiştirme yetkiniz yok.', 'error');
                }
                $pct = self::decimal($r->input('percent'));
                if ($pct === 0.0 || $pct < -90 || $pct > 500) {
                    return $this->redirect('/yonetim/urunler', 'Yüzde -90 ile 500 arasında olmalı.', 'error');
                }
                $factor = 1 + $pct / 100;
                $rows = $db->all("SELECT id, price FROM products WHERE id IN ($in) AND price_locked = 0");
                $db->transaction(function () use ($db, $rows, $factor) {
                    foreach ($rows as $row) {
                        $db->update('products', ['price' => round((float) $row['price'] * $factor, 2), 'updated_at' => $db->now()], ['id' => $row['id']]);
                    }
                });
                $msg = count($rows) . ' ürünün fiyatı %' . $pct . ' değişti' . (count($rows) < $n ? ' (fiyatı kilitli olanlar atlandı).' : '.');
                break;
            case 'lock':
            case 'unlock':
                $db->query("UPDATE products SET price_locked = ? WHERE id IN ($in)", [$action === 'lock' ? 1 : 0]);
                $msg = "$n ürünün fiyat kilidi " . ($action === 'lock' ? 'açıldı (XML güncellemesi fiyatı değiştirmez).' : 'kaldırıldı.');
                break;
            case 'category':
                $cid = $r->int('category_id');
                if (!$cid || !$db->value('SELECT id FROM categories WHERE id = ?', [$cid])) {
                    return $this->redirect('/yonetim/urunler', 'Kategori seçin.', 'error');
                }
                // eski ana kategorinin ek bağlantısı da kalkmalı; yoksa ürün eski kategoride de görünmeye devam eder
                foreach ($db->all("SELECT id, category_id FROM products WHERE id IN ($in)") as $row) {
                    if ((int) $row['category_id'] !== $cid) {
                        $db->query('DELETE FROM product_categories WHERE product_id = ? AND category_id = ?', [(int) $row['id'], (int) $row['category_id']]);
                    }
                }
                $db->query("UPDATE products SET category_id = ?, updated_at = ? WHERE id IN ($in)", [$cid, $db->now()]);
                $msg = "$n ürün kategoriye taşındı.";
                break;
            case 'delete':
                if (!$this->app->auth()->can('catalog.delete')) {
                    return $this->redirect('/yonetim/urunler', 'Silme yetkiniz yok.', 'error');
                }
                foreach ($ids as $id) {
                    $this->catalog()->delete($id);
                }
                $msg = "$n ürün silindi.";
                break;
            default:
                return $this->redirect('/yonetim/urunler', 'İşlem seçin.', 'error');
        }
        $this->catalog()->flush();
        foreach ($ids as $id) {
            if ($action !== 'delete') {
                $this->app->events()->dispatch('product.updated', ['id' => $id]);
            }
        }
        Activity::log('product.bulk.' . $action, 'product', 0, ['ids' => $ids, 'percent' => $r->str('percent')]);
        return $this->redirectBack($r, $msg);
    }

    private function redirectBack(Request $r, string $msg): Response
    {
        $this->app->session()->flash($msg);
        return $this->back($r, '/yonetim/urunler');
    }

    /** @param array<string, mixed>|null $p */
    private function form(?array $p): Response
    {
        return $this->page('catalog::admin/product-form', $p ? $p['name'] : 'Yeni ürün', [
            'p' => $p,
            'categories' => $this->catalog()->categoryOptions(),
            'brands' => $this->app->db()->all('SELECT id, name FROM brands ORDER BY name'),
            'media' => $this->app->container->get('media'),
            'conditions' => Catalog::CONDITIONS,
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function input(Request $r, ?int $id): array
    {
        $errors = $this->validate($r, ['name' => 'required|max:255', 'price' => 'required|numeric', 'sku' => 'max:80'],
            ['name' => 'Ürün adı', 'price' => 'Fiyat', 'sku' => 'Stok kodu']);
        $sku = $r->str('sku');
        if ($sku !== '' && $this->app->db()->value('SELECT id FROM products WHERE sku = ? AND id != ?', [$sku, $id ?? 0])) {
            $errors['sku'] = 'Bu stok kodu başka bir üründe kullanılıyor.';
        }
        $price = self::decimal($r->input('price'));
        $compare = self::decimal($r->input('compare_price'));
        if ($compare > 0 && $compare <= $price) {
            $errors['compare_price'] = 'Üstü çizili fiyat satış fiyatından yüksek olmalı (ya da boş bırakın).';
        }
        $specs = [];
        foreach ((array) $r->input('specs', []) as $s) {
            if (is_array($s) && trim((string) ($s['k'] ?? '')) !== '') {
                $specs[] = ['k' => mb_substr(trim((string) $s['k']), 0, 80), 'v' => mb_substr(trim((string) ($s['v'] ?? '')), 0, 300)];
            }
        }
        $options = [];
        foreach ((array) $r->input('options', []) as $o) {
            if (is_array($o) && trim((string) ($o['name'] ?? '')) !== '') {
                $options[] = ['name' => trim((string) $o['name']), 'values' => array_values(array_filter(array_map('trim', explode(',', (string) ($o['values'] ?? ''))), 'strlen'))];
            }
        }
        $variants = [];
        foreach ((array) $r->input('variants', []) as $v) {
            if (!is_array($v)) {
                continue;
            }
            $variants[] = ['id' => (int) ($v['id'] ?? 0), 'sku' => trim((string) ($v['sku'] ?? '')), 'options' => (array) json_decode((string) ($v['options'] ?? '{}'), true),
                'price' => self::decimal($v['price'] ?? 0), 'compare_price' => self::decimal($v['compare_price'] ?? 0), 'stock' => (int) ($v['stock'] ?? 0),
                'barcode' => trim((string) ($v['barcode'] ?? '')), 'active' => !empty($v['active'])];
        }
        // "Varyantları oluştur" düğmesi: seçeneklerin tüm birleşimleri, mevcutlar korunur
        if ($r->str('generate_variants') === '1' && $options) {
            $existing = [];
            foreach ($variants as $v) {
                $existing[json_encode($v['options'], JSON_UNESCAPED_UNICODE)] = $v;
            }
            $variants = [];
            foreach (Catalog::combinations($options) as $combo) {
                $key = json_encode($combo, JSON_UNESCAPED_UNICODE);
                $variants[] = $existing[$key] ?? ['options' => $combo, 'price' => 0, 'compare_price' => 0, 'stock' => 0, 'sku' => '', 'barcode' => '', 'active' => true];
            }
        }
        $brandId = $r->int('brand_id');
        if ($brandId === 0 && $r->str('new_brand') !== '') {
            $brandId = $this->brandId($r->str('new_brand'));
        }
        $data = [
            'name' => $r->str('name'), 'sku' => $sku, 'barcode' => $r->str('barcode'), 'slug' => $r->str('slug'), 'model' => $r->str('model'),
            'brand_id' => $brandId, 'category_id' => $r->int('category_id'), 'category_ids' => array_map('intval', (array) $r->input('category_ids', [])),
            'short_description' => mb_substr($r->str('short_description'), 0, 500), 'description' => (string) ($r->post['description'] ?? ''),
            'price' => $price, 'compare_price' => $compare, 'cost' => self::decimal($r->input('cost')), 'vat_rate' => in_array($r->int('vat_rate', 20), [0, 1, 10, 20], true) ? $r->int('vat_rate', 20) : 20,
            'stock' => $r->int('stock'), 'track_stock' => $r->input('track_stock') ? 1 : 0, 'allow_backorder' => $r->input('allow_backorder') ? 1 : 0,
            'item_condition' => $r->str('item_condition', 'new'), 'warranty_months' => max(0, $r->int('warranty_months', 24)),
            'weight' => self::decimal($r->input('weight')), 'desi' => self::decimal($r->input('desi')),
            'active' => $r->input('active') ? 1 : 0, 'featured' => $r->input('featured') ? 1 : 0, 'sort' => $r->int('sort'),
            'seo_title' => mb_substr($r->str('seo_title'), 0, 190), 'seo_description' => mb_substr($r->str('seo_description'), 0, 320),
            'price_locked' => $r->input('price_locked') ? 1 : 0, 'specs' => $specs, 'options' => $options, 'variants' => $variants,
        ];
        return [$data, $errors];
    }

    private function storeImages(Request $r, int $productId): int
    {
        $n = 0;
        foreach (MediaController::normalizeFiles($r->files['images'] ?? []) as $f) {
            try {
                $m = $this->app->container->get('media')->storeUpload($f, $this->app->auth()->id(), $r->str('name'));
                $this->catalog()->attachImage($productId, (int) $m['id'], $r->str('name'));
                $n++;
            } catch (MediaException $e) {
                $this->app->session()->flash(($f['name'] ?? '') . ': ' . $e->getMessage(), 'error');
            }
        }
        if ($n) {
            $this->app->events()->dispatch('product.updated', ['id' => $productId]);
        }
        return $n;
    }

    private function brandId(string $name): int
    {
        $slug = slugify($name);
        $id = (int) $this->app->db()->value('SELECT id FROM brands WHERE slug = ?', [$slug]);
        if (!$id) {
            $id = $this->app->db()->insert('brands', ['name' => $name, 'slug' => $slug, 'description' => '', 'active' => 1, 'created_at' => $this->app->db()->now(), 'updated_at' => $this->app->db()->now()]);
            $this->app->events()->dispatch('brand.saved', ['id' => $id]);
        }
        return $id;
    }

    /** @return array<string, mixed> */
    private function outOfStock(Request $r): array
    {
        $ids = array_map('intval', array_column($this->app->db()->all('SELECT id FROM products WHERE track_stock = 1 AND stock <= 0 AND allow_backorder = 0'), 'id'));
        return $this->catalog()->query(['ids' => $ids ?: [0], 'active' => null, 'sort' => 'yeni'], $r->int('sayfa', 1), 50);
    }
}
