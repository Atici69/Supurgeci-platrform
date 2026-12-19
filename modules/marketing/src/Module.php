<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('coupons', fn() => new Coupons($app));
        $c->set('reviews', fn() => new Reviews($app));
        $c->set('alerts', fn() => new Alerts($app));
        $ev = $app->events();

        // ---- kupon: sepette indirim ve ücretsiz kargo
        $ev->on('shop.cart.discounts', function (array $discounts, array $ctx) use ($app) {
            $code = (string) ($ctx['cart']['coupon_code'] ?? '');
            if ($code === '') {
                return $discounts;
            }
            $cp = $app->container->get('coupons');
            $r = $cp->evaluate($cp->find($code), $ctx['items'], (float) $ctx['subtotal'], $ctx['customer'], (string) ($ctx['cart']['email'] ?? ''));
            if ($r['ok'] && $r['amount'] > 0) {
                $discounts[] = ['label' => 'Kupon (' . Coupons::normalize($code) . ')', 'amount' => $r['amount'], 'code' => Coupons::normalize($code)];
            }
            return $discounts;
        });
        $ev->on('shop.cart.shipping', function (float $fee, array $ctx) use ($app) {
            if ($fee <= 0) {
                return $fee;
            }
            $row = $app->container->get('cart')->row();
            $code = (string) ($row['coupon_code'] ?? '');
            if ($code === '') {
                return $fee;
            }
            $cp = $app->container->get('coupons');
            $customer = $app->container->get('customers')->current();
            $r = $cp->evaluate($cp->find($code), $ctx['items'], (float) $ctx['subtotal'], $customer, (string) ($row['email'] ?? ''));
            return $r['ok'] && $r['free_shipping'] ? 0.0 : $fee;
        }, 20);
        $ev->on('order.created', fn(array $p) => $app->container->get('coupons')->recordUse((int) $p['id']));
        $ev->on('order.cancelled', fn(array $p) => $app->container->get('coupons')->releaseUse((int) $p['id']));
        $ev->on('storefront.cart_summary', function (array $blocks) use ($app) {
            $row = $app->container->get('cart')->row();
            $blocks[] = $app->view()->render('marketing::store/coupon-form', ['code' => (string) ($row['coupon_code'] ?? '')]);
            return $blocks;
        });

        // ---- yorumlar
        $ev->on('storefront.product_tabs', function (array $tabs, array $ctx) use ($app) {
            $p = $ctx['product'];
            $tabs[] = ['id' => 't-reviews', 'label' => 'Değerlendirmeler' . ((int) $p['review_count'] > 0 ? ' (' . (int) $p['review_count'] . ')' : ''),
                'html' => $app->view()->render('marketing::store/reviews', ['p' => $p, 'reviews' => $app->container->get('reviews')->approved((int) $p['id']),
                    'customer' => $app->container->get('customers')->current()])];
            return $tabs;
        });
        $ev->on('storefront.product_ld', function (array $ld, array $ctx) {
            $p = $ctx['product'];
            if ((int) $p['review_count'] > 0 && (float) $p['rating'] > 0) {
                $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => number_format((float) $p['rating'], 1, '.', ''), 'reviewCount' => (int) $p['review_count']];
            }
            return $ld;
        });

        // ---- stok / fiyat alarmı
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($app) {
            $blocks[] = $app->view()->render('marketing::store/alert-form', ['p' => $ctx['product'], 'inStock' => (bool) $ctx['in_stock'],
                'customer' => $app->container->get('customers')->current()]);
            return $blocks;
        });
        $check = fn(array $p) => !empty($p['id']) ? $app->queue()->push('marketing.alerts', ['product_id' => (int) $p['id']], 0, 'marketing.alerts.' . (int) $p['id']) : null;
        $ev->on('product.updated', $check);
        $ev->on('product.stock_changed', $check);
        $app->queue()->handle('marketing.alerts', function (array $p) use ($app) {
            $n = $app->container->get('alerts')->check((int) $p['product_id']);
            return \Sp\Core\Queue\JobResult::done("$n alarm gönderildi");
        });

        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Yorumlar', 'fields' => [
                ['key' => 'marketing.reviews_auto_approve', 'label' => 'Ürünü satın almış müşterinin yorumunu onaysız yayınla (1: evet)', 'type' => 'text'],
                ['key' => 'marketing.reviews_guest', 'label' => 'Üye olmayanlar da yorum yazabilsin (1: evet)', 'type' => 'text'],
            ]];
            return $sections;
        });
        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $n = (int) $app->db()->value("SELECT COUNT(*) FROM product_reviews WHERE status = 'pending'");
            if ($n) {
                $cards[] = ['label' => 'Onay bekleyen yorum', 'value' => (string) $n, 'url' => '/yonetim/yorumlar', 'tone' => 'warn', 'order' => 9];
            }
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->post('/sepet/kupon', [StoreController::class, 'coupon'])->middleware('throttle:30,60');
        $r->post('/urun/{id:int}/yorum', [StoreController::class, 'review'])->middleware('throttle:5,600');
        $r->post('/urun/{id:int}/alarm', [StoreController::class, 'alert'])->middleware('throttle:10,600');
        $r->get('/alarm/iptal/{token}', [StoreController::class, 'unsubscribe']);
        $r->group('/yonetim', ['auth', 'perm:marketing.manage'], function (Router $r) {
            $r->get('/kuponlar', [AdminController::class, 'coupons'])->name('marketing.coupons');
            $r->post('/kuponlar', [AdminController::class, 'saveCoupon']);
            $r->post('/kuponlar/{id:int}/sil', [AdminController::class, 'deleteCoupon']);
            $r->get('/yorumlar', [AdminController::class, 'reviews'])->name('marketing.reviews');
            $r->post('/yorumlar/{id:int}', [AdminController::class, 'reviewAction']);
            $r->get('/alarmlar', [AdminController::class, 'alerts']);
        });
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Kuponlar', 'url' => '/yonetim/kuponlar', 'icon' => 'tag', 'permission' => 'marketing.manage', 'order' => 40, 'group' => 'Pazarlama'],
            ['label' => 'Yorumlar', 'url' => '/yonetim/yorumlar', 'icon' => 'chat', 'permission' => 'marketing.manage', 'order' => 41, 'group' => 'Pazarlama'],
            ['label' => 'Stok ve fiyat alarmları', 'url' => '/yonetim/alarmlar', 'icon' => 'bell', 'permission' => 'marketing.manage', 'order' => 42, 'group' => 'Pazarlama'],
        ];
    }
}
