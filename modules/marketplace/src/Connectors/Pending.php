<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

use Sp\Modules\Marketplace\Connector;

/**
 * Teknik belgesi ve test hesabı gelince yazılacak pazaryerleri. Panel alanları ve ayarlar hazır;
 * bilgiler saklanır, ürünler bağlanabilir. Bağlantı kodu eklenene kadar işlemler açık bir hatayla durur.
 */
final class Pending implements Connector
{
    public const LIST = [
        'hepsiburada' => ['Hepsiburada', 12.0, [['key' => 'merchant_id', 'label' => 'Merchant ID', 'type' => 'text'], ['key' => 'username', 'label' => 'API kullanıcı adı', 'type' => 'text'],
            ['key' => 'password', 'label' => 'API şifresi', 'type' => 'secret']]],
        'n11' => ['N11', 12.0, [['key' => 'app_key', 'label' => 'App Key', 'type' => 'text'], ['key' => 'app_secret', 'label' => 'App Secret', 'type' => 'secret']]],
        'amazon' => ['Amazon Türkiye', 15.0, [['key' => 'seller_id', 'label' => 'Satıcı ID', 'type' => 'text'], ['key' => 'client_id', 'label' => 'LWA Client ID', 'type' => 'text'],
            ['key' => 'client_secret', 'label' => 'LWA Client Secret', 'type' => 'secret'], ['key' => 'refresh_token', 'label' => 'Refresh token', 'type' => 'secret']]],
        'amazon_eu' => ['Amazon Avrupa', 15.0, [['key' => 'seller_id', 'label' => 'Satıcı ID', 'type' => 'text'], ['key' => 'marketplaces', 'label' => 'Ülkeler (ör. DE, FR, IT, ES, NL)', 'type' => 'text'],
            ['key' => 'client_id', 'label' => 'LWA Client ID', 'type' => 'text'], ['key' => 'client_secret', 'label' => 'LWA Client Secret', 'type' => 'secret'], ['key' => 'refresh_token', 'label' => 'Refresh token', 'type' => 'secret']]],
        'amazon_us' => ['Amazon Amerika', 15.0, [['key' => 'seller_id', 'label' => 'Satıcı ID', 'type' => 'text'], ['key' => 'marketplaces', 'label' => 'Ülkeler (ör. US, CA, MX)', 'type' => 'text'],
            ['key' => 'client_id', 'label' => 'LWA Client ID', 'type' => 'text'], ['key' => 'client_secret', 'label' => 'LWA Client Secret', 'type' => 'secret'], ['key' => 'refresh_token', 'label' => 'Refresh token', 'type' => 'secret']]],
        'ciceksepeti' => ['Çiçeksepeti', 15.0, [['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'secret']]],
        'pazarama' => ['Pazarama', 12.0, [['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text'], ['key' => 'client_secret', 'label' => 'Client Secret', 'type' => 'secret']]],
        'pttavm' => ['PttAVM', 10.0, [['key' => 'username', 'label' => 'Kullanıcı adı', 'type' => 'text'], ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret']]],
        'idefix' => ['İdefix', 12.0, [['key' => 'vendor_id', 'label' => 'Satıcı ID', 'type' => 'text'], ['key' => 'api_key', 'label' => 'API Key', 'type' => 'text'],
            ['key' => 'api_secret', 'label' => 'API Secret', 'type' => 'secret']]],
        'temu' => ['Temu', 15.0, [['key' => 'app_key', 'label' => 'App Key', 'type' => 'text'], ['key' => 'app_secret', 'label' => 'App Secret', 'type' => 'secret'],
            ['key' => 'access_token', 'label' => 'Access token', 'type' => 'secret']]],
        'ozon' => ['Ozon', 15.0, [['key' => 'client_id', 'label' => 'Client-Id', 'type' => 'text'], ['key' => 'api_key', 'label' => 'Api-Key', 'type' => 'secret']]],
    ];

    public function __construct(private string $code)
    {
    }

    public function code(): string { return $this->code; }
    public function label(): string { return self::LIST[$this->code][0] ?? $this->code; }
    public function status(): string { return 'pending'; }
    public function defaultCommission(): float { return (float) (self::LIST[$this->code][1] ?? 12); }
    public function fields(): array { return self::LIST[$this->code][2] ?? []; }

    private function no(): array
    {
        return ['ok' => false, 'message' => $this->label() . ' bağlantısı teknik belge ve test hesabıyla tamamlanacak.'];
    }

    public function test(array $config): array { return $this->no(); }
    public function pushPriceStock(array $config, array $items): array { return $this->no(); }
    public function fetchOrders(array $config, int $since): array { return $this->no(); }
    public function fetchProducts(array $config, string $cursor = ''): array { return $this->no(); }
}
