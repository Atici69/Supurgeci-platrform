<?php
declare(strict_types=1);

namespace Sp\Modules\Ai;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('ai.writer', fn() => new Writer($app));
        // Ürün düzenleme ekranında "yapay zekayla yaz" kutusu
        $app->events()->on('catalog.product_form.panels', function (array $panels, array $ctx) use ($app) {
            $p = $ctx['product'] ?? null;
            if (!empty($p['id']) && $app->auth()->can('ai.use')) {
                $panels[] = $app->view()->render('ai::admin/product-panel', ['p' => $p, 'configured' => $app->container->get('ai.writer')->configured()]);
            }
            return $panels;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim', ['auth', 'perm:ai.use'], function (Router $r) {
            $r->get('/yapay-zeka', [AdminController::class, 'index'])->name('ai.index');
            $r->post('/yapay-zeka/ayarlar', [AdminController::class, 'settings']);
            $r->post('/yapay-zeka/metin', [AdminController::class, 'campaign'])->middleware('throttle:20,60');
            $r->post('/yapay-zeka/urun/{id:int}', [AdminController::class, 'product'])->middleware('throttle:20,60');
            $r->post('/yapay-zeka/urun/{id:int}/kaydet', [AdminController::class, 'saveProduct']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Yapay zeka metinleri', 'url' => '/yonetim/yapay-zeka', 'icon' => 'file', 'permission' => 'ai.use', 'order' => 51, 'group' => 'Pazarlama']];
    }
}
