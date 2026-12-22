<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * Hepsiburada satıcı API'si (developers.hepsiburada.com):
 *  - Kimlik: Basic (Merchant ID : servis anahtarı), User-Agent = Hepsiburada'nın verdiği entegratör kullanıcı adı
 *  - Listeleme: GET listing-external.hepsiburada.com/listings/merchantid/{id}?offset&limit
 *  - Fiyat: POST .../listings/merchantid/{id}/price-uploads   [{hepsiburadaSku, merchantSku, price}]   (en fazla 1000)
 *  - Stok:  POST .../listings/merchantid/{id}/stock-uploads   [{hepsiburadaSku, merchantSku, availableStock}]
 *  - Siparişler (ödemesi tamamlanmış, paketlenmemiş): GET oms-external.hepsiburada.com/orders/merchantid/{id}?offset&limit&beginDate&endDate
 *    İptaller: /orders/merchantid/{id}/cancelled · Kargodakiler: /packages/merchantid/{id}/shipped · Teslim edilenler: /packages/merchantid/{id}/delivered
 *  - Ürün bilgisi: GET mpop.hepsiburada.com/product/api/products/all-products-of-merchant/{id}
 * Test ortamı: aynı adreslerin "-sit" ekli halleri.
 */
final class Hepsiburada extends Base
{
    public function code(): string { return 'hepsiburada'; }
    public function label(): string { return 'Hepsiburada'; }
    public function defaultCommission(): float { return 12.0; }

    public function fields(): array
    {
        return [
            ['key' => 'merchant_id', 'label' => 'Merchant ID', 'type' => 'text'],
            ['key' => 'password', 'label' => 'Servis anahtarı (API şifresi)', 'type' => 'secret'],
            ['key' => 'username', 'label' => 'Entegratör kullanıcı adı (User-Agent)', 'type' => 'text', 'help' => 'Hepsiburada satıcı panelinde entegrasyon bilgilerinde yazan kullanıcı adı.'],
            $this->matchField('sku'),
            ['key' => 'stage', 'label' => 'Test ortamı (SIT)', 'type' => 'bool'],
        ];
    }

    private function host(array $c, string $svc): string
    {
        return 'https://' . $svc . (($c['stage'] ?? '') === '1' ? '-sit' : '') . '.hepsiburada.com';
    }

    private function req(array $c, string $method, string $svc, string $path, ?array $json = null): array
    {
        $id = trim((string) ($c['merchant_id'] ?? ''));
        $headers = ['Authorization' => 'Basic ' . base64_encode($id . ':' . ($c['password'] ?? '')), 'User-Agent' => trim((string) ($c['username'] ?? ''))];
        return $this->call($method, $this->host($c, $svc) . str_replace('{id}', rawurlencode($id), $path), $headers, $json);
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['merchant_id' => 'Merchant ID', 'password' => 'Servis anahtarı', 'username' => 'Entegratör kullanıcı adı'])) {
            return ['ok' => false, 'message' => $e];
        }
        $r = $this->req($config, 'GET', 'listing-external', '/listings/merchantid/{id}?offset=0&limit=1');
        return $r['status'] === 200 ? ['ok' => true, 'message' => 'Bağlantı başarılı. Mağazada ' . (int) ($r['json']['totalCount'] ?? 0) . ' listeleme var.']
            : ['ok' => false, 'message' => $this->error($r)];
    }

    /** Satıcı stok kodu → Hepsiburada SKU eşlemesi (6 saat saklanır). @return array<string, string> */
    private function skuMap(array $config, bool $fresh = false): array
    {
        $cached = $fresh ? null : $this->cacheGet('skumap');
        if ($cached !== null) {
            return (array) json_decode($cached, true);
        }
        $map = [];
        for ($offset = 0, $i = 0; $i < 100; $i++, $offset += 1000) {
            $r = $this->req($config, 'GET', 'listing-external', "/listings/merchantid/{id}?offset=$offset&limit=1000");
            if ($r['status'] !== 200) {
                throw new \RuntimeException($this->error($r));
            }
            $list = (array) ($r['json']['listings'] ?? $r['json']['items'] ?? []);
            foreach ($list as $l) {
                $ms = (string) ($l['merchantSku'] ?? $l['MerchantSku'] ?? '');
                $hb = (string) ($l['hepsiburadaSku'] ?? $l['HepsiburadaSku'] ?? '');
                if ($ms !== '' && $hb !== '') {
                    $map[$ms] = $hb;
                }
            }
            if (count($list) < 1000 || $offset + 1000 >= (int) ($r['json']['totalCount'] ?? 0)) {
                break;
            }
        }
        $this->cacheSet('skumap', (string) json_encode($map, JSON_UNESCAPED_UNICODE), 6 * 3600);
        return $map;
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $map = $this->skuMap($config);
        $missing = array_filter($items, fn($i) => !isset($map[$this->codeOf($i, $config)]));
        if ($missing) {
            $map = $this->skuMap($config, true);   // yeni açılan listelemeler için bir kez tazele
        }
        $prices = $stocks = $errors = [];
        foreach ($items as $i) {
            $ms = $this->codeOf($i, $config);
            if (!isset($map[$ms])) {
                $errors[$i['barcode']] = "Hepsiburada'da \"$ms\" stok koduyla listeleme bulunamadı.";
                continue;
            }
            $prices[] = ['hepsiburadaSku' => $map[$ms], 'merchantSku' => $ms, 'price' => round((float) $i['price'], 2)];
            $stocks[] = ['hepsiburadaSku' => $map[$ms], 'merchantSku' => $ms, 'availableStock' => max(0, (int) $i['stock'])];
        }
        if (!$prices) {
            return ['ok' => true, 'errors' => $errors];
        }
        $p = $this->req($config, 'POST', 'listing-external', '/listings/merchantid/{id}/price-uploads', $prices);
        if (!in_array($p['status'], [200, 201, 202], true)) {
            return ['ok' => false, 'message' => $this->error($p), 'errors' => $errors];
        }
        $s = $this->req($config, 'POST', 'listing-external', '/listings/merchantid/{id}/stock-uploads', $stocks);
        if (!in_array($s['status'], [200, 201, 202], true)) {
            return ['ok' => false, 'message' => $this->error($s), 'errors' => $errors];
        }
        return ['ok' => true, 'ref' => (string) ($p['json']['id'] ?? '') . '/' . (string) ($s['json']['id'] ?? ''), 'errors' => $errors];
    }

    public function fetchOrders(array $config, int $since): array
    {
        $begin = date('Y-m-d H:i', max($since, time() - 30 * 86400));
        $end = date('Y-m-d H:i', time() + 60);
        $groups = [];
        // ödemesi tamamlanmış yeni siparişler (asıl liste); ardından durum değişiklikleri
        foreach (['/orders/merchantid/{id}' => 'new', '/orders/merchantid/{id}/cancelled' => 'cancelled',
                     '/packages/merchantid/{id}/shipped' => 'shipped', '/packages/merchantid/{id}/delivered' => 'delivered'] as $path => $status) {
            for ($offset = 0, $page = 0; $page < 20; $page++, $offset += 100) {
                $r = $this->req($config, 'GET', 'oms-external', $path . '?' . http_build_query(['offset' => $offset, 'limit' => 100, 'beginDate' => $begin, 'endDate' => $end]));
                if ($r['status'] !== 200) {
                    if ($status === 'new') {
                        return ['ok' => false, 'message' => $this->error($r)];
                    }
                    break;   // durum listeleri alınamazsa yeni siparişler yine de işlenir
                }
                $rows = is_array($r['json']) && array_is_list($r['json']) ? $r['json'] : (array) ($r['json']['items'] ?? $r['json']['data'] ?? []);
                foreach ($rows as $row) {
                    foreach (self::flatten((array) $row) as $line) {
                        $no = (string) ($line['orderNumber'] ?? $row['orderNumber'] ?? '');
                        if ($no === '') {
                            continue;
                        }
                        $groups[$no]['status'] = $status === 'new' ? ($groups[$no]['status'] ?? 'new') : $status;
                        $groups[$no]['head'] = $groups[$no]['head'] ?? $row + $line;
                        $groups[$no]['lines'][$status][] = $line;
                    }
                }
                if (count($rows) < 100) {
                    break;
                }
            }
        }
        $orders = [];
        foreach ($groups as $no => $g) {
            $lines = (array) ($g['lines']['new'] ?? reset($g['lines']) ?: []);
            $orders[] = $this->order($config, (string) $no, $g['status'], (array) $g['head'], $lines);
        }
        return ['ok' => true, 'orders' => $orders];
    }

    /** Paket kayıtlarında satırlar "items"/"lineItems" altında, sipariş listesinde her kayıt bir satırdır. */
    private static function flatten(array $row): array
    {
        $lines = (array) ($row['items'] ?? $row['lineItems'] ?? []);
        return $lines ? array_map(fn($l) => (array) $l + ['orderNumber' => $row['orderNumber'] ?? ''], $lines) : [$row];
    }

    private static function money(mixed $v): float
    {
        return is_array($v) ? (float) ($v['amount'] ?? 0) : (float) $v;
    }

    private function order(array $config, string $no, string $status, array $h, array $lines): array
    {
        $ship = (array) ($h['shippingAddress'] ?? []);
        $inv = (array) ($h['invoice'] ?? []);
        $invAddr = (array) ($inv['address'] ?? $h['billingAddress'] ?? $ship);
        $addr = fn(array $a, array $extra = []) => ['full_name' => (string) ($a['name'] ?? $a['fullName'] ?? $h['customerName'] ?? ''), 'phone' => (string) ($a['phoneNumber'] ?? $a['phone'] ?? ''),
            'city' => (string) ($a['city'] ?? ''), 'district' => (string) ($a['town'] ?? $a['district'] ?? $a['county'] ?? ''), 'address' => (string) ($a['address'] ?? ''),
            'postcode' => (string) ($a['postalCode'] ?? ''), 'company' => (string) ($extra['company'] ?? ''), 'tax_number' => (string) ($extra['taxNumber'] ?? ''),
            'tax_office' => (string) ($extra['taxOffice'] ?? '')];
        $out = [];
        $total = 0.0;
        foreach ($lines as $l) {
            $qty = max(1, (int) ($l['quantity'] ?? 1));
            $lineTotal = self::money($l['totalPrice'] ?? 0);
            $unit = isset($l['unitPrice']) ? self::money($l['unitPrice']) : ($lineTotal > 0 ? $lineTotal / $qty : 0);
            $total += $lineTotal > 0 ? $lineTotal : $unit * $qty;
            $out[] = $this->line($config, '', (string) ($l['merchantSku'] ?? ''), (string) ($l['productName'] ?? $l['name'] ?? ''), $qty, $unit, (int) ($l['vatRate'] ?? 0));
        }
        $date = (string) ($h['orderDate'] ?? '');
        return [
            'remote_id' => $no, 'number' => $no, 'status' => $status,
            'date' => $date !== '' && strtotime($date) ? date('Y-m-d H:i:s', (int) strtotime($date)) : date('Y-m-d H:i:s'),
            'total' => round($total, 2),
            'customer' => ['name' => (string) ($h['customerName'] ?? $ship['name'] ?? ''), 'email' => (string) ($ship['email'] ?? $h['email'] ?? ''), 'phone' => (string) ($ship['phoneNumber'] ?? '')],
            'shipping' => $addr($ship), 'billing' => $addr($invAddr, $inv + ['company' => $inv['name'] ?? '']),
            'lines' => $out, 'carrier' => (string) ($h['cargoCompany'] ?? ''), 'tracking_number' => (string) ($h['trackingNumber'] ?? $h['cargoTrackingNumber'] ?? ''),
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        $page = (int) $cursor;
        $r = $this->req($config, 'GET', 'mpop', '/product/api/products/all-products-of-merchant/{id}?' . http_build_query(['page' => $page, 'size' => 100]));
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $rows = (array) ($r['json']['data'] ?? $r['json']['content'] ?? (is_array($r['json']) && array_is_list($r['json']) ? $r['json'] : []));
        // fiyat ve stok listeleme servisinden
        $listing = [];
        if ($page === 0 || $this->cacheGet('listing') === null) {
            for ($o = 0, $i = 0; $i < 100; $i++, $o += 1000) {
                $l = $this->req($config, 'GET', 'listing-external', "/listings/merchantid/{id}?offset=$o&limit=1000");
                $list = $l['status'] === 200 ? (array) ($l['json']['listings'] ?? $l['json']['items'] ?? []) : [];
                foreach ($list as $x) {
                    $listing[(string) ($x['merchantSku'] ?? '')] = ['price' => self::money($x['price'] ?? 0), 'stock' => (int) ($x['availableStock'] ?? 0)];
                }
                if (count($list) < 1000) {
                    break;
                }
            }
            $this->cacheSet('listing', (string) json_encode($listing), 3600);
        } else {
            $listing = (array) json_decode((string) $this->cacheGet('listing'), true);
        }
        $items = [];
        foreach ($rows as $p) {
            $sku = (string) ($p['merchantSku'] ?? '');
            $attrs = [];
            foreach ((array) ($p['baseAttributes'] ?? $p['attributes'] ?? []) as $a) {
                $attrs[(string) ($a['name'] ?? $a['id'] ?? '')] = (string) ($a['value'] ?? '');
            }
            $items[] = ['barcode' => (string) ($p['barcode'] ?? $attrs['Barcode'] ?? $attrs['barcode'] ?? ''), 'sku' => $sku, 'group' => (string) ($p['variantGroupId'] ?? ''),
                'name' => (string) ($p['productName'] ?? $p['name'] ?? $attrs['UrunAdi'] ?? ''), 'description' => (string) ($p['description'] ?? $attrs['UrunAciklamasi'] ?? ''),
                'price' => (string) ($listing[$sku]['price'] ?? ''), 'list_price' => '', 'stock' => (string) ($listing[$sku]['stock'] ?? ''),
                'brand' => (string) ($p['brand'] ?? $attrs['Marka'] ?? ''), 'category' => (string) ($p['categoryName'] ?? ''),
                'images' => array_values(array_filter(array_map(fn($im) => is_array($im) ? (string) ($im['url'] ?? '') : (string) $im, (array) ($p['images'] ?? [])))),
                'vat' => (string) ($p['tax'] ?? $attrs['tax_vat_rate'] ?? '')];
        }
        $totalPages = (int) ($r['json']['totalPages'] ?? 0);
        $next = ($totalPages > 0 ? $page + 1 < $totalPages : count($rows) >= 100) ? (string) ($page + 1) : null;
        return ['ok' => true, 'items' => $items, 'next' => $next];
    }
}
