<?php
declare(strict_types=1);

namespace Sp\Modules\Profit;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('profit', fn() => new Profit($app));
        $app->events()->on('admin.settings.sections', function (array $sections) use ($app) {
            $fields = [
                ['key' => 'profit.pay.iyzico.percent', 'label' => 'iyzico komisyonu (%)', 'type' => 'text', 'help' => 'Tek çekim oranınız. Varsayılan: 2,99'],
                ['key' => 'profit.pay.iyzico.fixed', 'label' => 'iyzico işlem başı ücret (TL)', 'type' => 'text', 'help' => 'Varsayılan: 0,25'],
                ['key' => 'profit.pay.paytr.percent', 'label' => 'PayTR komisyonu (%)', 'type' => 'text', 'help' => 'Varsayılan: 2,49'],
                ['key' => 'profit.pay.paytr.fixed', 'label' => 'PayTR işlem başı ücret (TL)', 'type' => 'text'],
                ['key' => 'profit.shipping_cost', 'label' => 'Sipariş başı ortalama kargo gideri (TL)', 'type' => 'text', 'help' => 'Firmaya özel tutar girilmemişse kullanılır'],
                ['key' => 'profit.packaging_cost', 'label' => 'Sipariş başı paketleme gideri (TL)', 'type' => 'text'],
            ];
            // banka sanal POS'ları ve sonradan eklenen ödeme yöntemleri (iyzico ve PayTR yukarıda)
            if ($app->container->has('payments')) {
                foreach ($app->container->get('payments')->all() as $code => $g) {
                    if (!isset(Profit::PAY_DEFAULTS[$code])) {
                        $fields[] = ['key' => "profit.pay.$code.percent", 'label' => $g->label() . ' komisyonu (%)', 'type' => 'text', 'help' => 'Bankanızın tek çekim oranı, ör. 1,79. Boş: 0'];
                        $fields[] = ['key' => "profit.pay.$code.fixed", 'label' => $g->label() . ' işlem başı ücret (TL)', 'type' => 'text'];
                    }
                }
            }
            foreach (['aras' => 'Aras', 'yurtici' => 'Yurtiçi', 'ptt' => 'PTT', 'mng' => 'MNG', 'dhl' => 'DHL'] as $k => $l) {
                $fields[] = ['key' => 'profit.shipping_cost.' . $k, 'label' => "$l Kargo gönderi başı gider (TL)", 'type' => 'text'];
            }
            $sections[] = ['title' => 'Kâr-zarar giderleri', 'fields' => $fields];
            return $sections;
        });
        $app->events()->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $r = $app->container->get('profit')->report(date('Y-m-01'), date('Y-m-d'));
            if ($r['totals']['orders'] > 0) {
                $cards[] = ['label' => 'Bu ay net kâr', 'value' => money($r['totals']['profit']), 'hint' => '%' . number_format($r['totals']['margin'], 1, ',', '') . ' marj',
                    'url' => '/yonetim/kar-zarar', 'tone' => $r['totals']['profit'] >= 0 ? 'ok' : 'warn', 'order' => 7];
            }
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/kar-zarar', ['auth', 'perm:profit.view'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('profit.index');
            $r->get('/disari-aktar', [AdminController::class, 'export']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Kâr-zarar', 'url' => '/yonetim/kar-zarar', 'icon' => 'chart', 'permission' => 'profit.view', 'order' => 15, 'group' => 'Satış']];
    }
}
