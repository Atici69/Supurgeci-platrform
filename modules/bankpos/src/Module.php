<?php
declare(strict_types=1);

namespace Sp\Modules\Bankpos;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('banks', fn() => new Banks($app));
        $app->events()->on('shop.payment_gateways', function (array $list) use ($app) {
            foreach ($app->container->get('banks')->all() as $g) {
                if ($g->ready()) {
                    $list[] = $g;   // ödeme sayfasında yalnızca etkin ve bilgileri tam olanlar görünür (enabled())
                }
            }
            return $list;
        });
        $app->events()->on('admin.dashboard.warnings', function (array $w) use ($app) {
            $test = [];
            foreach ($app->container->get('banks')->all() as $g) {
                if ($g->enabled($app) && $app->settings()->bool('pay.bank.' . $g->bank() . '.test_mode')) {
                    $test[] = $g->name();
                }
            }
            if ($test) {
                $w[] = ['level' => 'warning', 'message' => implode(', ', $test) . ' sanal POS test modunda: gerçek ödeme alınmaz.', 'url' => '/yonetim/banka-pos'];
            }
            return $w;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/banka-pos', ['auth', 'perm:bankpos.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('bankpos.index');
            $r->post('/{code}', [AdminController::class, 'save']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Banka sanal POS', 'url' => '/yonetim/banka-pos', 'icon' => 'card', 'permission' => 'bankpos.manage', 'order' => 12, 'group' => 'Entegrasyonlar']];
    }
}
