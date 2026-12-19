<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Payment;

use Sp\Core\App;
use Sp\Core\Http\Request;

/**
 * Ödeme yöntemi sözleşmesi. Ödeme modülleri (iyzico, PayTR…) bu arayüzü uygular ve
 * events()->filter('shop.payment_gateways', []) ile kendini kaydeder.
 */
interface Gateway
{
    /** Kısa kod: adreslerde kullanılır (ör. iyzico, paytr) */
    public function code(): string;

    /** Ödeme sayfasında görünen ad */
    public function label(): string;

    /** Ödeme sayfasındaki kısa açıklama */
    public function description(): string;

    /** Ayarlar tamam ve yöntem açık mı */
    public function enabled(App $app): bool;

    /** Kartla anlık ödeme mi (ödenmeyen sipariş süre sonunda iptal edilir) */
    public function online(): bool;

    /** Siparişe eklenecek ek ücret (ör. kapıda ödeme) */
    public function fee(App $app, float $total): float;

    /** Ödemeyi başlat. @param array<string, mixed> $order */
    public function start(App $app, array $order, Request $r): PaymentStart;

    /** Müşteri ödeme sayfasından döndüğünde */
    public function handleReturn(App $app, Request $r): PaymentResult;

    /** Sağlayıcının sunucudan sunucuya bildirimi. Sağlayıcının beklediği yanıt metni de döner. */
    public function handleNotify(App $app, Request $r): PaymentResult;
}
