<?php
declare(strict_types=1);

namespace Sp\Tests\Support;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Modules\Shop\Payment\Gateway;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Shop\Payment\PaymentStart;

/** Testler için sahte kartlı ödeme: başlatınca dönüş adresine yönlendirir, dönüşte sorgu dizesindeki sonucu uygular. */
final class TestGateway implements Gateway
{
    public function code(): string { return 'test'; }
    public function label(): string { return 'Test kartı'; }
    public function description(): string { return 'Test'; }
    public function enabled(App $app): bool { return true; }
    public function online(): bool { return true; }
    public function fee(App $app, float $total): float { return 0.0; }

    public function start(App $app, array $order, Request $r): PaymentStart
    {
        return PaymentStart::redirect(url('/odeme/sonuc/test?no=' . $order['number'] . '&tutar=' . $order['grand_total']));
    }

    public function handleReturn(App $app, Request $r): PaymentResult
    {
        return new PaymentResult($r->str('no'), $r->str('sonuc', 'ok') === 'ok', 'T-' . $r->str('no'), (float) $r->str('tutar'), $r->str('sonuc') === 'ok' ? '' : 'Kart reddedildi');
    }

    public function handleNotify(App $app, Request $r): PaymentResult
    {
        return $this->handleReturn($app, $r);
    }
}
