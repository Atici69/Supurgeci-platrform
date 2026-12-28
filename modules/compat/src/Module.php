<?php
declare(strict_types=1);

namespace Sp\Modules\Compat;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('compat', fn() => new Compat($app));
        $app->container->set('compat.assistant', fn() => new Assistant($app));
        $ev = $app->events();

        // Parça asistanı: mağaza sayfalarında sol altta "Parça asistanı" düğmesi ve sohbet kutusu
        $currentPath = '/';
        $ev->on('http.request', function (array $p) use (&$currentPath) {
            $currentPath = (string) $p['request']->path;
        });
        $ev->on('storefront.body_end', function (array $blocks) use ($app, &$currentPath) {
            $path = $currentPath;
            if (setting('compat.assistant', '1') !== '1' || setting('compat.assistant_widget', '1') !== '1'
                || preg_match('#^/(odeme|parca-asistani|hesap|yonetim)#', $path)) {
                return $blocks;
            }
            $blocks[] = $app->view()->render('compat::store/assistant', ['inline' => false, 'q' => '', 'answer' => null]);
            return $blocks;
        });

        // Ana sayfa bölümleri
        $ev->on('storefront.section_types', function (array $types) {
            $types['partfinder'] = 'Parça bulucu (marka ve model seçimi)';
            $types['partbrands'] = 'Markaya göre yedek parça kartları';
            return $types;
        });

        // Ürün formuna "Uyumlu modeller" paneli
        $ev->on('catalog.product_form.panels', function (array $panels, array $ctx) use ($app) {
            $selected = !empty($ctx['product']['id']) ? array_map('intval', array_column($app->container->get('compat')->modelsForProduct((int) $ctx['product']['id']), 'id')) : [];
            $panels[] = $app->view()->render('compat::admin/product-panel', [
                'groups' => $app->db()->all('SELECT d.id, d.name, b.name AS brand_name FROM device_models d JOIN brands b ON b.id = d.brand_id ORDER BY b.name, d.sort, d.name'),
                'selected' => $selected,
            ]);
            return $panels;
        });
        $ev->on('catalog.product_form.saved', function (array $p) use ($app) {
            /** @var Request $r */
            $r = $p['request'];
            if (!$r->input('compat_form')) {
                return;
            }
            // Yalnızca formda gösterilen durum ile seçilen arasındaki fark uygulanır; kayıt sırasında
            // ürün adından yeni bulunan otomatik eşleşmeler, yönetici onları hiç görmediği için silinmez.
            $c = $app->container->get('compat');
            $pid = (int) $p['id'];
            $shown = array_values(array_filter(array_map('intval', explode(',', $r->str('compat_shown')))));
            $selected = array_values(array_filter(array_map('intval', (array) $r->input('compat_models', []))));
            foreach (array_diff($shown, $selected) as $mid) {
                $c->removeProduct($mid, $pid);
            }
            foreach (array_diff($selected, $shown) as $mid) {
                $c->addProducts($mid, [$pid]);
            }
        });
        // Yeni/güncellenen ürünleri adlarından modellerle eşleştir (reddedilenler geri gelmez)
        $auto = function (array $p) use ($app) {
            if (setting('compat.auto_match', '1') === '1' && !empty($p['id'])) {
                $app->container->get('compat')->autoMatch([(int) $p['id']]);
            }
        };
        $ev->on('product.created', $auto, 50);
        $ev->on('product.updated', $auto, 50);
        $ev->on('product.deleted', function (array $p) use ($app) {
            $app->db()->delete('product_models', ['product_id' => (int) $p['id']]);
            $app->container->get('compat')->forget();
        });
        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Parça bulucu', 'fields' => [
                ['key' => 'compat.parts_category', 'label' => 'Yedek parça kategorisinin adresi (slug)', 'type' => 'text', 'help' => 'Varsayılan: yedek-parca-ve-aksesuar'],
                ['key' => 'compat.auto_match', 'label' => 'Ürün eklenince adından modelleri otomatik eşleştir (1: açık, 0: kapalı)', 'type' => 'text'],
                ['key' => 'compat.assistant', 'label' => 'Parça asistanı (1: açık, 0: kapalı)', 'type' => 'text', 'help' => 'Müşteri robotunun modelini yazar, uyan parçalar listelenir. Sayfası: /parca-asistani'],
                ['key' => 'compat.assistant_widget', 'label' => 'Parça asistanı düğmesi tüm sayfalarda sol altta görünsün (1: evet, 0: hayır)', 'type' => 'text'],
                ['key' => 'compat.assistant_ai', 'label' => 'Anlaşılamayan sorularda yapay zekadan yardım al (1: açık, 0: kapalı)', 'type' => 'text',
                    'help' => 'Varsayılan kapalı. Açılırsa yalnızca kurallarla modeli bulunamayan sorular, Yapay zeka metinleri ekranındaki anahtarla Anthropic\'e gönderilir (soru başına ücretli). Ürünler yine katalogdan seçilir.'],
            ]];
            return $sections;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/parca-bul', [FinderController::class, 'find'])->name('compat.find');
        $r->get('/parca-asistani', [AssistantController::class, 'page'])->name('compat.assistant');
        $r->get('/parca-asistani/sor', [AssistantController::class, 'ask'])->middleware('throttle:40,60');
        $r->get('/parca-asistani/liste', [AssistantController::class, 'list']);
        $r->get('/yedek-parca', [FinderController::class, 'brands'])->name('compat.brands');
        $r->get('/yedek-parca/{brand}', [FinderController::class, 'brand'])->name('compat.brand');
        $r->get('/yedek-parca/{brand}/{model}', [FinderController::class, 'model'])->name('compat.model');

        $r->group('/yonetim/parca-bulucu', ['auth', 'perm:compat.manage'], function (Router $r) {
            $r->get('/', [AdminController::class, 'index'])->name('admin.compat');
            $r->post('/kaydet', [AdminController::class, 'save']);
            $r->post('/toplu', [AdminController::class, 'bulk']);
            $r->post('/eslestir', [AdminController::class, 'match']);
            $r->post('/modelleri-al', [AdminController::class, 'importModels']);
            $r->get('/otomatik', [AdminController::class, 'review']);
            $r->post('/otomatik', [AdminController::class, 'decide']);
            $r->get('/{id:int}', [AdminController::class, 'form']);
            $r->post('/{id:int}/sil', [AdminController::class, 'destroy']);
            $r->post('/{id:int}/urun-ekle', [AdminController::class, 'addProducts']);
            $r->post('/{id:int}/urun/{productId:int}/cikar', [AdminController::class, 'removeProduct']);
        });

        // REST API: aktarım araçları uyumluluğu buradan yazar
        $r->group('/api/v1', ['api:catalog:read'], function (Router $r) use ($app) {
            $r->get('/device-models', fn(Request $q) => Response::json(['data' => $app->db()->all('SELECT d.id, d.name, d.slug, d.aliases, d.active, b.id AS brand_id, b.name AS brand
                FROM device_models d JOIN brands b ON b.id = d.brand_id ORDER BY b.name, d.sort, d.name')]));
            $r->get('/products/{id:int}/models', fn(Request $q) => Response::json(['data' => $app->container->get('compat')->modelsForProduct((int) $q->param('id'))]));
        });
        $r->group('/api/v1', ['api:catalog:write'], function (Router $r) use ($app) {
            $r->put('/products/{id:int}/models', function (Request $q) use ($app) {
                $id = (int) $q->param('id');
                if (!$app->db()->value('SELECT id FROM products WHERE id = ?', [$id])) {
                    return Response::json(['error' => 'Ürün bulunamadı.'], 404);
                }
                $ids = array_map('intval', (array) ($q->json()['model_ids'] ?? []));
                $app->container->get('compat')->setProductModels($id, $ids, 'import');
                return Response::json(['data' => $app->container->get('compat')->modelsForProduct($id)]);
            });
        });
    }

    public function install(App $app): void
    {
        // Ana sayfaya: slider'ın hemen altına parça bulucu, kategori vitrininin altına marka kartları
        $db = $app->db();
        if (!$db->tableExists('home_sections') || $db->value("SELECT id FROM home_sections WHERE type IN ('partfinder', 'partbrands')")) {
            return;
        }
        foreach (['partfinder' => ['hero', 'Robotunuza uygun parçayı bulun'], 'partbrands' => ['categories', 'Markaya göre yedek parça']] as $type => [$after, $title]) {
            $sort = (int) $db->value('SELECT sort FROM home_sections WHERE type = ? ORDER BY sort LIMIT 1', [$after]);
            $db->query('UPDATE home_sections SET sort = sort + 1 WHERE sort > ?', [$sort]);
            $db->insert('home_sections', ['type' => $type, 'title' => $title, 'config' => '{}', 'sort' => $sort + 1, 'active' => 1]);
        }
    }

    public function uninstall(App $app): void
    {
        if ($app->db()->tableExists('home_sections')) {
            $app->db()->query("DELETE FROM home_sections WHERE type IN ('partfinder', 'partbrands')");
        }
    }

    public function adminMenu(): array
    {
        return [['label' => 'Parça bulucu', 'url' => '/yonetim/parca-bulucu', 'icon' => 'search', 'permission' => 'compat.manage', 'order' => 140, 'group' => 'Katalog']];
    }
}
