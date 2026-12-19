<?php
declare(strict_types=1);

namespace Sp\Modules\Buyback;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('buyback', fn() => new Buyback($app));
        $app->events()->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $n = (int) $app->db()->value("SELECT COUNT(*) FROM bb_requests WHERE status = 'new'");
            if ($n) {
                $cards[] = ['label' => 'Yeni robot alım talebi', 'value' => (string) $n, 'url' => '/yonetim/robotunu-sat', 'tone' => 'warn', 'hint' => 'Teklif verin', 'order' => 5];
            }
            return $cards;
        });
        $app->events()->on('storefront.sitemap_urls', function (array $urls) {
            $urls[] = [url('/robotunu-sat'), '', '0.7'];
            return $urls;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/robotunu-sat', [StoreController::class, 'form']);
        $r->post('/robotunu-sat', [StoreController::class, 'submit'])->middleware('throttle:6,600');
        $r->get('/robotunu-sat/talep/{token}', [StoreController::class, 'request']);
        $r->post('/robotunu-sat/talep/{token}', [StoreController::class, 'answer'])->middleware('throttle:10,600');
        $r->group('/yonetim/robotunu-sat', ['auth', 'perm:buyback.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('buyback.index');
            $r->get('/talep/{id:int}', [AdminController::class, 'show']);
            $r->post('/talep/{id:int}', [AdminController::class, 'update']);
            $r->get('/dosya/{id:int}', [AdminController::class, 'file']);
            $r->get('/modeller', [AdminController::class, 'models']);
            $r->post('/modeller', [AdminController::class, 'saveModel']);
            $r->post('/modeller/aktar', [AdminController::class, 'import']);
            $r->get('/modeller/disari-aktar', [AdminController::class, 'export']);
            $r->get('/ayarlar', [AdminController::class, 'policy']);
            $r->post('/ayarlar', [AdminController::class, 'savePolicy']);
        });
    }

    public function install(App $app): void
    {
        if (!(int) $app->db()->value('SELECT COUNT(*) FROM bb_models')) {
            $app->container->get('buyback')->seed();
        }
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Robotunu sat', 'url' => '/yonetim/robotunu-sat', 'icon' => 'redirect', 'permission' => 'buyback.manage', 'order' => 13, 'group' => 'Satış'],
        ];
    }
}
