<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('catalog', fn() => new Catalog($app));

        $ev = $app->events();
        // Medya silinmeden önce kullanım kontrolü
        $ev->on('media.usage', fn(int $n, array $ctx) => $n + (int) $app->db()->value('SELECT COUNT(*) FROM product_images WHERE media_id = ?', [$ctx['id']]));
        // Katalog değişince önbelleği temizle
        foreach (['product.created', 'product.updated', 'product.deleted', 'category.saved', 'brand.saved'] as $e) {
            $ev->on($e, fn() => $app->container->get('catalog')->flush(), 1);
        }
        // Silinen ürünün adresi kaybolmasın: kategorisine 301
        // tedarikçi güncellemesi kategori bağlantılarını yeniler: parça türleri yeniden atanır
        $ev->on('importer.finished', function () use ($app) {
            $layout = new CategoryLayout($app);
            if ($layout->applied()) {
                $layout->assignTypes();
            }
        });
        $ev->on('product.deleted', function (array $p) use ($app) {
            if (!empty($p['slug']) && !$app->db()->value('SELECT id FROM redirects WHERE source = ?', ['/urun/' . $p['slug']])) {
                $app->db()->insert('redirects', ['source' => '/urun/' . $p['slug'], 'target' => '/urunler', 'status' => 301, 'hits' => 0, 'created_at' => $app->db()->now()]);
            }
        });
        // Ürün adresi değişince eskisinden yönlendir
        $ev->on('product.slug_changed', function (array $p) use ($app) {
            $app->db()->delete('redirects', ['source' => '/urun/' . $p['new']]);
            if (!$app->db()->value('SELECT id FROM redirects WHERE source = ?', ['/urun/' . $p['old']])) {
                $app->db()->insert('redirects', ['source' => '/urun/' . $p['old'], 'target' => '/urun/' . $p['new'], 'status' => 301, 'hits' => 0, 'created_at' => $app->db()->now()]);
            }
        });

        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $db = $app->db();
            $cards[] = ['label' => 'Aktif ürün', 'value' => number_format((int) $db->value('SELECT COUNT(*) FROM products WHERE active = 1'), 0, ',', '.'), 'url' => '/yonetim/urunler', 'order' => 20];
            $missing = (int) $db->value('SELECT COUNT(*) FROM products p WHERE p.active = 1 AND NOT EXISTS (SELECT 1 FROM product_images pi WHERE pi.product_id = p.id)');
            $out = (int) $db->value('SELECT COUNT(*) FROM products WHERE active = 1 AND track_stock = 1 AND stock <= 0 AND allow_backorder = 0');
            $cards[] = ['label' => 'Görseli eksik ürün', 'value' => (string) $missing, 'url' => '/yonetim/urunler/eksik-gorsel', 'hint' => $missing ? 'Fotoğraf ekleyin' : 'Tamam', 'tone' => $missing ? 'warn' : 'ok', 'order' => 21];
            $cards[] = ['label' => 'Stokta olmayan', 'value' => (string) $out, 'url' => '/yonetim/urunler?stok=yok', 'tone' => $out ? 'warn' : 'ok', 'hint' => $out ? 'Satışa kapalı' : 'Tamam', 'order' => 22];
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim', ['auth'], function (Router $r) {
            $r->group('/urunler', ['perm:catalog.view'], function (Router $r) {
                $r->get('/', [ProductsController::class, 'index'])->name('admin.products');
                $r->get('/eksik-gorsel', [ProductsController::class, 'missingImages'])->name('admin.products.missing');
                $r->post('/eksik-gorsel', [ProductsController::class, 'fetchImages']);
                $r->get('/yeni', [ProductsController::class, 'create'])->middleware('perm:catalog.manage');
                $r->post('/yeni', [ProductsController::class, 'store'])->middleware('perm:catalog.manage');
                $r->get('/{id:int}', [ProductsController::class, 'edit']);
                $r->post('/{id:int}', [ProductsController::class, 'update'])->middleware('perm:catalog.manage');
                $r->post('/{id:int}/gorsel', [ProductsController::class, 'uploadImages'])->middleware('perm:catalog.manage');
                $r->post('/{id:int}/gorsel/{imageId:int}/sil', [ProductsController::class, 'removeImage'])->middleware('perm:catalog.manage');
                $r->post('/{id:int}/gorsel/sirala', [ProductsController::class, 'sortImages'])->middleware('perm:catalog.manage');
                $r->post('/{id:int}/sil', [ProductsController::class, 'destroy'])->middleware('perm:catalog.delete');
                $r->post('/{id:int}/kopyala', [ProductsController::class, 'duplicate'])->middleware('perm:catalog.manage');
                $r->post('/toplu', [ProductsController::class, 'bulk'])->middleware('perm:catalog.manage');
            });
            $r->group('/kategoriler', ['perm:catalog.manage'], function (Router $r) {
                $r->get('/', [CategoriesController::class, 'index'])->name('admin.categories');
                $r->get('/yeni', [CategoriesController::class, 'form']);
                $r->get('/{id:int}', [CategoriesController::class, 'form']);
                $r->post('/kaydet', [CategoriesController::class, 'save']);
                $r->post('/{id:int}/sil', [CategoriesController::class, 'destroy']);
            });
            $r->group('/urun-kontrol', ['perm:catalog.manage'], function (Router $r) {
                $r->get('/', [CheckController::class, 'index'])->name('admin.catalog_check');
                $r->post('/kategori', [CheckController::class, 'applyCategories']);
                $r->post('/duzen', [CheckController::class, 'applyLayout']);
                $r->post('/yayindan-kaldir', [CheckController::class, 'unpublish']);
                $r->post('/piyasa', [CheckController::class, 'applyMarket']);
                $r->post('/piyasa/geri-al', [CheckController::class, 'undoMarket']);
            });
            $r->group('/markalar', ['perm:catalog.manage'], function (Router $r) {
                $r->get('/', [BrandsController::class, 'index'])->name('admin.brands');
                $r->get('/yeni', [BrandsController::class, 'form']);
                $r->get('/{id:int}', [BrandsController::class, 'form']);
                $r->post('/kaydet', [BrandsController::class, 'save']);
                $r->post('/{id:int}/sil', [BrandsController::class, 'destroy']);
            });
        });

        // REST API v1
        $r->group('/api/v1', ['api:catalog:read'], function (Router $r) {
            $r->get('/products', [ApiController::class, 'products']);
            $r->get('/products/{id:int}', [ApiController::class, 'product']);
            $r->get('/categories', [ApiController::class, 'categories']);
            $r->get('/brands', [ApiController::class, 'brands']);
        });
        $r->group('/api/v1', ['api:catalog:write'], function (Router $r) {
            $r->post('/products', [ApiController::class, 'createProduct']);
            $r->put('/products/{id:int}', [ApiController::class, 'updateProduct']);
            $r->add(['PATCH', 'POST'], '/products/{id:int}/stock', [ApiController::class, 'updateStock']);
            $r->add(['PATCH', 'POST'], '/products/by-sku/{sku}/stock', [ApiController::class, 'updateStockBySku']);
        });
        $r->get('/api/v1', [ApiController::class, 'index'])->middleware('nocsrf');
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Ürünler', 'url' => '/yonetim/urunler', 'icon' => 'box', 'permission' => 'catalog.view', 'order' => 100, 'group' => 'Katalog'],
            ['label' => 'Kategoriler', 'url' => '/yonetim/kategoriler', 'icon' => 'folder', 'permission' => 'catalog.manage', 'order' => 110, 'group' => 'Katalog'],
            ['label' => 'Ürün kontrolü', 'url' => '/yonetim/urun-kontrol', 'icon' => 'check', 'permission' => 'catalog.manage', 'order' => 115, 'group' => 'Katalog'],
            ['label' => 'Markalar', 'url' => '/yonetim/markalar', 'icon' => 'tag', 'permission' => 'catalog.manage', 'order' => 120, 'group' => 'Katalog'],
        ];
    }

    public function install(App $app): void
    {
        // Süpürgeci'nin temel kategori iskeleti (gerçek ürünler içe aktarılınca dolar)
        $db = $app->db();
        if ((int) $db->value('SELECT COUNT(*) FROM categories') > 0) {
            return;
        }
        $tree = [
            'Robot Süpürgeler' => ['Robot Süpürge', 'Robot Süpürge ve Paspas', 'İstasyonlu Robot Süpürge'],
            'Dikey Süpürgeler' => ['Kablosuz Dikey Süpürge', 'Islak Kuru Süpürge'],
            'Şarjlı El Süpürgeleri' => [],
            'Yedek Parça ve Aksesuar' => ['Fırça ve Filtre', 'Paspas ve Bez', 'Toz Torbası', 'Batarya'],
            'İkinci El Robotlar' => [],
            'Küçük Ev Aletleri' => ['Airfryer', 'Hava Temizleyici'],
            'Mobilite' => ['Elektrikli Scooter', 'Elektrikli Bisiklet'],
        ];
        $i = 0;
        foreach ($tree as $parent => $children) {
            $pid = $db->insert('categories', ['parent_id' => 0, 'name' => $parent, 'slug' => slugify($parent), 'description' => '', 'sort' => $i++,
                'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            foreach ($children as $j => $child) {
                $db->insert('categories', ['parent_id' => $pid, 'name' => $child, 'slug' => slugify($child), 'description' => '', 'sort' => $j,
                    'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            }
        }
    }
}
