<?php
declare(strict_types=1);

namespace Sp\Modules\Compat;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

/** Yönetim: Katalog › Parça bulucu (cihaz modelleri ve uyumluluk) */
final class AdminController extends BaseAdmin
{
    private function compat(): Compat
    {
        return $this->app->container->get('compat');
    }

    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $brands = [];
        foreach ($db->all('SELECT b.id, b.name, b.slug FROM brands b WHERE EXISTS (SELECT 1 FROM device_models d WHERE d.brand_id = b.id) ORDER BY b.sort, b.name') as $b) {
            $b['models'] = $this->compat()->models((int) $b['id'], false);
            $brands[] = $b;
        }
        return $this->page('compat::admin/index', 'Parça bulucu', [
            'brands' => $brands,
            'allBrands' => $db->all('SELECT id, name FROM brands ORDER BY name'),
            'autoCount' => (int) $db->value("SELECT COUNT(*) FROM product_models WHERE source = 'auto' AND rejected = 0"),
            'linkCount' => (int) $db->value('SELECT COUNT(*) FROM product_models WHERE rejected = 0'),
            'unlinked' => (int) $db->value('SELECT COUNT(*) FROM products p WHERE p.active = 1 AND NOT EXISTS (SELECT 1 FROM product_models pm WHERE pm.product_id = p.id AND pm.rejected = 0)'),
        ]);
    }

    public function form(Request $r): Response
    {
        $id = (int) $r->param('id');
        $m = $this->app->db()->first('SELECT d.*, b.name AS brand_name, b.slug AS brand_slug FROM device_models d JOIN brands b ON b.id = d.brand_id WHERE d.id = ?', [$id]);
        if (!$m) {
            return $this->redirect('/yonetim/parca-bulucu', 'Model bulunamadı.', 'error');
        }
        $products = $this->app->db()->all('SELECT p.id, p.name, p.sku, p.active, pm.source FROM product_models pm JOIN products p ON p.id = pm.product_id
            WHERE pm.model_id = ? AND pm.rejected = 0 ORDER BY p.name', [$id]);
        $q = trim($r->str('q'));
        $results = [];
        if ($q !== '') {
            $linked = array_map('intval', array_column($products, 'id'));
            $results = array_values(array_filter($this->app->container->get('catalog')->query(['q' => $q, 'active' => null], 1, 60)['rows'],
                fn($p) => !in_array((int) $p['id'], $linked, true)));
        }
        return $this->page('compat::admin/model-form', $m['brand_name'] . ' ' . $m['name'], [
            'm' => $m, 'products' => $products, 'q' => $q, 'results' => $results, 'allBrands' => $this->app->db()->all('SELECT id, name FROM brands ORDER BY name'),
        ]);
    }

    public function save(Request $r): Response
    {
        $id = $r->int('id');
        $brandId = $r->int('brand_id');
        if ($r->str('new_brand') !== '') {
            $brandId = $this->brandByName($r->str('new_brand'));
        }
        if (!$brandId || $r->str('name') === '') {
            return $this->redirect($id ? "/yonetim/parca-bulucu/$id" : '/yonetim/parca-bulucu', 'Marka ve model adı gerekli.', 'error');
        }
        if (!$id && $this->app->db()->value('SELECT id FROM device_models WHERE brand_id = ? AND slug = ?', [$brandId, slugify($r->str('name'), 'model')])) {
            return $this->redirect('/yonetim/parca-bulucu', 'Bu model zaten listede.', 'error');
        }
        $id = $this->compat()->saveModel(['brand_id' => $brandId, 'name' => $r->str('name'), 'slug' => $r->str('slug'), 'aliases' => $r->str('aliases'),
            'active' => $id ? $r->input('active') : 1, 'sort' => $r->int('sort')], $id);
        $added = $r->input('match') ? $this->compat()->autoMatch() : 0;
        Activity::log('compat.model.save', 'device_model', $id, ['name' => $r->str('name')]);
        return $this->redirect("/yonetim/parca-bulucu/$id", 'Model kaydedildi.' . ($added ? " Ürün adlarından $added yeni eşleşme bulundu." : ''));
    }

    public function destroy(Request $r): Response
    {
        $id = (int) $r->param('id');
        $this->compat()->deleteModel($id);
        Activity::log('compat.model.delete', 'device_model', $id);
        return $this->redirect('/yonetim/parca-bulucu', 'Model ve uyumluluk kayıtları silindi.');
    }

    public function bulk(Request $r): Response
    {
        $res = $this->compat()->bulkAdd((string) ($r->post['lines'] ?? ''));
        $matched = $res['added'] ? $this->compat()->autoMatch() : 0;
        Activity::log('compat.model.bulk', 'device_model', 0, $res);
        return $this->redirect('/yonetim/parca-bulucu', sprintf('%d model eklendi, %d zaten vardı%s%s.', $res['added'], $res['skipped'],
            $res['brands'] ? ", {$res['brands']} yeni marka oluşturuldu" : '', $matched ? ", ürün adlarından $matched eşleşme bulundu" : ''));
    }

    public function match(Request $r): Response
    {
        $n = $this->compat()->autoMatch();
        Activity::log('compat.automatch', 'device_model', 0, ['added' => $n]);
        return $this->redirect('/yonetim/parca-bulucu', $n ? "Ürün adlarından $n yeni eşleşme bulundu. Kontrol etmek için 'Otomatik eşleşmeler'e bakabilirsiniz." : 'Yeni eşleşme bulunmadı.');
    }

    /** Ürün adlarından bulunan modelleri (en az 2 ürünü olanlar) model listesine ekler ve eşleştirir. */
    public function importModels(Request $r): Response
    {
        $res = $this->app->container->get('compat.assistant')->importModels(2);
        Activity::log('compat.import_models', 'device_model', 0, $res);
        return $this->redirect('/yonetim/parca-bulucu', $res['models'] || $res['links']
            ? "Ürün adlarından {$res['models']} model eklendi, {$res['links']} ürün bağlandı. Yanlış olanları modelin sayfasından kapatabilir ya da silebilirsiniz."
            : 'Eklenecek yeni model bulunamadı.');
    }

    public function addProducts(Request $r): Response
    {
        $id = (int) $r->param('id');
        $n = $this->compat()->addProducts($id, array_map('intval', (array) $r->input('ids', [])));
        return $this->redirect("/yonetim/parca-bulucu/$id", "$n ürün bu modele bağlandı.");
    }

    public function removeProduct(Request $r): Response
    {
        $id = (int) $r->param('id');
        $this->compat()->removeProduct($id, (int) $r->param('productId'));
        return $this->redirect("/yonetim/parca-bulucu/$id", 'Ürün bu modelden çıkarıldı.');
    }

    /** Otomatik eşleşmelerin kontrolü: onayla (elle girilmiş sayılır) veya reddet */
    public function review(Request $r): Response
    {
        $rows = $this->app->db()->all("SELECT pm.id, p.id AS product_id, p.name AS product_name, d.name AS model_name, b.name AS brand_name
            FROM product_models pm JOIN products p ON p.id = pm.product_id JOIN device_models d ON d.id = pm.model_id JOIN brands b ON b.id = d.brand_id
            WHERE pm.source = 'auto' AND pm.rejected = 0 ORDER BY b.name, d.name, p.name LIMIT 500");
        return $this->page('compat::admin/review', 'Otomatik eşleşmeler', ['rows' => $rows]);
    }

    public function decide(Request $r): Response
    {
        $ids = array_values(array_filter(array_map('intval', (array) $r->input('ids', []))));
        $reject = $r->str('action') === 'reject';
        if ($r->str('action') === 'approve_all') {
            $this->app->db()->query("UPDATE product_models SET source = 'manual' WHERE source = 'auto' AND rejected = 0");
        } elseif ($ids) {
            $this->app->db()->query('UPDATE product_models SET ' . ($reject ? 'rejected = 1' : "source = 'manual'") . ' WHERE id IN (' . implode(',', $ids) . ") AND source = 'auto'");
        }
        $this->compat()->forget();
        return $this->redirect('/yonetim/parca-bulucu/otomatik', $reject ? 'Seçilen eşleşmeler kaldırıldı.' : 'Eşleşmeler onaylandı.');
    }

    private function brandByName(string $name): int
    {
        $db = $this->app->db();
        $slug = slugify($name, 'marka');
        $id = (int) $db->value('SELECT id FROM brands WHERE slug = ?', [$slug]);
        if (!$id) {
            $id = $db->insert('brands', ['name' => mb_substr($name, 0, 120), 'slug' => $slug, 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            $this->app->events()->dispatch('brand.saved', ['id' => $id]);
        }
        return $id;
    }
}
