<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

use Sp\Core\App;
use Sp\Modules\Marketplace\BuyboxCapable;
use Sp\Modules\Marketplace\Connector;

/**
 * Trendyol entegrasyon API'si (developers.trendyol.com, Aralık 2026 belgesi):
 *  - Kimlik: Basic (API KEY : API SECRET), User-Agent "{satıcı no} - SelfIntegration" zorunlu
 *  - Fiyat/stok: POST /integration/inventory/sellers/{id}/products/price-and-inventory (en fazla 1000 kalem; aynı istek 15 dk tekrar edilemez)
 *  - Siparişler: GET /integration/order/sellers/{id}/v2/orders (tarih aralığı en fazla 2 hafta, sayfa başına en fazla 200)
 *  - Onaylı ürünler: GET /integration/product/sellers/{id}/products/approved (size ≤ 100, 10.000 üstü için nextPageToken)
 * Ürünü Trendyol'da açma (V2 ürün oluşturma) kategori özellikleri gerektirdiği için şimdilik Trendyol satıcı panelinden yapılır;
 * barkodu sitedeki ürünle aynı olan ürünler kendiliğinden eşleşir.
 */
final class Trendyol implements Connector, BuyboxCapable
{
    public function __construct(private App $app)
    {
    }

    public function code(): string { return 'trendyol'; }
    public function label(): string { return 'Trendyol'; }
    public function status(): string { return 'untested'; }
    public function defaultCommission(): float { return 15.0; }

    public function fields(): array
    {
        return [
            ['key' => 'seller_id', 'label' => 'Satıcı ID (Cari ID)', 'type' => 'text'],
            ['key' => 'api_key', 'label' => 'API Key', 'type' => 'text'],
            ['key' => 'api_secret', 'label' => 'API Secret', 'type' => 'secret'],
            ['key' => 'storefront', 'label' => 'Mağaza ülke kodu (buybox için)', 'type' => 'text', 'help' => 'Varsayılan: TR'],
            ['key' => 'stage', 'label' => 'Test ortamı (stage)', 'type' => 'bool'],
        ];
    }

    private function base(array $c): string
    {
        return !empty($c['stage']) && $c['stage'] === '1' ? 'https://stageapigw.trendyol.com' : 'https://apigw.trendyol.com';
    }

    /** @return array{status: int, body: string, json: mixed} */
    private function call(array $c, string $method, string $path, ?array $json = null, array $extra = []): array
    {
        $seller = preg_replace('/\D/', '', (string) ($c['seller_id'] ?? ''));
        $headers = [
            'Authorization' => 'Basic ' . base64_encode(($c['api_key'] ?? '') . ':' . ($c['api_secret'] ?? '')),
            'User-Agent' => $seller . ' - SelfIntegration',
            'Accept' => 'application/json',
        ] + $extra;
        $url = $this->base($c) . str_replace('{id}', (string) $seller, $path);
        $body = '';
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = (string) json_encode($json, JSON_UNESCAPED_UNICODE);
        }
        $r = $this->app->http()->request($method, $url, $headers, $body, 40);
        return ['status' => (int) $r['status'], 'body' => (string) $r['body'], 'json' => json_decode((string) $r['body'], true)];
    }

    private function error(array $r): string
    {
        $j = is_array($r['json']) ? $r['json'] : [];
        $msg = (string) ($j['errors'][0]['message'] ?? $j['message'] ?? $j['exception'] ?? '');
        return match (true) {
            $r['status'] === 401 => 'Trendyol API bilgileri hatalı (401).',
            $r['status'] === 403 => 'Trendyol isteği reddetti (403): satıcı ID ve API yetkisini kontrol edin.',
            $r['status'] === 429 => 'Trendyol istek sınırı aşıldı (429), biraz sonra yeniden denenecek.',
            $r['status'] === 0 => 'Trendyol\'a bağlanılamadı.',
            default => 'Trendyol hatası (HTTP ' . $r['status'] . ')' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 300) : ''),
        };
    }

    public function test(array $config): array
    {
        if (($config['seller_id'] ?? '') === '' || ($config['api_key'] ?? '') === '' || ($config['api_secret'] ?? '') === '') {
            return ['ok' => false, 'message' => 'Satıcı ID, API Key ve API Secret gerekli.'];
        }
        $r = $this->call($config, 'GET', '/integration/product/sellers/{id}/products/approved?page=0&size=1');
        return $r['status'] === 200 ? ['ok' => true, 'message' => 'Bağlantı başarılı. Mağazada ' . (int) ($r['json']['totalElements'] ?? 0) . ' onaylı ürün var.']
            : ['ok' => false, 'message' => $this->error($r)];
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $payload = ['items' => array_map(fn($i) => ['barcode' => $i['barcode'], 'quantity' => max(0, (int) $i['stock']),
            'salePrice' => round((float) $i['price'], 2), 'listPrice' => round(max((float) $i['list_price'], (float) $i['price']), 2)], array_slice($items, 0, 1000))];
        $r = $this->call($config, 'POST', '/integration/inventory/sellers/{id}/products/price-and-inventory', $payload);
        if ($r['status'] === 200 && !empty($r['json']['batchRequestId'])) {
            return ['ok' => true, 'ref' => (string) $r['json']['batchRequestId']];
        }
        // aynı istek 15 dakika içinde tekrar edilirse Trendyol reddeder: değişiklik yok demektir
        if (str_contains($r['body'], '15 dakika')) {
            return ['ok' => true, 'ref' => '', 'message' => 'Değişiklik yok (aynı istek 15 dakika içinde gönderilmiş).'];
        }
        return ['ok' => false, 'message' => $this->error($r)];
    }

    public function fetchOrders(array $config, int $since): array
    {
        $start = max($since, time() - 13 * 86400) * 1000;
        $end = time() * 1000;
        $orders = [];
        for ($page = 0; $page < 50; $page++) {
            $r = $this->call($config, 'GET', '/integration/order/sellers/{id}/v2/orders?' . http_build_query(['startDate' => $start, 'endDate' => $end,
                'page' => $page, 'size' => 200, 'orderByField' => 'PackageLastModifiedDate', 'orderByDirection' => 'ASC']));
            if ($r['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($r), 'orders' => $orders];
            }
            foreach ((array) ($r['json']['content'] ?? []) as $p) {
                $orders[] = self::order((array) $p);
            }
            if ($page + 1 >= (int) ($r['json']['totalPages'] ?? 1)) {
                break;
            }
        }
        return ['ok' => true, 'orders' => $orders];
    }

    /** Trendyol paketini ortak sipariş biçimine çevirir. @return array<string, mixed> */
    public static function order(array $p): array
    {
        $addr = function (array $a): array {
            return ['full_name' => trim((string) ($a['fullName'] ?? (($a['firstName'] ?? '') . ' ' . ($a['lastName'] ?? '')))), 'phone' => (string) ($a['phone'] ?? ''),
                'city' => (string) ($a['city'] ?? ''), 'district' => (string) ($a['district'] ?? ''),
                'address' => trim((string) ($a['fullAddress'] ?? trim(($a['address1'] ?? '') . ' ' . ($a['address2'] ?? '')))), 'postcode' => (string) ($a['postalCode'] ?? ''),
                'company' => (string) ($a['company'] ?? ''), 'tax_number' => (string) ($a['taxNumber'] ?? ''), 'tax_office' => (string) ($a['taxOffice'] ?? '')];
        };
        $status = match ((string) ($p['shipmentPackageStatus'] ?? $p['status'] ?? '')) {
            'Cancelled', 'UnSupplied' => 'cancelled',
            'Shipped', 'AtCollectionPoint' => 'shipped',
            'Delivered' => 'delivered',
            'Returned', 'UnDelivered' => 'returned',
            default => 'new',
        };
        $lines = [];
        foreach ((array) ($p['lines'] ?? []) as $l) {
            $lines[] = ['barcode' => (string) ($l['barcode'] ?? ''), 'sku' => (string) ($l['stockCode'] ?? $l['merchantSku'] ?? ''), 'name' => (string) ($l['productName'] ?? ''),
                'qty' => max(1, (int) ($l['quantity'] ?? 1)), 'unit_price' => (float) ($l['lineUnitPrice'] ?? $l['price'] ?? 0), 'vat_rate' => (int) ($l['vatRate'] ?? 20)];
        }
        $date = (int) ($p['orderDate'] ?? 0);
        return [
            'remote_id' => (string) ($p['shipmentPackageId'] ?? $p['id'] ?? ''), 'number' => (string) ($p['orderNumber'] ?? ''), 'status' => $status,
            'date' => $date > 0 ? date('Y-m-d H:i:s', (int) floor($date / 1000)) : date('Y-m-d H:i:s'),
            'total' => (float) ($p['packageTotalPrice'] ?? $p['totalPrice'] ?? 0),
            'customer' => ['name' => trim(($p['customerFirstName'] ?? '') . ' ' . ($p['customerLastName'] ?? '')), 'email' => (string) ($p['customerEmail'] ?? ''),
                'phone' => (string) ($p['shipmentAddress']['phone'] ?? '')],
            'shipping' => $addr((array) ($p['shipmentAddress'] ?? [])), 'billing' => $addr((array) ($p['invoiceAddress'] ?? [])),
            'lines' => $lines, 'carrier' => (string) ($p['cargoProviderName'] ?? ''), 'tracking_number' => (string) ($p['cargoTrackingNumber'] ?? ''),
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        [$page, $token] = array_pad(explode('|', $cursor, 2), 2, '');
        $q = ['size' => 100];
        if ($token !== '') {
            $q['nextPageToken'] = $token;
        } else {
            $q['page'] = (int) $page;
        }
        $r = $this->call($config, 'GET', '/integration/product/sellers/{id}/products/approved?' . http_build_query($q));
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $items = [];
        foreach ((array) ($r['json']['content'] ?? []) as $c) {
            $images = [];
            foreach ((array) ($c['images'] ?? []) as $im) {
                $u = (string) ($im['url'] ?? '');
                if ($u !== '') {
                    $images[] = str_starts_with($u, 'http') ? $u : 'https://cdn.dsmcdn.com' . $u;
                }
            }
            foreach ((array) ($c['variants'] ?? [[]]) as $v) {
                $items[] = ['barcode' => (string) ($v['barcode'] ?? ''), 'sku' => (string) ($v['stockCode'] ?? ''), 'group' => (string) ($c['productMainId'] ?? ''),
                    'name' => (string) ($c['title'] ?? ''), 'description' => (string) ($c['description'] ?? ''), 'price' => (string) ($v['price']['salePrice'] ?? ''),
                    'list_price' => (string) ($v['price']['listPrice'] ?? ''), 'stock' => (string) ($v['stock']['quantity'] ?? ''), 'brand' => (string) ($c['brand']['name'] ?? ''),
                    'category' => (string) ($c['category']['name'] ?? ''), 'images' => $images, 'vat' => (string) ($v['vatRate'] ?? '')];
            }
        }
        $total = (int) ($r['json']['totalPages'] ?? 0);
        $next = null;
        if (!empty($r['json']['nextPageToken']) && ((int) $page + 1) * 100 >= 10000) {
            $next = ((int) $page + 1) . '|' . $r['json']['nextPageToken'];
        } elseif ((int) $page + 1 < $total) {
            $next = (string) ((int) $page + 1);
        }
        return ['ok' => true, 'items' => $items, 'next' => $next];
    }

    /** POST .../products/buybox-information (en fazla 10 barkod, storeFrontCode başlığı zorunlu) */
    public function buybox(array $config, array $barcodes): array
    {
        $r = $this->call($config, 'POST', '/integration/product/sellers/{id}/products/buybox-information', ['barcodes' => array_values(array_slice($barcodes, 0, 10))],
            ['storeFrontCode' => strtoupper(trim((string) ($config['storefront'] ?? '')) ?: 'TR')]);
        if ($r['status'] !== 200) {
            throw new \RuntimeException($this->error($r));
        }
        $out = [];
        foreach ((array) ($r['json']['buyboxInfo'] ?? []) as $b) {
            $out[(string) ($b['barcode'] ?? '')] = ['order' => (int) ($b['buyboxOrder'] ?? 0), 'price' => (float) ($b['buyboxPrice'] ?? 0),
                'second' => (float) ($b['secondBuyboxPrice'] ?? 0), 'multiple' => !empty($b['hasMultipleSeller'])];
        }
        return $out;
    }
}
