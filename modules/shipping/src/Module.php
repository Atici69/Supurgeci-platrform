<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

/**
 * Kargo firmaları ve takip bağlantıları. Takip adresi şablonları ayarlardan girilir ({no} takip numarasıyla değişir);
 * şablonu boş bırakılan firmada müşteri yalnızca firma adı ve takip numarasını görür.
 */
final class Module extends BaseModule
{
    public const CARRIERS = [
        'aras' => 'Aras Kargo', 'yurtici' => 'Yurtiçi Kargo', 'ptt' => 'PTT Kargo', 'mng' => 'MNG Kargo', 'dhl' => 'DHL Express',
        'surat' => 'Sürat Kargo', 'hepsijet' => 'HepsiJet', 'kolaygelsin' => 'Kolay Gelsin', 'ups' => 'UPS Kargo', 'diger' => 'Diğer',
    ];

    /** @return array<string, string> açık firmalar (kod => ad) */
    public static function carriers(): array
    {
        $on = array_filter(array_map('trim', explode(',', setting('shipping.carriers', 'aras,yurtici,ptt,mng,dhl'))));
        $out = [];
        foreach (self::CARRIERS as $k => $l) {
            if (in_array($k, $on, true) || $k === 'diger') {
                $out[$k] = $l;
            }
        }
        return $out;
    }

    public static function label(string $code): string
    {
        return self::CARRIERS[$code] ?? $code;
    }

    public function register(App $app): void
    {
        $app->container->set('shipments', fn() => new Shipments($app));
        $app->queue()->handle('shipping.create', fn(array $p) => $app->container->get('shipments')->createJob($p));
        $ev = $app->events();
        // Ödeme alınınca, API'si açık firmada gönderi kendiliğinden oluşturulur
        $ev->on('order.paid', function (array $p) use ($app) {
            $sh = $app->container->get('shipments');
            if (setting('shipping.auto_create') === '1' && $sh->defaultCarrier() !== '') {
                $sh->queueCreate((int) $p['id']);
            }
        });
        $app->scheduler()->every('shipping.track', 60, fn() => $app->container->get('shipments')->trackDue());
        // Sipariş ekranına kargo paneli
        $ev->on('shop.admin.order_panels', function (array $panels, array $ctx) use ($app) {
            $sh = $app->container->get('shipments');
            $active = array_filter(array_map(fn($p) => $sh->active($p->code()) ? $p->label() : null, $sh->providers()));
            $panels[] = $app->view()->render('shipping::admin/order-panel', [
                'o' => $ctx['order'], 'active' => $active, 'default' => $sh->defaultCarrier(),
                'shipments' => $app->db()->all('SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC', [(int) $ctx['order']['id']]),
            ]);
            return $panels;
        });
        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $failed = (int) $app->db()->value("SELECT COUNT(*) FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.status = 'failed' AND o.tracking_number = '' AND o.status = 'processing'");
            if ($failed) {
                $cards[] = ['label' => 'Oluşturulamayan kargo', 'value' => (string) $failed, 'url' => '/yonetim/kargo', 'tone' => 'warn', 'hint' => 'Elle oluşturun', 'order' => 3];
            }
            return $cards;
        });
        $ev->on('shop.carriers', fn(array $c) => $c + self::carriers());
        $ev->on('shop.tracking_url', function (string $url, array $ctx) {
            $o = $ctx['order'];
            $tpl = setting('shipping.track.' . $o['carrier']);
            if ($url !== '' || $tpl === '' || $o['tracking_number'] === '' || !str_starts_with($tpl, 'https://')) {
                return $url;
            }
            return str_replace('{no}', rawurlencode((string) $o['tracking_number']), $tpl);
        });
        // Desi/ağırlık kuralı: sepetteki toplam desi belirli bir sınırı aşarsa ek ücret
        $ev->on('shop.cart.shipping', function (float $fee, array $ctx) {
            $limit = setting_float('shipping.heavy_desi');
            $extra = setting_float('shipping.heavy_fee');
            if ($fee <= 0 || $limit <= 0 || $extra <= 0) {
                return $fee;
            }
            $desi = 0.0;
            foreach ($ctx['items'] as $i) {
                $desi += (float) ($i['product']['desi'] ?? 0) * (int) $i['qty'];
            }
            return $desi > $limit ? $fee + $extra : $fee;
        });
        $ev->on('admin.settings.sections', function (array $sections) {
            $fields = [
                ['key' => 'shipping.carriers', 'label' => 'Kullanılan kargo firmaları (kodlar, virgülle)', 'type' => 'text',
                    'help' => 'Kodlar: ' . implode(', ', array_map(fn($k, $l) => "$k ($l)", array_keys(self::CARRIERS), self::CARRIERS))],
                ['key' => 'shipping.heavy_desi', 'label' => 'Ağır gönderi sınırı (toplam desi)', 'type' => 'number', 'help' => 'Boş: kural yok'],
                ['key' => 'shipping.heavy_fee', 'label' => 'Ağır gönderi ek ücreti (TL)', 'type' => 'number', 'help' => 'Ücretsiz kargo eşiğini geçen siparişe eklenmez'],
            ];
            foreach (self::CARRIERS as $k => $l) {
                if ($k !== 'diger') {
                    $fields[] = ['key' => 'shipping.track.' . $k, 'label' => "$l takip adresi", 'type' => 'text',
                        'help' => 'Kargo firmasının takip sayfası; {no} yerine takip numarası gelir. https:// ile başlamalı.'];
                }
            }
            $sections[] = ['title' => 'Kargo', 'fields' => $fields];
            return $sections;
        });
        // Sipariş e-postası ve sayfasında firma kodu yerine adı
        $ev->on('shop.carrier_label', fn(string $label, array $ctx) => self::label((string) $ctx['code']));
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/kargo', ['auth', 'perm:shipping.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('shipping.index');
            $r->post('/ayarlar', [AdminController::class, 'settings']);
            $r->post('/firma/{code}', [AdminController::class, 'save']);
            $r->post('/firma/{code}/dene', [AdminController::class, 'test']);
        });
        $r->post('/yonetim/kargo/gonderi/{id:int}', [AdminController::class, 'create'])->middleware('auth')->middleware('perm:shop.orders');
        $r->get('/yonetim/kargo/etiket/{id:int}', [AdminController::class, 'label'])->middleware('auth')->middleware('perm:shop.orders');
    }

    public function adminMenu(): array
    {
        return [['label' => 'Kargo entegrasyonu', 'url' => '/yonetim/kargo', 'icon' => 'box', 'permission' => 'shipping.manage', 'order' => 13, 'group' => 'Entegrasyonlar']];
    }
}
