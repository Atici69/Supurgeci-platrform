<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * İdefix satıcı API'si (developer.idefix.com):
 *  - Kimlik: X-API-KEY = base64(API Key:API Secret)
 *  - Fiyat/stok: POST https://merchantapi.idefix.com/pim/catalog/{vendorId}/inventory-upload {items: [{barcode, price, comparePrice, inventoryQuantity}]}
 *  - Ürünler: GET https://merchantapi.idefix.com/pim/pool/{vendorId}/list?page&limit
 *  - Siparişler (sevkiyatlar): GET https://merchantapi.idefix.com/oms/{vendorId}/list?startDate&endDate ("Y/m/d H:i:s") &page&limit
 *    Sevkiyattaki her kalem bir adettir; aynı barkodlu kalemler toplanır.
 */
final class Idefix extends Base
{
    private const API = 'https://merchantapi.idefix.com';

    public function code(): string { return 'idefix'; }
    public function label(): string { return 'İdefix'; }
    public function defaultCommission(): float { return 12.0; }

    public function fields(): array
    {
        return [
            ['key' => 'vendor_id', 'label' => 'Satıcı ID', 'type' => 'text'],
            ['key' => 'api_key', 'label' => 'API Key', 'type' => 'text'],
            ['key' => 'api_secret', 'label' => 'API Secret', 'type' => 'secret'],
        ];
    }

    private function req(array $c, string $method, string $path, ?array $json = null): array
    {
        $vendor = rawurlencode(trim((string) ($c['vendor_id'] ?? '')));
        return $this->call($method, self::API . str_replace('{vendor}', $vendor, $path),
            ['X-API-KEY' => base64_encode(trim((string) ($c['api_key'] ?? '')) . ':' . ($c['api_secret'] ?? ''))], $json);
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['vendor_id' => 'Satıcı ID', 'api_key' => 'API Key', 'api_secret' => 'API Secret'])) {
            return ['ok' => false, 'message' => $e];
        }
        $r = $this->req($config, 'GET', '/pim/pool/{vendor}/list?page=1&limit=1');
        return $r['status'] === 200 ? ['ok' => true, 'message' => 'Bağlantı başarılı.'] : ['ok' => false, 'message' => $this->error($r)];
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $payload = ['items' => array_map(fn($i) => ['barcode' => (string) $i['barcode'], 'price' => round((float) $i['price'], 2),
            'comparePrice' => (float) $i['list_price'] > (float) $i['price'] ? round((float) $i['list_price'], 2) : 0, 'inventoryQuantity' => max(0, (int) $i['stock'])], $items)];
        $r = $this->req($config, 'POST', '/pim/catalog/{vendor}/inventory-upload', $payload);
        if (in_array($r['status'], [200, 201, 202], true)) {
            $errors = [];
            foreach ((array) ($r['json']['items'] ?? []) as $it) {
                if (in_array((string) ($it['status'] ?? ''), ['failed', 'error', 'rejected'], true)) {
                    $errors[(string) ($it['barcode'] ?? '')] = (string) ($it['failureReasons'][0] ?? $it['message'] ?? 'İdefix reddetti');
                }
            }
            return ['ok' => true, 'ref' => (string) ($r['json']['batchRequestId'] ?? ''), 'errors' => array_filter($errors, fn($k) => $k !== '', ARRAY_FILTER_USE_KEY)];
        }
        return ['ok' => false, 'message' => $this->error($r)];
    }

    public function fetchOrders(array $config, int $since): array
    {
        $from = date('Y/m/d H:i:s', max($since, time() - 30 * 86400));
        $orders = [];
        for ($page = 1; $page <= 50; $page++) {
            $r = $this->req($config, 'GET', '/oms/{vendor}/list?' . http_build_query(['lastUpdatedAt' => $from, 'page' => $page, 'limit' => 100,
                'sortByField' => 'updateAt', 'sortDirection' => 'asc']));
            if ($r['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($r), 'orders' => $orders];
            }
            foreach ((array) ($r['json']['items'] ?? []) as $s) {
                $orders[] = $this->order((array) $s);
            }
            if ($page >= (int) ($r['json']['pageCount'] ?? 1)) {
                break;
            }
        }
        return ['ok' => true, 'orders' => $orders];
    }

    private function order(array $s): array
    {
        $status = match ((string) ($s['status'] ?? '')) {
            'shipment_cancelled', 'shipment_unsupplied' => 'cancelled',
            'shipment_in_cargo' => 'shipped',
            'shipment_delivered', 'shipment_approved' => 'delivered',
            'shipment_undeliver' => 'returned',
            default => 'new',
        };
        $addr = fn(array $a) => ['full_name' => (string) ($a['fullName'] ?? trim(($a['firstName'] ?? '') . ' ' . ($a['lastName'] ?? ''))), 'phone' => (string) ($a['phone'] ?? ''),
            'city' => (string) ($a['city'] ?? ''), 'district' => (string) ($a['county'] ?? ''), 'address' => (string) ($a['fullAddress'] ?? $a['address1'] ?? ''),
            'postcode' => (string) ($a['postalCode'] ?? ''), 'company' => (string) ($a['company'] ?? ''), 'tax_number' => (string) ($a['taxNumber'] ?? ''), 'tax_office' => (string) ($a['taxOffice'] ?? '')];
        $byCode = [];
        foreach ((array) ($s['items'] ?? []) as $i) {
            if (in_array((string) ($i['itemStatus'] ?? ''), ['cancelled', 'unsupplied', 'shipment_cancelled'], true)) {
                continue;
            }
            $k = (string) ($i['barcode'] ?? $i['merchantSku'] ?? '');
            $unit = (float) ($i['discountedTotalPrice'] ?? 0) > 0 ? (float) $i['discountedTotalPrice'] : (float) ($i['price'] ?? 0);
            if (!isset($byCode[$k])) {
                $byCode[$k] = ['barcode' => (string) ($i['barcode'] ?? ''), 'sku' => (string) ($i['merchantSku'] ?? ''), 'name' => (string) ($i['productName'] ?? ''),
                    'qty' => 0, 'sum' => 0.0, 'vat_rate' => (int) ($i['vatRate'] ?? 20) ?: 20];
            }
            $byCode[$k]['qty'] += max(1, (int) ($i['quantity'] ?? 1));
            $byCode[$k]['sum'] += $unit * max(1, (int) ($i['quantity'] ?? 1));
        }
        $lines = array_values(array_map(fn($l) => ['barcode' => $l['barcode'], 'sku' => $l['sku'], 'name' => $l['name'], 'qty' => $l['qty'],
            'unit_price' => round($l['sum'] / max(1, $l['qty']), 2), 'vat_rate' => $l['vat_rate']], $byCode));
        $date = (string) ($s['orderDate'] ?? $s['createdAt'] ?? '');
        $ship = (array) ($s['shippingAddress'] ?? []);
        return [
            'remote_id' => (string) ($s['id'] ?? ''), 'number' => (string) ($s['orderNumber'] ?? $s['id'] ?? ''), 'status' => $status,
            'date' => $date !== '' && strtotime($date) ? date('Y-m-d H:i:s', (int) strtotime($date)) : date('Y-m-d H:i:s'),
            'total' => (float) ($s['discountedTotalPrice'] ?? $s['totalPrice'] ?? 0),
            'customer' => ['name' => (string) ($s['customerContactName'] ?? ''), 'email' => (string) ($s['customerContactMail'] ?? ''), 'phone' => (string) ($ship['phone'] ?? '')],
            'shipping' => $addr($ship), 'billing' => $addr((array) ($s['invoiceAddress'] ?? [])),
            'lines' => $lines, 'carrier' => (string) ($s['cargoCompany'] ?? ''), 'tracking_number' => (string) ($s['cargoTrackingNumber'] ?? ''),
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        $page = max(1, (int) $cursor);
        $r = $this->req($config, 'GET', '/pim/pool/{vendor}/list?' . http_build_query(['page' => $page, 'limit' => 100]));
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $rows = (array) ($r['json']['products'] ?? []);
        $items = [];
        foreach ($rows as $p) {
            $items[] = ['barcode' => (string) ($p['barcode'] ?? ''), 'sku' => (string) ($p['vendorStockCode'] ?? ''), 'group' => (string) ($p['productMainId'] ?? ''),
                'name' => (string) ($p['title'] ?? ''), 'description' => (string) ($p['description'] ?? ''), 'price' => (string) ($p['price'] ?? ''),
                'list_price' => (string) ($p['comparePrice'] ?? ''), 'stock' => (string) ($p['inventoryQuantity'] ?? ''), 'brand' => (string) ($p['brandName'] ?? ''),
                'category' => (string) ($p['categoryName'] ?? ''),
                'images' => array_values(array_filter(array_map(fn($im) => is_array($im) ? (string) ($im['url'] ?? '') : (string) $im, (array) ($p['images'] ?? [])))),
                'vat' => (string) ($p['vatRate'] ?? '')];
        }
        return ['ok' => true, 'items' => $items, 'next' => count($rows) >= 100 ? (string) ($page + 1) : null];
    }
}
