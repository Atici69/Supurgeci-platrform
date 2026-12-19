<?php
declare(strict_types=1);

namespace Sp\Modules\Crm;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Modules\Catalog\Catalog;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('crm', fn() => new Crm($app));
        $c->set('crm.segments', fn() => new Segments($app));
        $c->set('crm.campaigns', fn() => new Campaigns($app));
        $ev = $app->events();
        $crm = fn(): Crm => $app->container->get('crm');
        $view = fn(string $n, array $d = []): string => $app->view()->render('crm::' . $n, $d);

        // ---- toplu ileti gönderimi
        $app->queue()->handle('crm.send', fn(array $p) => $app->container->get('crm.campaigns')->sendChunk($p));

        // ---- kurye: sipariş ekranında atama kutusu
        $ev->on('shop.admin.order_panels', function (array $panels, array $ctx) use ($app, $view) {
            if ($app->auth()->can('crm.couriers')) {
                $o = $ctx['order'];
                $panels[] = $view('admin/order-courier', ['o' => $o, 'couriers' => $app->db()->all('SELECT id, name FROM couriers WHERE active = 1 ORDER BY name')]);
            }
            return $panels;
        });

        // ---- ürün özel alanları
        $ev->on('catalog.product_form.panels', function (array $panels, array $ctx) use ($crm, $view) {
            if (!empty($ctx['product']['id'])) {
                $panels[] = $view('admin/product-fields', ['fields' => $crm()->fields((int) $ctx['product']['id'])]);
            }
            return $panels;
        });
        $ev->on('catalog.product_form.saved', function (array $p) use ($crm) {
            $post = $p['request']->post;
            if (array_key_exists('product_fields', $post)) {
                $crm()->saveFields((int) $p['id'], (string) $post['product_fields']);
            }
        });
        $ev->on('storefront.product_form_fields', function (array $fields, array $ctx) use ($crm, $view) {
            $list = $crm()->fields((int) $ctx['product']['id']);
            if ($list) {
                $fields[] = $view('store/product-fields', ['fields' => $list]);
            }
            return $fields;
        });
        $ev->on('cart.add_custom', function (array $res, array $ctx) use ($crm) {
            $r = $ctx['request'];
            return $crm()->collect((int) $ctx['product_id'], $r->post, $r->files);
        });

        // ---- paylaş butonları
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($view) {
            if (setting('crm.share_buttons', '1') === '1') {
                $blocks[] = $view('store/share', ['links' => Crm::shareLinks($ctx['product']), 'url' => Catalog::productUrl($ctx['product'])]);
            }
            return $blocks;
        }, 90);

        // ---- ölçüm kodları (çerez onayından sonra yüklenir)
        $ev->on('storefront.head', function (array $blocks) use ($view) {
            if ($ids = Crm::trackingIds()) {
                $blocks[] = $view('store/tracking-head', ['ids' => $ids]);
            }
            return $blocks;
        });
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($crm) {
            $crm()->queueEvent('view_item', ['currency' => 'TRY', 'value' => Catalog::price($ctx['product']), 'items' => [Crm::item($ctx['product'])]]);
            return $blocks;
        }, 99);
        $ev->on('cart.added', function (array $p) use ($app, $crm) {
            if ($prod = $app->container->get('catalog')->find((int) $p['product_id'])) {
                $crm()->queueEvent('add_to_cart', ['currency' => 'TRY', 'value' => round(Catalog::price($prod) * (int) $p['qty'], 2), 'items' => [Crm::item($prod, (int) $p['qty'])]]);
            }
        });
        $currentPath = '/';
        $ev->on('http.request', function (array $p) use (&$currentPath) {
            $currentPath = (string) $p['request']->path;
        }, 1);
        $ev->on('shop.order_page.boxes', function (array $boxes, array $ctx) use ($app, $crm) {
            $o = $ctx['order'];
            $sent = (array) ($app->session()->get('crm.purchases') ?? []);
            if (!in_array($o['status'], ['pending', 'cancelled', 'refunded'], true) && !in_array((int) $o['id'], $sent, true)
                && $app->session()->get('shop.last_order') === $o['track_token']) {
                $crm()->queueEvent('purchase', ['transaction_id' => (string) $o['number'], 'currency' => 'TRY', 'value' => (float) $o['grand_total'], 'shipping' => (float) ($o['shipping_total'] ?? 0),
                    'items' => array_map(fn($i) => ['item_id' => (string) $i['sku'], 'item_name' => (string) $i['name'], 'price' => (float) $i['unit_price'], 'quantity' => (int) $i['qty']], (array) $o['items'])]);
                $sent[] = (int) $o['id'];
                $app->session()->set('crm.purchases', array_slice($sent, -20));
            }
            return $boxes;
        });
        $ev->on('storefront.body_end', function (array $blocks) use ($crm, $view, &$currentPath) {
            if (!($ids = Crm::trackingIds())) {
                return $blocks;
            }
            if ($currentPath === '/odeme') {
                $crm()->queueEvent('begin_checkout', ['currency' => 'TRY']);
            }
            $blocks[] = $view('store/tracking-body', ['ids' => $ids, 'events' => $crm()->takeEvents()]);
            return $blocks;
        });

        // ---- ayarlar
        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Ölçüm ve reklam kodları', 'fields' => [
                ['key' => 'tracking.ga4', 'label' => 'Google Analytics 4 ölçüm kimliği (G-XXXXXXX)', 'type' => 'text'],
                ['key' => 'tracking.ads', 'label' => 'Google Ads dönüşüm kimliği (AW-XXXXXXXX)', 'type' => 'text'],
                ['key' => 'tracking.ads_label', 'label' => 'Google Ads satın alma dönüşüm etiketi', 'type' => 'text'],
                ['key' => 'tracking.meta', 'label' => 'Meta (Facebook / Instagram) piksel kimliği', 'type' => 'text'],
                ['key' => 'tracking.tiktok', 'label' => 'TikTok piksel kimliği', 'type' => 'text'],
                ['key' => 'crm.share_buttons', 'label' => 'Ürün sayfasında paylaş butonları (1: açık, 0: kapalı)', 'type' => 'text'],
                ['key' => 'crm.top_spend', 'label' => '"En çok harcayanlar" segmenti için 12 aylık harcama eşiği (TL)', 'type' => 'text'],
            ]];
            return $sections;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/kurye/{token}', [CourierController::class, 'panel'])->middleware('throttle:60,60');
        $r->post('/kurye/{token}/{order:int}', [CourierController::class, 'update'])->middleware('throttle:60,60');
        $r->group('/yonetim', ['auth', 'perm:crm.manage'], function (Router $r) {
            $r->get('/musteri-segmentleri', [AdminController::class, 'segments'])->name('crm.segments');
            $r->get('/musteri-segmentleri/{code}/disa-aktar', [AdminController::class, 'exportSegment']);
            $r->get('/toplu-ileti', [AdminController::class, 'campaigns'])->name('crm.campaigns');
            $r->post('/toplu-ileti', [AdminController::class, 'saveCampaign']);
            $r->post('/toplu-ileti/{id:int}/deneme', [AdminController::class, 'testCampaign']);
            $r->post('/toplu-ileti/{id:int}/gonder', [AdminController::class, 'startCampaign']);
            $r->post('/toplu-ileti/sms-ayarlari', [AdminController::class, 'smsSettings']);
        });
        $r->group('/yonetim', ['auth', 'perm:crm.couriers'], function (Router $r) {
            $r->get('/kuryeler', [AdminController::class, 'couriers'])->name('crm.couriers');
            $r->post('/kuryeler', [AdminController::class, 'saveCourier']);
            $r->post('/siparisler/{id:int}/kurye', [AdminController::class, 'assignCourier']);
        });
        $r->group('/yonetim', ['auth', 'perm:shop.orders'], function (Router $r) {
            $r->get('/siparis-dosyasi/{item:int}/{index:int}', [AdminController::class, 'downloadFile']);
        });
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Müşteri segmentleri', 'url' => '/yonetim/musteri-segmentleri', 'icon' => 'users', 'permission' => 'crm.manage', 'order' => 52, 'group' => 'Müşteri iletişimi'],
            ['label' => 'Toplu e-posta ve SMS', 'url' => '/yonetim/toplu-ileti', 'icon' => 'chat', 'permission' => 'crm.manage', 'order' => 53, 'group' => 'Müşteri iletişimi'],
            ['label' => 'Kuryeler', 'url' => '/yonetim/kuryeler', 'icon' => 'truck', 'permission' => 'crm.couriers', 'order' => 35, 'group' => 'Satış'],
        ];
    }
}
