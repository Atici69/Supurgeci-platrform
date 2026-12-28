<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Modules\Catalog\Catalog;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('analytics', fn() => new Tracker($app));
        $c->set('analytics.reports', fn() => new Reports($app));
        $c->set('analytics.geo', fn() => new GeoIp($app));
        $c->set('analytics.ga4', fn() => new Ga4Demographics($app));
        $ev = $app->events();
        $t = fn(): Tracker => $app->container->get('analytics');

        $ev->on('http.request', function (array $p) use ($t) {
            $t()->setRequest($p['request']);
        }, 1);

        // Ürün sayfası
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($t) {
            $t()->pageProduct = (int) $ctx['product']['id'];
            $t()->event('view_item', ['product_id' => (int) $ctx['product']['id'], 'value' => Catalog::price($ctx['product'])]);
            return $blocks;
        }, 98);
        // Sepet
        $ev->on('cart.added', function (array $p) use ($app, $t) {
            $prod = $app->container->get('catalog')->find((int) $p['product_id']);
            $t()->event('add_to_cart', ['product_id' => (int) $p['product_id'], 'qty' => (int) $p['qty'], 'value' => $prod ? round(Catalog::price($prod) * (int) $p['qty'], 2) : 0]);
        });
        $ev->on('cart.item_removed', function (array $p) use ($t) {
            $t()->event('remove_from_cart', ['product_id' => (int) $p['product_id'], 'qty' => (int) $p['qty']]);
        });
        // Favori
        $ev->on('favorite.toggled', function (array $p) use ($t) {
            $t()->event(!empty($p['on']) ? 'favorite_add' : 'favorite_remove', ['product_id' => (int) $p['product_id']]);
        });
        $ev->on('favorite.login_required', function (array $p) use ($t) {
            $t()->event('favorite_login', ['product_id' => (int) $p['product_id']]);
        });
        // Sipariş: ödeme adımında oluşturulur, ödeme dönüşü (çerezsiz) gelince "ödendi" işlenir
        $ev->on('order.created', function (array $p) use ($t) {
            $t()->event('order', ['order_id' => (int) $p['id'], 'value' => (float) $p['total'], 'meta' => (string) $p['number']]);
        });
        $ev->on('order.paid', function (array $p) use ($t) {
            $t()->orderPaid((int) $p['id'], (string) $p['number'], (float) $p['total']);
        });

        // Her vitrin sayfası: sayfa görüntüleme + tarayıcı betiği (çerez onayı ve ayrılış işareti)
        $ev->on('storefront.body_end', function (array $blocks) use ($app, $t) {
            if (!Tracker::enabled()) {
                return $blocks;
            }
            $tr = $t();
            $r = $tr->request();
            if ($r && $r->method === 'GET') {
                $tr->ensureVisitor();
                if ($r->path === '/ara') {
                    $tr->event('search', ['meta' => mb_substr(trim($r->str('q')), 0, 100)]);
                }
                if ($r->path === '/odeme') {
                    $tr->event('begin_checkout');
                }
                $tr->event('page_view');
            }
            $crmBar = class_exists(\Sp\Modules\Crm\Crm::class) && $app->container->has('crm') && \Sp\Modules\Crm\Crm::trackingIds();
            $blocks[] = $app->view()->render('analytics::store/beacon', [
                'consent' => Tracker::requireConsent(), 'ownBar' => !$crmBar,
                'product' => $tr->pageProduct,
            ]);
            return $blocks;
        }, 50);

        // Bakım: saklama süresi dolanları sil, il veritabanını ayda bir yenile
        $app->scheduler()->every('analytics.prune', 1440, fn() => $t()->prune());
        $app->queue()->handle('analytics.geo_refresh', function () use ($app) {
            $n = $app->container->get('analytics.geo')->refresh();
            $app->logger()->info('Ziyaretçi analizi: il veritabanı yenilendi', ['rows' => $n]);
        });
        $app->scheduler()->every('analytics.geo_monthly', 1440, function () use ($app) {
            if (setting('analytics.geo_auto', '0') === '1' && (int) setting('analytics.geo_batch', '0') > 0
                && substr(setting('analytics.geo_updated'), 0, 7) !== date('Y-m') && (int) date('j') >= 3) {
                $app->queue()->push('analytics.geo_refresh', []);
            }
        });

        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            if (!$app->auth()->can('analytics.view')) {
                return $cards;
            }
            $r = $app->container->get('analytics.reports');
            $today = date('Y-m-d');
            $tot = $r->totals($today, $today);
            $cards[] = ['label' => 'Bugün ziyaretçi', 'value' => (string) (int) $tot['visitors'], 'hint' => $r->online() . ' kişi şu an sitede · %' . number_format((float) $tot['mobile_rate'], 0) . ' mobil',
                'url' => '/yonetim/ziyaretci-analizi', 'tone' => 'ok', 'order' => 6];
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        // Tarayıcı betiğinin işaretleri: CSRF yerine aynı site (Origin/Referer) kontrolü ve hız sınırı
        $r->post('/ziyaret/basla', [BeaconController::class, 'start'])->middleware('nocsrf', 'throttle:30,60');
        $r->post('/ziyaret/ayrildi', [BeaconController::class, 'leave'])->middleware('nocsrf', 'throttle:120,60');
        $r->group('/yonetim/ziyaretci-analizi', ['auth', 'perm:analytics.view'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('analytics.index');
            $r->get('/ziyaret/{id:int}', [AdminController::class, 'session']);
            $r->get('/disari-aktar', [AdminController::class, 'export']);
        });
        $r->group('/yonetim/ziyaretci-analizi', ['auth', 'perm:analytics.manage'], function (Router $r) {
            $r->post('/ayarlar', [AdminController::class, 'saveSettings']);
            $r->post('/il-veritabani', [AdminController::class, 'geoRefresh']);
            $r->post('/yas-cinsiyet/yenile', [AdminController::class, 'refreshDemographics']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Ziyaretçi analizi', 'url' => '/yonetim/ziyaretci-analizi', 'icon' => 'chart', 'permission' => 'analytics.view', 'order' => 14, 'group' => 'Satış']];
    }
}
