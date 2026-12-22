<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * N11 REST API (developer.n11.com):
 *  - Kimlik: appkey ve appsecret başlıkları
 *  - Ürünler: GET https://api.n11.com/ms/product-query?page&size (size ≤ 250)
 *  - Fiyat/stok: POST https://api.n11.com/ms/product/tasks/price-stock-update  {payload: {integrator, skus: [{stockCode, listPrice, salePrice, quantity, currencyType}]}} (≤ 1000)
 *  - Siparişler: GET https://api.n11.com/rest/delivery/v1/shipmentPackages?startDate&endDate (ms, en fazla 15 gün) &page&size (≤ 100)
 */
final class N11 extends Base
{
    private const API = 'https://api.n11.com';

    public function code(): string { return 'n11'; }
    public function label(): string { return 'N11'; }
    public function defaultCommission(): float { return 12.0; }

    public function fields(): array
    {
        return [
            ['key' => 'app_key', 'label' => 'App Key', 'type' => 'text'],
            ['key' => 'app_secret', 'label' => 'App Secret', 'type' => 'secret'],
            $this->matchField('sku'),
        ];
    }

    private function req(array $c, string $method, string $path, ?array $json = null): array
    {
        return $this->call($method, self::API . $path, ['appkey' => trim((string) ($c['app_key'] ?? '')), 'appsecret' => (string) ($c['app_secret'] ?? '')], $json);
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['app_key' => 'App Key', 'app_secret' => 'App Secret'])) {
            return ['ok' => false, 'message' => $e];
        }
        $r = $this->req($config, 'GET', '/ms/product-query?page=0&size=1');
        return $r['status'] === 200 ? ['ok' => true, 'message' => 'Bağlantı başarılı. Mağazada ' . (int) ($r['json']['totalElements'] ?? 0) . ' ürün var.']
            : ['ok' => false, 'message' => $this->error($r)];
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $skus = array_map(fn($i) => ['stockCode' => $this->codeOf($i, $config), 'listPrice' => round(max((float) $i['list_price'], (float) $i['price']), 2),
            'salePrice' => round((float) $i['price'], 2), 'quantity' => max(0, (int) $i['stock']), 'currencyType' => 'TL'], array_slice($items, 0, 1000));
        $r = $this->req($config, 'POST', '/ms/product/tasks/price-stock-update', ['payload' => ['integrator' => 'Supurgeci', 'skus' => $skus]]);
        if ($r['status'] === 200 && !empty($r['json']['id']) && ($r['json']['status'] ?? '') !== 'REJECT') {
            return ['ok' => true, 'ref' => (string) $r['json']['id']];
        }
        return ['ok' => false, 'message' => $this->error($r, implode(' ', array_map('strval', (array) ($r['json']['reasons'] ?? []))))];
    }

    public function fetchOrders(array $config, int $since): array
    {
        $start = max($since, time() - 14 * 86400) * 1000;
        $end = time() * 1000;
        $orders = [];
        for ($page = 0; $page < 50; $page++) {
            $r = $this->req($config, 'GET', '/rest/delivery/v1/shipmentPackages?' . http_build_query(['startDate' => $start, 'endDate' => $end, 'page' => $page, 'size' => 100,
                'orderByField' => 'true', 'orderByDirection' => 'ASC']));
            if ($r['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($r), 'orders' => $orders];
            }
            foreach ((array) ($r['json']['content'] ?? []) as $p) {
                $orders[] = $this->order($config, (array) $p);
            }
            if ($page + 1 >= (int) ($r['json']['totalPages'] ?? 1)) {
                break;
            }
        }
        return ['ok' => true, 'orders' => $orders];
    }

    public function order(array $config, array $p): array
    {
        $addr = fn(array $a, bool $bill = false) => ['full_name' => (string) ($a['fullName'] ?? ''), 'phone' => (string) ($a['gsm'] ?? ''), 'city' => (string) ($a['city'] ?? ''),
            'district' => (string) ($a['district'] ?? ''), 'address' => trim(($a['neighborhood'] ?? '') . ' ' . ($a['address'] ?? '')), 'postcode' => (string) ($a['postalCode'] ?? ''),
            'company' => $bill && ($a['invoiceType'] ?? '') == 2 ? (string) ($a['fullName'] ?? '') : '', 'tax_number' => $bill ? (string) ($a['taxId'] ?? '') : '',
            'tax_office' => $bill ? (string) ($a['taxHouse'] ?? '') : ''];
        $status = match ((string) ($p['shipmentPackageStatus'] ?? '')) {
            'Cancelled', 'UnSupplied' => 'cancelled',
            'Shipped' => 'shipped',
            'Delivered' => 'delivered',
            default => 'new',
        };
        $lines = [];
        foreach ((array) ($p['lines'] ?? []) as $l) {
            $qty = max(1, (int) ($l['quantity'] ?? 1));
            $unit = (float) ($l['sellerDiscountedPrice'] ?? 0) > 0 ? (float) $l['sellerDiscountedPrice'] : (float) ($l['price'] ?? 0);
            $lines[] = $this->line($config, (string) ($l['barcode'] ?? ''), (string) ($l['stockCode'] ?? ''), (string) ($l['productName'] ?? ''), $qty, $unit, (int) ($l['vatRate'] ?? 0));
        }
        $hist = (array) ($p['packageHistories'] ?? []);
        $created = (int) ($hist[0]['createdDate'] ?? $p['lastModifiedDate'] ?? 0);
        $ship = (array) ($p['shippingAddress'] ?? []);
        return [
            'remote_id' => (string) ($p['id'] ?? ''), 'number' => (string) ($p['orderNumber'] ?? ''), 'status' => $status,
            'date' => $created > 0 ? date('Y-m-d H:i:s', (int) floor($created / 1000)) : date('Y-m-d H:i:s'),
            'total' => (float) ($p['totalAmount'] ?? 0),
            'customer' => ['name' => (string) ($p['customerfullName'] ?? $ship['fullName'] ?? ''), 'email' => (string) ($p['customerEmail'] ?? ''), 'phone' => (string) ($ship['gsm'] ?? '')],
            'shipping' => $addr($ship), 'billing' => $addr((array) ($p['billingAddress'] ?? []), true),
            'lines' => $lines, 'carrier' => (string) ($p['cargoProviderName'] ?? ''), 'tracking_number' => (string) ($p['cargoTrackingNumber'] ?? ''),
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        $page = (int) $cursor;
        $r = $this->req($config, 'GET', '/ms/product-query?' . http_build_query(['page' => $page, 'size' => 250]));
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $items = [];
        foreach ((array) ($r['json']['content'] ?? []) as $p) {
            $brand = '';
            foreach ((array) ($p['attributes'] ?? []) as $a) {
                if (mb_strtolower((string) ($a['attributeName'] ?? '')) === 'marka') {
                    $brand = (string) ($a['attributeValue'] ?? $a['value'] ?? '');
                }
            }
            $items[] = ['barcode' => (string) ($p['barcode'] ?? ''), 'sku' => (string) ($p['stockCode'] ?? ''), 'group' => (string) ($p['productMainId'] ?? ''),
                'name' => (string) ($p['title'] ?? ''), 'description' => (string) ($p['description'] ?? ''), 'price' => (string) ($p['salePrice'] ?? ''),
                'list_price' => (string) ($p['listPrice'] ?? ''), 'stock' => (string) ($p['quantity'] ?? ''), 'brand' => $brand, 'category' => (string) ($p['categoryId'] ?? ''),
                'images' => array_values(array_map('strval', (array) ($p['imageUrls'] ?? []))), 'vat' => (string) ($p['vatRate'] ?? '')];
        }
        $content = (array) ($r['json']['content'] ?? []);
        return ['ok' => true, 'items' => $items, 'next' => $content && $page + 1 < (int) ($r['json']['totalPages'] ?? 0) ? (string) ($page + 1) : null];
    }
}
