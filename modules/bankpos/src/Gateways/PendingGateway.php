<?php
declare(strict_types=1);

namespace Sp\Modules\Bankpos\Gateways;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Shop\Payment\PaymentStart;

/**
 * Bağlantı kodu bankanın teknik belgesiyle tamamlanacak bankalar. Panelde bilgiler saklanır;
 * hazır olana kadar ödeme sayfasında seçenek olarak çıkmaz.
 */
final class PendingGateway extends BankGateway
{
    public function __construct(string $bank, string $name, private string $infra)
    {
        parent::__construct($bank, $name);
    }

    public function ready(): bool { return false; }
    public function infrastructure(): string { return $this->infra; }

    public function fields(): array
    {
        return [
            ['key' => 'merchant_id', 'label' => 'Üye işyeri no', 'type' => 'text'],
            ['key' => 'terminal_id', 'label' => 'Terminal no', 'type' => 'text'],
            ['key' => 'user', 'label' => 'API kullanıcısı', 'type' => 'text'],
            ['key' => 'password', 'label' => 'API şifresi', 'type' => 'secret'],
            ['key' => 'store_key', 'label' => '3D anahtarı', 'type' => 'secret'],
        ];
    }

    protected function configured(array $cfg): bool { return false; }

    public function start(App $app, array $order, Request $r): PaymentStart
    {
        return PaymentStart::failed($this->name . ' ile ödeme henüz açık değil.');
    }

    public function handleReturn(App $app, Request $r): PaymentResult
    {
        return new PaymentResult('', false, message: 'bağlantı hazır değil');
    }

    public function handleNotify(App $app, Request $r): PaymentResult
    {
        return new PaymentResult('', false, message: 'bağlantı hazır değil', responseBody: 'Not ready');
    }
}
