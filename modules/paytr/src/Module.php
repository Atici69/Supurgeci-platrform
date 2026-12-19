<?php
declare(strict_types=1);

namespace Sp\Modules\Paytr;

use Sp\Core\App;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new PaytrGateway();
            return $list;
        });
        $app->events()->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Ödeme: PayTR', 'fields' => [
                ['key' => 'pay.paytr.enabled', 'label' => 'PayTR ile ödeme açık', 'type' => 'bool'],
                ['key' => 'pay.paytr.test_mode', 'label' => 'Test modu', 'type' => 'bool', 'help' => 'Canlıya geçerken kapatın.'],
                ['key' => 'pay.paytr.merchant_id', 'label' => 'Mağaza no (merchant_id)', 'type' => 'text'],
                ['key' => 'pay.paytr.merchant_key', 'label' => 'Mağaza parolası (merchant_key)', 'type' => 'secret'],
                ['key' => 'pay.paytr.merchant_salt', 'label' => 'Mağaza gizli anahtarı (merchant_salt)', 'type' => 'secret'],
                ['key' => 'pay.paytr.max_installment', 'label' => 'En fazla taksit (0: sınırsız, 1: taksit yok)', 'type' => 'number'],
                ['key' => 'pay.paytr.label', 'label' => 'Ödeme sayfasındaki ad', 'type' => 'text', 'help' => 'Varsayılan: Kredi / banka kartı (PayTR)'],
            ], 'help' => 'PayTR mağaza panelinde Bildirim URL olarak şunu girin: ' . url('/odeme/bildirim/paytr')];
            return $sections;
        });
        $app->events()->on('admin.dashboard.warnings', function (array $w) use ($app) {
            if ($app->settings()->bool('pay.paytr.enabled') && $app->settings()->bool('pay.paytr.test_mode')) {
                $w[] = ['level' => 'warning', 'message' => 'PayTR test modunda: gerçek ödeme alınmaz. Canlıya geçerken Ayarlar › Ödeme: PayTR bölümünden kapatın.', 'url' => '/yonetim/ayarlar'];
            }
            return $w;
        });
    }
}
