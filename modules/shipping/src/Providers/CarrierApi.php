<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping\Providers;

use Sp\Core\App;
use Sp\Modules\Shipping\Provider;

/**
 * Firma API bağlantısı iskeleti. Panel alanları her firmanın istediği bilgilere göre tanımlıdır;
 * istek/yanıt kodu firmanın teknik belgesi ve test hesabı gelince bu sınıfın alt sınıfında yazılır
 * (ör. Providers/ArasApi.php) ve ready() true döner. O zamana kadar gönderi oluşturma açık ve
 * anlaşılır bir hatayla durur; sipariş elle girilen takip numarasıyla otomatik ilerlemeye devam eder.
 */
class CarrierApi implements Provider
{
    public const FIELDS = [
        'aras' => [['key' => 'username', 'label' => 'Kullanıcı adı', 'type' => 'text'], ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret'],
            ['key' => 'customer_code', 'label' => 'Müşteri kodu', 'type' => 'text']],
        'yurtici' => [['key' => 'username', 'label' => 'Web servis kullanıcı adı', 'type' => 'text'], ['key' => 'password', 'label' => 'Web servis şifresi', 'type' => 'secret'],
            ['key' => 'customer_code', 'label' => 'Müşteri / cari kodu', 'type' => 'text']],
        'ptt' => [['key' => 'customer_id', 'label' => 'Müşteri numarası', 'type' => 'text'], ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret'],
            ['key' => 'contract_no', 'label' => 'Sözleşme numarası', 'type' => 'text']],
        'mng' => [['key' => 'client_id', 'label' => 'API Client ID', 'type' => 'text'], ['key' => 'client_secret', 'label' => 'API Client Secret', 'type' => 'secret'],
            ['key' => 'customer_number', 'label' => 'Müşteri numarası', 'type' => 'text'], ['key' => 'password', 'label' => 'Müşteri şifresi', 'type' => 'secret']],
        'dhl' => [['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'text'], ['key' => 'api_secret', 'label' => 'API şifresi', 'type' => 'secret'],
            ['key' => 'account_number', 'label' => 'Hesap numarası', 'type' => 'text']],
    ];

    public function __construct(private string $code, private string $label)
    {
    }

    public function code(): string
    {
        return $this->code;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function fields(): array
    {
        return array_merge(self::FIELDS[$this->code] ?? [['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'text'], ['key' => 'api_secret', 'label' => 'API şifresi', 'type' => 'secret']],
            [['key' => 'test_mode', 'label' => 'Test ortamı', 'type' => 'bool']]);
    }

    public function ready(): bool
    {
        return false;
    }

    private function pending(): array
    {
        return ['ok' => false, 'message' => $this->label . ' bağlantısı, firmanın teknik belgesi ve test hesabıyla tamamlanacak. Şimdilik takip numarasını siparişe elle girin.'];
    }

    public function createShipment(App $app, array $order, array $config): array
    {
        return $this->pending();
    }

    public function track(App $app, array $shipment, array $config): array
    {
        return $this->pending();
    }

    public function test(App $app, array $config): array
    {
        return $this->pending();
    }
}
