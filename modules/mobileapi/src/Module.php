<?php
declare(strict_types=1);

namespace Sp\Modules\Mobileapi;

use Sp\Core\App;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;
use Sp\Core\Queue\JobResult;

final class Module extends BaseModule
{
    private const PUSH = [
        'processing' => ['Siparişiniz hazırlanıyor', '%s numaralı siparişinizin ödemesi alındı, hazırlanıyor.'],
        'shipped' => ['Siparişiniz kargoda', '%s numaralı siparişiniz kargoya verildi.'],
        'delivered' => ['Siparişiniz teslim edildi', '%s numaralı siparişiniz teslim edildi. Bizi tercih ettiğiniz için teşekkürler.'],
        'cancelled' => ['Siparişiniz iptal edildi', '%s numaralı siparişiniz iptal edildi.'],
        'refunded' => ['İadeniz yapıldı', '%s numaralı siparişinizin iadesi yapıldı.'],
    ];

    public function register(App $app): void
    {
        $app->container->set('mobile.auth', fn() => new AppAuth($app));
        $ev = $app->events();
        // sipariş durumu değişince uygulamaya bildirim (kuyrukta, isteği yavaşlatmaz)
        $queue = function (int $orderId, string $status) use ($app) {
            if (setting('mobile.push_enabled') === '1' && isset(self::PUSH[$status])) {
                $app->queue()->push('mobile.push', ['order_id' => $orderId, 'status' => $status], 0, 'mobile.push.' . $orderId . '.' . $status);
            }
        };
        $ev->on('order.paid', fn(array $p) => $queue((int) $p['id'], 'processing'));
        $ev->on('order.status_changed', fn(array $p) => $p['to'] !== 'processing' ? $queue((int) $p['id'], (string) $p['to']) : null);
        $app->queue()->handle('mobile.push', function (array $p) use ($app) {
            $o = $app->db()->first('SELECT id, number, customer_id FROM orders WHERE id = ?', [(int) $p['order_id']]);
            if ($o && isset(self::PUSH[$p['status']])) {
                [$title, $body] = self::PUSH[$p['status']];
                $n = $app->container->get('mobile.auth')->push((int) $o['customer_id'], $title, sprintf($body, $o['number']), ['type' => 'order', 'number' => $o['number']]);
                return JobResult::done($n . ' cihaza bildirim');
            }
            return JobResult::done('gönderilecek bildirim yok');
        });
        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Mobil uygulama', 'fields' => [
                ['key' => 'mobile.push_enabled', 'label' => 'Sipariş durumunu uygulamaya bildirim olarak gönder', 'type' => 'bool'],
                ['key' => 'mobile.min_version', 'label' => 'En düşük uygulama sürümü', 'type' => 'text', 'help' => 'Bunun altındaki sürümler güncelleme ister. Örnek: 1.0.0'],
                ['key' => 'mobile.ios_url', 'label' => 'App Store bağlantısı', 'type' => 'text'],
                ['key' => 'mobile.android_url', 'label' => 'Google Play bağlantısı', 'type' => 'text'],
            ], 'help' => 'Uygulama ' . url('/api/app/v1') . ' adresini kullanır.'];
            return $sections;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $base = ['nosession', 'nocsrf'];
        $r->group('/api/app/v1', $base, function (Router $r) {
            $r->get('/config', [ApiController::class, 'config']);
            $r->get('/home', [ApiController::class, 'home']);
            $r->get('/products', [ApiController::class, 'products']);
            $r->get('/products/{id:int}', [ApiController::class, 'product']);
            $r->get('/products/slug/{slug}', [ApiController::class, 'product']);
            $r->get('/categories', [ApiController::class, 'categories']);
            $r->get('/brands', [ApiController::class, 'brands']);
            $r->get('/finder/brands', [ApiController::class, 'finderBrands']);
            $r->get('/finder/brands/{id:int}/models', [ApiController::class, 'finderModels']);
            $r->get('/finder/models/{id:int}/products', [ApiController::class, 'finderProducts']);
            $r->post('/auth/register', [ApiController::class, 'register'])->middleware('throttle:10,600');
            $r->post('/auth/login', [ApiController::class, 'login'])->middleware('throttle:10,300');
            $r->post('/auth/forgot', [ApiController::class, 'forgot'])->middleware('throttle:5,600');
            $r->post('/auth/logout', [ApiController::class, 'logout']);
            $r->get('/me', [ApiController::class, 'profile']);
            $r->get('/me/orders', [ApiController::class, 'orders']);
            $r->get('/me/orders/{number}', [ApiController::class, 'order']);
            $r->get('/me/favorites', [ApiController::class, 'favorites']);
            $r->post('/me/favorites/{id:int}', [ApiController::class, 'toggleFavorite']);
            $r->get('/me/addresses', [ApiController::class, 'addresses']);
            $r->post('/me/addresses', [ApiController::class, 'saveAddress']);
            $r->post('/me/devices', [ApiController::class, 'device'])->middleware('throttle:20,600');
            $r->get('/orders/{token}', [ApiController::class, 'orderByToken'])->middleware('throttle:30,60');
            $r->get('/cart', [ApiController::class, 'cartShow']);
            $r->post('/cart/items', [ApiController::class, 'cartAdd'])->middleware('throttle:60,60');
            $r->post('/cart/items/{id:int}', [ApiController::class, 'cartUpdate'])->middleware('throttle:60,60');
            $r->post('/cart/items/{id:int}/delete', [ApiController::class, 'cartRemove']);
            $r->post('/cart/coupon', [ApiController::class, 'cartCoupon'])->middleware('throttle:15,300');
            $r->get('/checkout', [ApiController::class, 'checkoutOptions']);
            $r->post('/checkout', [ApiController::class, 'checkout'])->middleware('throttle:10,300');
        });
        // tarayıcıdan açılırsa kısa bilgi
        $r->get('/api/app', fn() => Response::json(['name' => 'Süpürgeci uygulama API', 'version' => 'v1', 'base' => url('/api/app/v1')]))->middleware('nosession')->middleware('nocsrf');
    }
}
