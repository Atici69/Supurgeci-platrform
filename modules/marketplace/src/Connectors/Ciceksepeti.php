<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * Çiçeksepeti satıcı API'si (ciceksepeti.dev):
 *  - Adres: https://apis.ciceksepeti.com/api/v1/ (test: sandbox-apis.ciceksepeti.com)
 *  - Kimlik: x-api-key başlığı; User-Agent satıcı numarası
 *  - Ürünler: GET Products?PageSize=60&Page=1 (dakikada sınırlı)
 *  - Fiyat/stok: PUT Products/price-and-stock {items: [{stockCode, stockQuantity, listPrice, salesPrice}]} (≤ 200, saniyede 1 istek)
 *  - Siparişler: POST Order/GetOrders {startDate, endDate, pageSize ≤ 100, page} (aralık ≤ 14 gün, 5 sn'de 1 istek); her kayıt bir alt sipariştir
 */
final class Ciceksepeti extends Base
{
    public function code(): string { return 'ciceksepeti'; }
    public function label(): string { return 'Çiçeksepeti'; }
    public function defaultCommission(): float { return 15.0; }

    public function fields(): array
    {
        return [
            ['key' => 'seller_id', 'label' => 'Satıcı numarası', 'type' => 'text'],
            ['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'secret'],
            $this->matchField('sku'),
            ['key' => 'stage', 'label' => 'Test ortamı (sandbox)', 'type' => 'bool'],
        ];
    }

    private function req(array $c, string $method, string $path, ?array $json = null): array
    {
        $base = ($c['stage'] ?? '') === '1' ? 'https://sandbox-apis.ciceksepeti.com/api/v1/' : 'https://apis.ciceksepeti.com/api/v1/';
        return $this->call($method, $base . $path, ['x-api-key' => (string) ($c['api_key'] ?? ''), 'User-Agent' => trim((string) ($c['seller_id'] ?? ''))], $json);
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['seller_id' => 'Satıcı numarası', 'api_key' => 'API anahtarı'])) {
            return ['ok' => false, 'message' => $e];
        }
        $r = $this->req($config, 'GET', 'Products?PageSize=1&Page=1');
        return $r['status'] === 200 ? ['ok' => true, 'message' => 'Bağlantı başarılı. Mağazada ' . (int) ($r['json']['totalCount'] ?? 0) . ' ürün var.']
            : ['ok' => false, 'message' => $this->error($r)];
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $refs = [];
        foreach (array_chunk($items, 200) as $n => $chunk) {
            if ($n > 0) {
                $this->pause(1.1);
            }
            $payload = ['items' => array_map(fn($i) => ['stockCode' => $this->codeOf($i, $config), 'stockQuantity' => max(0, (int) $i['stock']),
                'listPrice' => round(max((float) $i['list_price'], (float) $i['price']), 2), 'salesPrice' => round((float) $i['price'], 2)], $chunk)];
            $r = $this->req($config, 'PUT', 'Products/price-and-stock', $payload);
            if (!in_array($r['status'], [200, 202], true)) {
                return ['ok' => false, 'message' => $this->error($r)];
            }
            $refs[] = (string) ($r['json']['batchId'] ?? '');
        }
        return ['ok' => true, 'ref' => implode(',', array_filter($refs))];
    }

    public function fetchOrders(array $config, int $since): array
    {
        $start = max($since, time() - 13 * 86400);
        $groups = [];
        for ($page = 0; $page < 20; $page++) {
            if ($page > 0) {
                $this->pause(5.2);
            }
            $r = $this->req($config, 'POST', 'Order/GetOrders', ['startDate' => gmdate('Y-m-d\TH:i:s\Z', $start), 'endDate' => gmdate('Y-m-d\TH:i:s\Z', time() + 60),
                'pageSize' => 100, 'page' => $page, 'isOrderStatusActive' => false]);
            if ($r['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($r)];
            }
            $rows = (array) ($r['json']['supplierOrderListWithBranch'] ?? $r['json']['supplierOrderList'] ?? $r['json']['orders'] ?? []);
            foreach ($rows as $row) {
                $groups[(string) ($row['orderId'] ?? $row['orderItemId'] ?? '')][] = (array) $row;
            }
            $count = (int) ($r['json']['orderListCount'] ?? $r['json']['totalCount'] ?? 0);
            if (count($rows) < 100 || ($count > 0 && ($page + 1) * 100 >= $count)) {
                break;
            }
        }
        unset($groups['']);
        $orders = [];
        foreach ($groups as $id => $rows) {
            $orders[] = $this->order($config, (string) $id, $rows);
        }
        return ['ok' => true, 'orders' => $orders];
    }

    public static function mapStatus(mixed $id, string $name): string
    {
        $n = self::lower($name);
        return match (true) {
            str_contains($n, 'iptal') => 'cancelled',
            str_contains($n, 'iade') || in_array((int) $id, [18, 20, 21, 22, 23], true) => 'returned',
            str_contains($n, 'teslim') || (int) $id === 7 => 'delivered',
            str_contains($n, 'kargoya verildi') || str_contains($n, 'arabaya') || in_array((int) $id, [3, 5], true) => 'shipped',
            default => 'new',
        };
    }

    private function order(array $config, string $id, array $rows): array
    {
        $h = $rows[0];
        $rank = ['new' => 0, 'shipped' => 1, 'delivered' => 2, 'returned' => 3, 'cancelled' => 4];
        $status = 'new';
        $lines = [];
        $total = 0.0;
        foreach ($rows as $l) {
            $s = self::mapStatus($l['orderItemStatusId'] ?? $l['orderProductStatusId'] ?? $l['statusId'] ?? 0, (string) ($l['orderProductStatus'] ?? $l['orderItemStatus'] ?? ''));
            if ($s === 'cancelled' && count($rows) > 1) {
                continue;   // çok kalemli siparişte iptal edilen kalem alınmaz
            }
            $status = $rank[$s] > $rank[$status] ? $s : $status;
            $qty = max(1, (int) ($l['quantity'] ?? 1));
            $lineTotal = (float) ($l['totalPrice'] ?? 0);
            $unit = (float) ($l['itemPrice'] ?? 0) > 0 ? (float) $l['itemPrice'] : ($lineTotal > 0 ? $lineTotal / $qty : 0);
            $total += $lineTotal > 0 ? $lineTotal : $unit * $qty;
            $lines[] = $this->line($config, (string) ($l['barcode'] ?? ''), (string) ($l['code'] ?? $l['stockCode'] ?? $l['productCode'] ?? ''),
                (string) ($l['productName'] ?? $l['name'] ?? ''), $qty, $unit, (int) ($l['vatRate'] ?? $l['taxRate'] ?? 0));
        }
        if (!$lines) {
            $status = 'cancelled';
        }
        $date = (string) ($h['orderCreateDate'] ?? $h['orderDate'] ?? '');
        $ship = ['full_name' => (string) ($h['receiverName'] ?? ''), 'phone' => (string) ($h['receiverPhone'] ?? ''), 'city' => (string) ($h['receiverCity'] ?? ''),
            'district' => (string) ($h['receiverDistrict'] ?? ''), 'address' => (string) ($h['receiverAddress'] ?? ''), 'postcode' => (string) ($h['receiverPostalCode'] ?? ''),
            'company' => '', 'tax_number' => '', 'tax_office' => ''];
        $bill = ['full_name' => (string) ($h['invoiceName'] ?? $h['senderName'] ?? $h['customerName'] ?? $ship['full_name']), 'phone' => (string) ($h['senderPhone'] ?? ''),
            'city' => (string) ($h['invoiceCity'] ?? $h['senderCity'] ?? $ship['city']), 'district' => (string) ($h['invoiceDistrict'] ?? $h['senderDistrict'] ?? $ship['district']),
            'address' => (string) ($h['invoiceAddress'] ?? $h['senderAddress'] ?? $ship['address']), 'postcode' => '', 'company' => (string) ($h['invoiceCompanyName'] ?? $h['companyName'] ?? ''),
            'tax_number' => (string) ($h['taxNumber'] ?? $h['invoiceTaxNumber'] ?? ''), 'tax_office' => (string) ($h['taxOffice'] ?? $h['invoiceTaxOffice'] ?? '')];
        return [
            'remote_id' => $id, 'number' => $id, 'status' => $status,
            'date' => $date !== '' && strtotime($date) ? date('Y-m-d H:i:s', (int) strtotime($date)) : date('Y-m-d H:i:s'),
            'total' => round($total, 2),
            'customer' => ['name' => (string) ($h['customerName'] ?? $h['senderName'] ?? $ship['full_name']), 'email' => (string) ($h['invoiceEmail'] ?? $h['customerEmail'] ?? ''), 'phone' => $ship['phone']],
            'shipping' => $ship, 'billing' => $bill, 'lines' => $lines,
            'carrier' => (string) ($h['cargoCompany'] ?? ''), 'tracking_number' => (string) ($h['cargoNumber'] ?? $h['shipmentTrackingNumber'] ?? ''),
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        $page = max(1, (int) $cursor);
        if ($page > 1) {
            $this->pause(5.2);
        }
        $r = $this->req($config, 'GET', 'Products?' . http_build_query(['PageSize' => 60, 'Page' => $page]));
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $items = [];
        $rows = (array) ($r['json']['products'] ?? []);
        foreach ($rows as $p) {
            $items[] = ['barcode' => (string) ($p['barcode'] ?? ''), 'sku' => (string) ($p['stockCode'] ?? ''), 'group' => (string) ($p['mainProductCode'] ?? $p['productCode'] ?? ''),
                'name' => (string) ($p['productName'] ?? ''), 'description' => (string) ($p['description'] ?? ''), 'price' => (string) ($p['salesPrice'] ?? ''),
                'list_price' => (string) ($p['listPrice'] ?? ''), 'stock' => (string) ($p['stockQuantity'] ?? ''), 'brand' => (string) ($p['brandName'] ?? ''),
                'category' => (string) ($p['categoryName'] ?? ''),
                'images' => array_values(array_filter(array_map(fn($im) => is_array($im) ? (string) ($im['url'] ?? $im['imageUrl'] ?? '') : (string) $im, (array) ($p['images'] ?? [])))),
                'vat' => (string) ($p['vatRate'] ?? '')];
        }
        $total = (int) ($r['json']['totalCount'] ?? 0);
        return ['ok' => true, 'items' => $items, 'next' => $rows && $page * 60 < $total ? (string) ($page + 1) : null];
    }
}
