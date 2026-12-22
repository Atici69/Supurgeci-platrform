<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * Ozon Seller API (docs.ozon.ru/api/seller), https://api-seller.ozon.ru:
 *  - Kimlik: Client-Id ve Api-Key başlıkları
 *  - Fiyat: POST /v1/product/import/prices {prices: [{offer_id, price, old_price, currency_code}]} (≤ 1000)
 *  - Stok: POST /v2/products/stocks {stocks: [{offer_id, stock, warehouse_id}]} (≤ 100, satıcının kendi deposu: FBS)
 *  - Siparişler (FBS gönderileri): POST /v3/posting/fbs/list
 *  - Ürünler: POST /v3/product/list + /v3/product/info/list
 */
final class Ozon extends Base
{
    private const API = 'https://api-seller.ozon.ru';

    public function code(): string { return 'ozon'; }
    public function label(): string { return 'Ozon'; }
    public function defaultCommission(): float { return 15.0; }

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Client-Id', 'type' => 'text'],
            ['key' => 'api_key', 'label' => 'Api-Key', 'type' => 'secret'],
            ['key' => 'warehouse_id', 'label' => 'Depo ID (FBS)', 'type' => 'text', 'help' => 'Ozon satıcı panelinde Lojistik > Depolar bölümündeki depo numarası.'],
            ['key' => 'currency', 'label' => 'Fiyat para birimi', 'type' => 'select', 'options' => ['RUB' => 'Ruble', 'CNY' => 'Yuan', 'USD' => 'Dolar', 'EUR' => 'Euro', 'KZT' => 'Tenge', 'BYN' => 'Belarus rublesi'],
                'default' => 'RUB', 'help' => 'Ozon hesabınızda tanımlı para birimi.'],
            $this->fxField('RUB=0,42; USD=34,20'),
            $this->matchField('sku'),
        ];
    }

    private function cur(array $c): string
    {
        return in_array($c['currency'] ?? '', ['RUB', 'CNY', 'USD', 'EUR', 'KZT', 'BYN'], true) ? (string) $c['currency'] : 'RUB';
    }

    private function req(array $c, string $path, array $json): array
    {
        return $this->call('POST', self::API . $path, ['Client-Id' => trim((string) ($c['client_id'] ?? '')), 'Api-Key' => (string) ($c['api_key'] ?? '')], $json);
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['client_id' => 'Client-Id', 'api_key' => 'Api-Key'])) {
            return ['ok' => false, 'message' => $e];
        }
        $r = $this->req($config, '/v3/product/list', ['filter' => ['visibility' => 'ALL'], 'last_id' => '', 'limit' => 1]);
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $msg = 'Bağlantı başarılı. Mağazada ' . (int) ($r['json']['result']['total'] ?? 0) . ' ürün var.';
        return ['ok' => true, 'message' => $msg . (trim((string) ($config['warehouse_id'] ?? '')) === '' ? ' Stok göndermek için depo ID girin.' : '')];
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $cur = $this->cur($config);
        $errors = [];
        $prices = [];
        foreach ($items as $i) {
            $p = $this->toCurrency((float) $i['price'], $cur, $config);
            $old = (float) $i['list_price'] > (float) $i['price'] ? $this->toCurrency((float) $i['list_price'], $cur, $config) : 0;
            $prices[] = ['offer_id' => $this->codeOf($i, $config), 'price' => number_format($p, 2, '.', ''), 'old_price' => $old > $p ? number_format($old, 2, '.', '') : '0',
                'currency_code' => $cur];
        }
        $codeToBarcode = [];
        foreach ($items as $i) {
            $codeToBarcode[$this->codeOf($i, $config)] = (string) $i['barcode'];
        }
        $r = $this->req($config, '/v1/product/import/prices', ['prices' => $prices]);
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $collect = function (array $res) use (&$errors, $codeToBarcode) {
            foreach ((array) ($res['json']['result'] ?? []) as $x) {
                if (empty($x['updated']) && !empty($x['errors'])) {
                    $bc = $codeToBarcode[(string) ($x['offer_id'] ?? '')] ?? '';
                    if ($bc !== '') {
                        $errors[$bc] = 'Ozon: ' . mb_substr((string) ($x['errors'][0]['message'] ?? $x['errors'][0]['code'] ?? 'reddedildi'), 0, 200);
                    }
                }
            }
        };
        $collect($r);
        $wh = (int) preg_replace('/\D/', '', (string) ($config['warehouse_id'] ?? ''));
        if ($wh <= 0) {
            return ['ok' => true, 'errors' => $errors, 'message' => 'Fiyatlar gönderildi; stok için Ozon depo ID girilmeli.'];
        }
        foreach (array_chunk($items, 100) as $n => $chunk) {
            if ($n > 0) {
                $this->pause(0.5);
            }
            $s = $this->req($config, '/v2/products/stocks', ['stocks' => array_map(fn($i) => ['offer_id' => $this->codeOf($i, $config), 'stock' => max(0, (int) $i['stock']),
                'warehouse_id' => $wh], $chunk)]);
            if ($s['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($s), 'errors' => $errors];
            }
            $collect($s);
        }
        return ['ok' => true, 'errors' => $errors];
    }

    public static function mapStatus(string $s): string
    {
        return match ($s) {
            'cancelled', 'not_accepted' => 'cancelled',
            'delivering', 'driver_pickup', 'sent_by_seller', 'arbitration', 'client_arbitration' => 'shipped',
            'delivered' => 'delivered',
            default => 'new',   // awaiting_registration, acceptance_in_progress, awaiting_approve, awaiting_packaging, awaiting_deliver
        };
    }

    public function fetchOrders(array $config, int $since): array
    {
        $cur = $this->cur($config);
        $from = gmdate('Y-m-d\TH:i:s\Z', max($since, time() - 30 * 86400));
        $orders = [];
        for ($offset = 0, $page = 0; $page < 20; $page++, $offset += 1000) {
            $r = $this->req($config, '/v3/posting/fbs/list', ['dir' => 'ASC', 'limit' => 1000, 'offset' => $offset,
                'filter' => ['since' => gmdate('Y-m-d\TH:i:s\Z', time() - 90 * 86400), 'to' => gmdate('Y-m-d\TH:i:s\Z', time() + 60),
                    'last_changed_status_date' => ['from' => $from, 'to' => gmdate('Y-m-d\TH:i:s\Z', time() + 60)]],
                'with' => ['analytics_data' => true, 'financial_data' => false]]);
            if ($r['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($r), 'orders' => $orders];
            }
            foreach ((array) ($r['json']['result']['postings'] ?? []) as $p) {
                try {
                    $orders[] = $this->order($config, (array) $p, $cur);
                } catch (\RuntimeException $e) {
                    return ['ok' => false, 'message' => $e->getMessage(), 'orders' => $orders];
                }
            }
            if (empty($r['json']['result']['has_next'])) {
                break;
            }
        }
        return ['ok' => true, 'orders' => $orders];
    }

    private function order(array $config, array $p, string $cur): array
    {
        $lines = [];
        $total = 0.0;
        foreach ((array) ($p['products'] ?? []) as $x) {
            $qty = max(1, (int) ($x['quantity'] ?? 1));
            $unit = $this->toTry((float) ($x['price'] ?? 0), (string) ($x['currency_code'] ?? $cur), $config);
            $total += $unit * $qty;
            $lines[] = $this->line($config, '', (string) ($x['offer_id'] ?? ''), (string) ($x['name'] ?? ''), $qty, $unit, 0);
        }
        $a = (array) ($p['analytics_data'] ?? []);
        $cust = (array) ($p['customer'] ?? []);
        $ad = (array) ($cust['address'] ?? []);
        $addr = ['full_name' => (string) ($cust['name'] ?? $p['addressee']['name'] ?? ''), 'phone' => (string) ($cust['phone'] ?? $p['addressee']['phone'] ?? ''),
            'city' => (string) ($ad['city'] ?? $a['city'] ?? ''), 'district' => (string) ($ad['district'] ?? $a['region'] ?? ''),
            'address' => (string) ($ad['address_tail'] ?? $ad['address'] ?? ''), 'postcode' => (string) ($ad['zip_code'] ?? ''), 'company' => '', 'tax_number' => '', 'tax_office' => ''];
        $date = (string) ($p['in_process_at'] ?? $p['created_at'] ?? '');
        return [
            'remote_id' => (string) ($p['posting_number'] ?? ''), 'number' => (string) ($p['posting_number'] ?? ''), 'status' => self::mapStatus((string) ($p['status'] ?? '')),
            'date' => $date !== '' && strtotime($date) ? date('Y-m-d H:i:s', (int) strtotime($date)) : date('Y-m-d H:i:s'),
            'total' => round($total, 2), 'customer' => ['name' => $addr['full_name'], 'email' => '', 'phone' => $addr['phone']],
            'shipping' => $addr, 'billing' => $addr, 'lines' => $lines,
            'carrier' => (string) ($p['delivery_method']['tpl_provider'] ?? ''), 'tracking_number' => (string) ($p['tracking_number'] ?? ''),
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        $r = $this->req($config, '/v3/product/list', ['filter' => ['visibility' => 'ALL'], 'last_id' => $cursor, 'limit' => 100]);
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $ids = array_values(array_filter(array_map(fn($x) => (string) ($x['offer_id'] ?? ''), (array) ($r['json']['result']['items'] ?? []))));
        if (!$ids) {
            return ['ok' => true, 'items' => [], 'next' => null];
        }
        $info = $this->req($config, '/v3/product/info/list', ['offer_id' => $ids]);
        if ($info['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($info)];
        }
        $items = [];
        try {
            foreach ((array) ($info['json']['items'] ?? $info['json']['result']['items'] ?? []) as $p) {
                $cur = (string) ($p['currency_code'] ?? $this->cur($config));
                $stock = 0;
                foreach ((array) ($p['stocks']['stocks'] ?? []) as $s) {
                    $stock += (int) ($s['present'] ?? 0) - (int) ($s['reserved'] ?? 0);
                }
                $images = array_values(array_unique(array_filter(array_merge((array) ($p['primary_image'] ?? []), (array) ($p['images'] ?? [])), 'is_string')));
                $items[] = ['barcode' => (string) ($p['barcodes'][0] ?? $p['barcode'] ?? ''), 'sku' => (string) ($p['offer_id'] ?? ''), 'group' => '', 'name' => (string) ($p['name'] ?? ''),
                    'description' => '', 'price' => (string) $this->toTry((float) ($p['price'] ?? 0), $cur, $config),
                    'list_price' => (float) ($p['old_price'] ?? 0) > 0 ? (string) $this->toTry((float) $p['old_price'], $cur, $config) : '', 'stock' => (string) max(0, $stock),
                    'brand' => '', 'category' => '', 'images' => $images, 'vat' => ''];
            }
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $last = (string) ($r['json']['result']['last_id'] ?? '');
        return ['ok' => true, 'items' => $items, 'next' => $last !== '' && count($ids) >= 100 ? $last : null];
    }
}
