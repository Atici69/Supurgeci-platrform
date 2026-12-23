<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Modules\Shop\Admin\CustomersController;
use Sp\Modules\Shop\Admin\OrdersController;
use Sp\Modules\Shop\Admin\ReturnsController;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('cart', fn() => new Cart($app));
        $c->set('customers', fn() => new Customers($app));
        $c->set('orders', fn() => new Orders($app));
        $c->set('payments', fn() => new Payments($app));
        $c->set('shop.mail', fn() => new ShopMail($app));
        $ev = $app->events();

        // Yönetim panosu: mağazanın sipariş almasını engelleyen ya da yanlış gösteren ayarlar
        $ev->on('admin.dashboard.warnings', function (array $w) use ($app) {
            if (!$app->container->get('payments')->enabled()) {
                $w[] = ['level' => 'error', 'message' => 'Açık ödeme yöntemi yok: müşteriler ödeme adımında "Şu an ödeme alınamıyor" görüyor ve sipariş veremiyor. Ayarlar › Ödeme: PayTR ya da Ödeme: iyzico bölümünden bilgileri girip açın.', 'url' => '/yonetim/ayarlar'];
            }
            if (setting_float('store.free_shipping_limit') > 0 && setting_float('store.shipping_fee') <= 0) {
                $w[] = ['level' => 'warning', 'message' => 'Kargo ücreti girilmemiş (0): ücretsiz kargo sınırının altındaki siparişlerde de kargo ücretsiz hesaplanıyor. Ayarlar › Vitrin › Kargo ücreti (TL) alanına ör. 79,90 yazın.', 'url' => '/yonetim/ayarlar'];
            }
            return $w;
        });
        $ev->on('storefront.cart_count', fn(int $n) => $app->session()->get('shop.cart') || $app->session()->get('shop.customer') ? $app->container->get('cart')->count() : $n);

        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Satış', 'fields' => [
                ['key' => 'shop.order_prefix', 'label' => 'Sipariş numarası ön eki', 'type' => 'text', 'help' => 'Varsayılan: SPG (ör. SPG100245)'],
                ['key' => 'shop.unpaid_cancel_hours', 'label' => 'Ödemesi tamamlanmayan kartlı siparişi kaç saat sonra iptal et', 'type' => 'number', 'help' => 'Stok geri eklenir. Varsayılan: 2'],
                ['key' => 'shop.points_enabled', 'label' => 'Süpürgeci puanı açık', 'type' => 'bool'],
                ['key' => 'shop.points_percent', 'label' => 'Teslim edilen siparişte kazanılan puan (%)', 'type' => 'number', 'help' => '1 puan = 1 TL. Varsayılan: 1'],
                ['key' => 'shop.guest_checkout', 'label' => 'Üye olmadan alışverişe izin ver', 'type' => 'bool'],
                ['key' => 'pay.order', 'label' => 'Ödeme yöntemlerinin sırası', 'type' => 'text', 'help' => 'Varsayılan: iyzico,paytr'],
            ]];
            return $sections;
        });

        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $db = $app->db();
            $today = date('Y-m-d 00:00:00');
            $n = (int) $db->value("SELECT COUNT(*) FROM orders WHERE created_at >= ? AND status != 'cancelled'", [$today]);
            $sum = (float) $db->value("SELECT COALESCE(SUM(grand_total), 0) FROM orders WHERE created_at >= ? AND payment_status = 'paid'", [$today]);
            $todo = (int) $db->value("SELECT COUNT(*) FROM orders WHERE status = 'processing'");
            $returns = (int) $db->value("SELECT COUNT(*) FROM return_requests WHERE status = 'requested'");
            $cards[] = ['label' => 'Bugünkü sipariş', 'value' => (string) $n, 'hint' => money($sum) . ' tahsil edildi', 'url' => '/yonetim/siparisler', 'order' => 1];
            $cards[] = ['label' => 'Hazırlanacak sipariş', 'value' => (string) $todo, 'url' => '/yonetim/siparisler?durum=processing', 'tone' => $todo ? 'warn' : 'ok', 'hint' => $todo ? 'Kargoya verin' : 'Tamam', 'order' => 2];
            $cards[] = ['label' => 'İade/değişim talebi', 'value' => (string) $returns, 'url' => '/yonetim/iadeler?durum=requested', 'tone' => $returns ? 'warn' : 'ok', 'order' => 4];
            return $cards;
        });

        $app->scheduler()->every('shop.cancel_unpaid', 15, fn() => $app->container->get('orders')->cancelExpired());
        // 30 günden eski, boş ya da misafir sepetlerini temizle
        $app->scheduler()->every('shop.cleanup_carts', 24 * 60, function () use ($app) {
            $old = date('Y-m-d H:i:s', time() - 30 * 86400);
            $app->db()->query('DELETE FROM cart_items WHERE cart_id IN (SELECT id FROM carts WHERE updated_at < ? AND customer_id = 0)', [$old]);
            $app->db()->query('DELETE FROM carts WHERE updated_at < ? AND customer_id = 0', [$old]);
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/sepet', [CartController::class, 'show'])->name('cart');
        $r->post('/sepet/ekle', [CartController::class, 'add'])->middleware('throttle:60,60');
        $r->post('/sepet/guncelle', [CartController::class, 'update']);
        $r->post('/sepet/sil/{id:int}', [CartController::class, 'remove']);
        $r->get('/sepet/ozet', [CartController::class, 'summary']);

        $r->get('/odeme', [CheckoutController::class, 'form'])->name('checkout');
        $r->post('/odeme', [CheckoutController::class, 'place'])->middleware('throttle:10,60');
        $r->add(['GET', 'POST'], '/odeme/sonuc/{code}', [CheckoutController::class, 'paymentReturn'])->middleware('nocsrf', 'nosession');
        $r->post('/odeme/bildirim/{code}', [CheckoutController::class, 'paymentNotify'])->middleware('nocsrf', 'nosession');
        $r->get('/siparis/{token}', [CheckoutController::class, 'show'])->name('order');
        $r->get('/siparis/{token}/ode', [CheckoutController::class, 'pay']);
        $r->post('/siparis/{token}/iade', [CheckoutController::class, 'requestReturn'])->middleware('throttle:10,600');
        $r->get('/siparis-takip', [CheckoutController::class, 'trackForm'])->name('track');
        $r->post('/siparis-takip', [CheckoutController::class, 'track'])->middleware('throttle:10,600');

        $r->get('/hesabim', [AccountController::class, 'dashboard'])->name('account');
        $r->get('/hesabim/giris', [AccountController::class, 'loginForm']);
        $r->post('/hesabim/giris', [AccountController::class, 'login']);
        $r->get('/hesabim/kayit', [AccountController::class, 'registerForm']);
        $r->post('/hesabim/kayit', [AccountController::class, 'register'])->middleware('throttle:5,600');
        $r->post('/hesabim/cikis', [AccountController::class, 'logout']);
        $r->get('/hesabim/sifremi-unuttum', [AccountController::class, 'forgotForm']);
        $r->post('/hesabim/sifremi-unuttum', [AccountController::class, 'forgot']);
        $r->get('/hesabim/sifre-yenile/{token}', [AccountController::class, 'resetForm']);
        $r->post('/hesabim/sifre-yenile/{token}', [AccountController::class, 'reset']);
        $r->get('/hesabim/adresler', [AccountController::class, 'addresses']);
        $r->post('/hesabim/adresler', [AccountController::class, 'saveAddress']);
        $r->post('/hesabim/adresler/{id:int}/sil', [AccountController::class, 'deleteAddress']);
        $r->get('/hesabim/bilgiler', [AccountController::class, 'profile']);
        $r->post('/hesabim/bilgiler', [AccountController::class, 'saveProfile']);
        $r->get('/favoriler', [AccountController::class, 'favorites'])->name('favorites');
        $r->post('/favoriler/{id:int}', [AccountController::class, 'toggleFavorite']);

        $r->group('/yonetim/siparisler', ['auth', 'perm:shop.orders'], function (Router $r) {
            $r->get('/', [OrdersController::class, 'index'])->name('admin.orders');
            $r->get('/disa-aktar', [OrdersController::class, 'export']);
            $r->get('/{id:int}', [OrdersController::class, 'show']);
            $r->post('/{id:int}', [OrdersController::class, 'update']);
            $r->post('/{id:int}/odendi', [OrdersController::class, 'markPaid']);
            $r->post('/{id:int}/eposta', [OrdersController::class, 'resend']);
        });
        $r->group('/yonetim/musteriler', ['auth', 'perm:shop.customers'], function (Router $r) {
            $r->get('/', [CustomersController::class, 'index'])->name('admin.customers');
            $r->get('/{id:int}', [CustomersController::class, 'show']);
            $r->post('/{id:int}', [CustomersController::class, 'update']);
        });
        $r->group('/yonetim/iadeler', ['auth', 'perm:shop.returns'], function (Router $r) {
            $r->get('/', [ReturnsController::class, 'index'])->name('admin.returns');
            $r->post('/{id:int}', [ReturnsController::class, 'update']);
        });

        // REST API (ör. muhasebe/ERP entegrasyonu)
        $r->group('/api/v1', ['api:orders:read'], function (Router $r) use ($app) {
            $r->get('/orders', function (Request $q) use ($app) {
                $since = $q->str('updated_since');
                $rows = $app->db()->all('SELECT id FROM orders' . ($since !== '' ? ' WHERE updated_at >= ?' : '') . ' ORDER BY id DESC LIMIT 100', $since !== '' ? [$since] : []);
                return Response::json(['data' => array_map(fn($x) => self::present($app->container->get('orders')->find((int) $x['id'])), $rows)]);
            });
            $r->get('/orders/{id:int}', function (Request $q) use ($app) {
                $o = $app->container->get('orders')->find((int) $q->param('id'));
                return $o ? Response::json(['data' => self::present($o)]) : Response::json(['error' => 'Sipariş bulunamadı.'], 404);
            });
        });
        $r->group('/api/v1', ['api:orders:write'], function (Router $r) use ($app) {
            $r->add(['PATCH', 'POST'], '/orders/{id:int}/status', function (Request $q) use ($app) {
                $j = $q->json();
                $err = $app->container->get('orders')->setStatus((int) $q->param('id'), (string) ($j['status'] ?? ''), (string) ($j['note'] ?? ''), (bool) ($j['notify'] ?? true), 0,
                    array_intersect_key($j, ['carrier' => 1, 'tracking_number' => 1]));
                return $err ? Response::json(['error' => $err], 422) : Response::json(['data' => self::present($app->container->get('orders')->find((int) $q->param('id')))]);
            });
        });
    }

    /** @param array<string, mixed>|null $o @return array<string, mixed> */
    public static function present(?array $o): array
    {
        if (!$o) {
            return [];
        }
        unset($o['track_token'], $o['ip'], $o['user_agent'], $o['payment_data'], $o['shipping_address'], $o['billing_address'], $o['admin_note']);
        foreach (['subtotal', 'discount_total', 'shipping_total', 'fee_total', 'tax_total', 'grand_total'] as $k) {
            $o[$k] = (float) $o[$k];
        }
        return $o;
    }

    public function boot(App $app): void
    {
        $app->view()->share('shopCustomer', fn() => $app->container->get('customers')->current());
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Siparişler', 'url' => '/yonetim/siparisler', 'icon' => 'box', 'permission' => 'shop.orders', 'order' => 10, 'group' => 'Satış'],
            ['label' => 'Müşteriler', 'url' => '/yonetim/musteriler', 'icon' => 'users', 'permission' => 'shop.customers', 'order' => 11, 'group' => 'Satış'],
            ['label' => 'İade ve değişim', 'url' => '/yonetim/iadeler', 'icon' => 'redirect', 'permission' => 'shop.returns', 'order' => 12, 'group' => 'Satış'],
        ];
    }
}
