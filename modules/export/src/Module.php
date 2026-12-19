<?php
declare(strict_types=1);

namespace Sp\Modules\Export;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('export', fn() => new Export($app));
        $ev = $app->events();
        $ev->on('catalog.product_form.panels', function (array $panels, array $ctx) use ($app) {
            $id = (int) ($ctx['product']['id'] ?? 0);
            $panels[] = $app->view()->render('export::admin/product-panel', ['x' => $id ? $app->container->get('export')->product($id) : null]);
            return $panels;
        });
        $ev->on('catalog.product_form.saved', function (array $p) use ($app) {
            /** @var Request $r */
            $r = $p['request'];
            if ($r->input('export_form')) {
                $app->container->get('export')->saveProduct((int) $p['id'], (array) $r->input('export', []));
            }
        });
        $ev->on('product.deleted', fn(array $p) => $app->db()->delete('product_export', ['product_id' => (int) $p['id']]));
        $ev->on('shop.admin.order_panels', function (array $panels, array $ctx) use ($app) {
            $ship = json_decode((string) $ctx['order']['shipping_address'], true) ?: [];
            $country = strtoupper((string) ($ship['country'] ?? 'TR'));
            if ($country !== '' && $country !== 'TR') {
                $panels[] = $app->view()->render('export::admin/order-panel', ['o' => $ctx['order'], 'country' => $country,
                    'lines' => $app->container->get('export')->customsLines((int) $ctx['order']['id'])]);
            }
            return $panels;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/ihracat', ['auth', 'perm:export.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('export.index');
            $r->post('/ayarlar', [AdminController::class, 'settings']);
            $r->post('/bolge', [AdminController::class, 'saveZone']);
            $r->post('/bolge/{id:int}/sil', [AdminController::class, 'deleteZone']);
            $r->get('/gumruk/{id:int}', [AdminController::class, 'customs']);
            $r->get('/eksikler', [AdminController::class, 'missing']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Mikro ihracat', 'url' => '/yonetim/ihracat', 'icon' => 'globe', 'permission' => 'export.manage', 'order' => 17, 'group' => 'Entegrasyonlar']];
    }
}
