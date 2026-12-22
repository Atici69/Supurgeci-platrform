<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * Pazarama İş Ortağım API'si (API Entegrasyon Dokümanı):
 *  - Jeton: POST https://isortagimgiris.pazarama.com/connect/token (Basic clientId:clientSecret, grant_type=client_credentials,
 *    scope=merchantgatewayapi.fullaccess), 1 saat geçerli
 *  - Adres: https://isortagimapi.pazarama.com
 *  - Ürünler: GET /product/products?Approved=true&Page&Size
 *  - Fiyat: POST /product/updatePrice {items: [{code (barkod), listPrice, salePrice}]} · Stok: POST /product/updateStock {items: [{code, stockCount}]}
 *  - Siparişler: POST /order/getOrdersForApi {pageSize, pageNumber, startDate, endDate} (aralık ≤ 1 ay)
 */
final class Pazarama extends Base
{
    private const API = 'https://isortagimapi.pazarama.com';
    private const TOKEN = 'https://isortagimgiris.pazarama.com/connect/token';

    public function code(): string { return 'pazarama'; }
    public function label(): string { return 'Pazarama'; }
    public function defaultCommission(): float { return 12.0; }

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text'],
            ['key' => 'client_secret', 'label' => 'Client Secret', 'type' => 'secret'],
        ];
    }

    private function token(array $c, bool $fresh = false): string
    {
        $key = 'token_' . substr(sha1((string) ($c['client_id'] ?? '')), 0, 10);
        if (!$fresh && ($t = $this->cacheGet($key)) !== null) {
            return $t;
        }
        $r = $this->call('POST', self::TOKEN, ['Authorization' => 'Basic ' . base64_encode(trim((string) ($c['client_id'] ?? '')) . ':' . ($c['client_secret'] ?? '')),
            'Content-Type' => 'application/x-www-form-urlencoded'], null, http_build_query(['grant_type' => 'client_credentials', 'scope' => 'merchantgatewayapi.fullaccess']));
        $t = (string) ($r['json']['access_token'] ?? $r['json']['data']['accessToken'] ?? '');
        if ($r['status'] !== 200 || $t === '') {
            throw new \RuntimeException($r['status'] === 400 || $r['status'] === 401 ? 'Pazarama Client ID ya da Client Secret hatalı.' : $this->error($r));
        }
        $this->cacheSet($key, $t, max(60, (int) ($r['json']['expires_in'] ?? 3600) - 120));
        return $t;
    }

    private function req(array $c, string $method, string $path, ?array $json = null): array
    {
        $r = $this->call($method, self::API . $path, ['Authorization' => 'Bearer ' . $this->token($c)], $json);
        if ($r['status'] === 401) {   // jeton süresi dolmuş olabilir
            $r = $this->call($method, self::API . $path, ['Authorization' => 'Bearer ' . $this->token($c, true)], $json);
        }
        return $r;
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['client_id' => 'Client ID', 'client_secret' => 'Client Secret'])) {
            return ['ok' => false, 'message' => $e];
        }
        try {
            $r = $this->req($config, 'GET', '/product/products?Approved=true&Page=1&Size=1');
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        return $r['status'] === 200 ? ['ok' => true, 'message' => 'Bağlantı başarılı.'] : ['ok' => false, 'message' => $this->error($r)];
    }

    /** Pazarama yanıtında başarısız kalemler: {data: {fail: [{code, error}]}} ya da {fail: [...]} */
    private static function fails(array $r): array
    {
        $out = [];
        $d = is_array($r['json']) ? (array) ($r['json']['data'] ?? $r['json']) : [];
        foreach ((array) ($d['fail'] ?? []) as $f) {
            $f = (array) $f;
            $out[(string) ($f['code'] ?? '')] = (string) ($f['error'] ?? $f['message'] ?? 'Reddedildi');
        }
        unset($out['']);
        return $out;
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $price = $stock = [];
        foreach ($items as $i) {
            $price[] = ['code' => (string) $i['barcode'], 'listPrice' => round(max((float) $i['list_price'], (float) $i['price']), 2), 'salePrice' => round((float) $i['price'], 2)];
            $stock[] = ['code' => (string) $i['barcode'], 'stockCount' => max(0, (int) $i['stock'])];
        }
        $p = $this->req($config, 'POST', '/product/updatePrice', ['items' => $price]);
        if ($p['status'] !== 200 || (is_array($p['json']) && ($p['json']['success'] ?? true) === false)) {
            return ['ok' => false, 'message' => $this->error($p)];
        }
        $s = $this->req($config, 'POST', '/product/updateStock', ['items' => $stock]);
        if ($s['status'] !== 200 || (is_array($s['json']) && ($s['json']['success'] ?? true) === false)) {
            return ['ok' => false, 'message' => $this->error($s)];
        }
        $errors = self::fails($p) + self::fails($s);
        return ['ok' => true, 'errors' => $errors];
    }

    public static function itemStatus(int $s): string
    {
        return match ($s) {
            13 => 'cancelled',
            5 => 'shipped',
            11, 9 => 'delivered',
            14, 7, 8, 10 => 'returned',
            default => 'new',
        };
    }

    public function fetchOrders(array $config, int $since): array
    {
        $start = max($since, time() - 29 * 86400);
        $orders = [];
        for ($page = 1; $page <= 20; $page++) {
            $r = $this->req($config, 'POST', '/order/getOrdersForApi', ['pageSize' => 100, 'pageNumber' => $page,
                'startDate' => date('Y-m-d H:i', $start), 'endDate' => date('Y-m-d H:i', time() + 120)]);
            if ($r['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($r), 'orders' => $orders];
            }
            $rows = (array) ($r['json']['data'] ?? []);
            foreach ($rows as $o) {
                $orders[] = $this->order($config, (array) $o);
            }
            if (count($rows) < 100) {
                break;
            }
        }
        return ['ok' => true, 'orders' => $orders];
    }

    private function order(array $config, array $o): array
    {
        $addr = fn(array $a) => ['full_name' => (string) ($a['nameSurname'] ?? ''), 'phone' => (string) ($a['phoneNumber'] ?? ''), 'city' => (string) ($a['cityName'] ?? ''),
            'district' => (string) ($a['districtName'] ?? ''), 'address' => trim(($a['neighborhoodName'] ?? '') . ' ' . ($a['addressDetail'] ?? $a['displayAddressText'] ?? '')),
            'postcode' => '', 'company' => (string) ($a['companyName'] ?? ''), 'tax_number' => (string) ($a['taxNumber'] ?? ''), 'tax_office' => (string) ($a['taxOffice'] ?? '')];
        $lines = [];
        $statuses = [];
        $carrier = $tracking = '';
        foreach ((array) ($o['items'] ?? []) as $i) {
            $st = self::itemStatus((int) ($i['orderItemStatus'] ?? 3));
            $statuses[] = $st;
            if ($st === 'cancelled') {
                continue;
            }
            $p = (array) ($i['product'] ?? []);
            $qty = max(1, (int) ($i['quantity'] ?? 1));
            $total = (float) ($i['totalPrice'] ?? 0);
            $unit = (float) ($i['salePrice'] ?? 0) > 0 ? (float) $i['salePrice'] : ($total > 0 ? $total / $qty : 0);
            $lines[] = $this->line($config, (string) ($p['code'] ?? ''), (string) ($p['stockCode'] ?? ''), (string) ($p['name'] ?? ''), $qty, $unit, (int) ($p['vatRate'] ?? 0), 'barcode');
            $carrier = $carrier ?: (string) ($i['cargo']['companyName'] ?? '');
            $tracking = $tracking ?: (string) ($i['cargo']['trackingNumber'] ?? '');
        }
        $status = !$lines ? 'cancelled' : (in_array('returned', $statuses, true) ? 'returned' : (in_array('delivered', $statuses, true) ? 'delivered'
            : (in_array('shipped', $statuses, true) ? 'shipped' : 'new')));
        $date = (string) ($o['orderDate'] ?? '');
        return [
            'remote_id' => (string) ($o['orderId'] ?? $o['orderNumber'] ?? ''), 'number' => (string) ($o['orderNumber'] ?? ''), 'status' => $status,
            'date' => $date !== '' && strtotime($date) ? date('Y-m-d H:i:s', (int) strtotime($date)) : date('Y-m-d H:i:s'),
            'total' => (float) ($o['orderAmount'] ?? 0),
            'customer' => ['name' => (string) ($o['customerName'] ?? ''), 'email' => (string) ($o['customerEmail'] ?? ''), 'phone' => (string) ($o['shipmentAddress']['phoneNumber'] ?? '')],
            'shipping' => $addr((array) ($o['shipmentAddress'] ?? [])), 'billing' => $addr((array) ($o['billingAddress'] ?? [])),
            'lines' => $lines, 'carrier' => $carrier, 'tracking_number' => $tracking,
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        $page = max(1, (int) $cursor);
        $r = $this->req($config, 'GET', '/product/products?' . http_build_query(['Approved' => 'true', 'Page' => $page, 'Size' => 100]));
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $rows = (array) ($r['json']['data'] ?? []);
        $items = [];
        foreach ($rows as $p) {
            $items[] = ['barcode' => (string) ($p['code'] ?? ''), 'sku' => (string) ($p['stockCode'] ?? ''), 'group' => (string) ($p['groupCode'] ?? ''),
                'name' => (string) ($p['displayName'] ?? $p['name'] ?? ''), 'description' => (string) ($p['description'] ?? ''), 'price' => (string) ($p['salePrice'] ?? ''),
                'list_price' => (string) ($p['listPrice'] ?? ''), 'stock' => (string) ($p['stockCount'] ?? ''), 'brand' => (string) ($p['brandName'] ?? ''),
                'category' => (string) ($p['categoryName'] ?? ''),
                'images' => array_values(array_filter(array_map(fn($im) => is_array($im) ? (string) ($im['imageUrl'] ?? $im['url'] ?? '') : (string) $im, (array) ($p['images'] ?? [])))),
                'vat' => (string) ($p['vatRate'] ?? '')];
        }
        return ['ok' => true, 'items' => $items, 'next' => count($rows) >= 100 ? (string) ($page + 1) : null];
    }
}
