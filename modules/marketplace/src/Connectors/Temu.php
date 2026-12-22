<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * Temu Partner API (partner.temu.com, yerel satıcı modeli "bg.local"):
 *  - Adres: https://openapi-b-eu.temu.com/openapi/router (Avrupa), -us (ABD), -global (diğer); tüm istekler POST JSON
 *  - Ortak alanlar: type, app_key, access_token, timestamp (sn), data_type=JSON, sign
 *  - İmza: tüm alanlar ada göre sıralanır, ad+değer art arda yazılır, başına ve sonuna app_secret eklenir, MD5, büyük harf
 *  - Ürün/SKU listesi: bg.local.goods.sku.list.query (skuSn = satıcı stok kodu, skuId, goodsId)
 *  - Stok: bg.local.goods.stock.edit {goodsId, skuStockTargetList: [{skuId, stockTarget}]}
 *  - Fiyat: bg.local.goods.priceorder.change.sku.price {goodsId, changeSkuPriceDTOList: [{skuChangePriceBaseDTOList: [{skuId, newSupplierPrice}]}]}
 *  - Siparişler: bg.order.list.v2.get (updateAtStart/End) · adres: bg.order.shippinginfo.v2.get
 * API erişimi Temu'nun satıcıyı ve uygulamayı onaylamasına bağlıdır.
 */
final class Temu extends Base
{
    public function code(): string { return 'temu'; }
    public function label(): string { return 'Temu'; }
    public function defaultCommission(): float { return 15.0; }

    public function fields(): array
    {
        return [
            ['key' => 'app_key', 'label' => 'App Key', 'type' => 'text'],
            ['key' => 'app_secret', 'label' => 'App Secret', 'type' => 'secret'],
            ['key' => 'access_token', 'label' => 'Access token (mağaza yetkisi)', 'type' => 'secret'],
            ['key' => 'region', 'label' => 'Mağaza bölgesi', 'type' => 'select', 'options' => ['eu' => 'Avrupa', 'us' => 'ABD', 'global' => 'Diğer (Meksika, Japonya...)'], 'default' => 'eu'],
            ['key' => 'currency', 'label' => 'Para birimi', 'type' => 'select', 'options' => ['EUR' => 'Euro', 'USD' => 'Dolar', 'GBP' => 'Sterlin', 'MXN' => 'Meksika pesosu', 'JPY' => 'Yen'], 'default' => 'EUR'],
            $this->fxField('EUR=36,50'),
            $this->matchField('sku'),
        ];
    }

    private function currency(array $c): string
    {
        return in_array($c['currency'] ?? '', ['EUR', 'USD', 'GBP', 'MXN', 'JPY'], true) ? (string) $c['currency'] : (($c['region'] ?? '') === 'us' ? 'USD' : 'EUR');
    }

    /** Temu imzası (belgedeki örnekle doğrulandı). */
    public static function sign(array $params, string $secret): string
    {
        unset($params['sign']);
        ksort($params, SORT_STRING);
        $s = '';
        foreach ($params as $k => $v) {
            $s .= $k . (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (is_bool($v) ? ($v ? 'true' : 'false') : (string) $v));
        }
        return strtoupper(md5($secret . $s . $secret));
    }

    private function api(array $c, string $type, array $params = []): array
    {
        $region = in_array($c['region'] ?? '', ['eu', 'us', 'global'], true) ? $c['region'] : 'eu';
        $p = $params + ['type' => $type, 'app_key' => trim((string) ($c['app_key'] ?? '')), 'access_token' => (string) ($c['access_token'] ?? ''),
            'timestamp' => (string) time(), 'data_type' => 'JSON'];
        $p['sign'] = self::sign($p, (string) ($c['app_secret'] ?? ''));
        $r = $this->call('POST', "https://openapi-b-$region.temu.com/openapi/router", [], $p);
        $j = is_array($r['json']) ? $r['json'] : [];
        if ($r['status'] !== 200 || empty($j['success'])) {
            $code = (int) ($j['errorCode'] ?? 0);
            throw new \RuntimeException(match (true) {
                $code === 3000001 => 'Temu imzası reddedildi: App Key ve App Secret\'ı kontrol edin.',
                $code === 3000032 => "Temu erişim jetonunun \"$type\" yetkisi yok: uygulamaya bu izni verin.",
                $r['status'] !== 200 => $this->error($r),
                default => 'Temu hatası' . ($code ? " ($code)" : '') . ': ' . mb_substr((string) ($j['errorMsg'] ?? 'bilinmeyen'), 0, 300),
            });
        }
        return (array) ($j['result'] ?? []);
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['app_key' => 'App Key', 'app_secret' => 'App Secret', 'access_token' => 'Access token'])) {
            return ['ok' => false, 'message' => $e];
        }
        try {
            $this->api($config, 'bg.open.accesstoken.info.get');
            $res = $this->api($config, 'bg.local.goods.sku.list.query', ['pageNo' => 1, 'pageSize' => 1]);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        return ['ok' => true, 'message' => 'Bağlantı başarılı. Mağazada ' . (int) ($res['total'] ?? 0) . ' SKU var.'];
    }

    /** @return array<string, array{sku_id: int, goods_id: int, price: float, name: string, stock: int, image: string, sn: string}> stok kodu => SKU */
    private function skus(array $c, bool $fresh = false): array
    {
        if (!$fresh && ($v = $this->cacheGet('skus')) !== null) {
            return (array) json_decode($v, true);
        }
        $map = [];
        for ($page = 1; $page <= 100; $page++) {
            $res = $this->api($c, 'bg.local.goods.sku.list.query', ['pageNo' => $page, 'pageSize' => 100]);
            $list = (array) ($res['skuList'] ?? []);
            foreach ($list as $s) {
                $sn = (string) ($s['skuSn'] ?? $s['outSkuSn'] ?? '');
                if ($sn !== '') {
                    $map[$sn] = ['sku_id' => (int) ($s['skuId'] ?? 0), 'goods_id' => (int) ($s['goodsId'] ?? 0), 'price' => (float) ($s['price'] ?? $s['retailPrice']['amount'] ?? 0),
                        'name' => trim((string) ($s['goodsName'] ?? '') . ' ' . (string) ($s['specName'] ?? '')), 'stock' => (int) ($s['stock'] ?? 0),
                        'image' => (string) ($s['thumbUrl'] ?? ''), 'sn' => $sn];
                }
            }
            if (count($list) < 100 || $page * 100 >= (int) ($res['total'] ?? 0)) {
                break;
            }
        }
        $this->cacheSet('skus', (string) json_encode($map, JSON_UNESCAPED_UNICODE), 6 * 3600);
        return $map;
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $cur = $this->currency($config);
        $map = $this->skus($config);
        if (array_filter($items, fn($i) => !isset($map[$this->codeOf($i, $config)]))) {
            $map = $this->skus($config, true);
        }
        $errors = $byGoods = [];
        foreach ($items as $i) {
            $sn = $this->codeOf($i, $config);
            if (!isset($map[$sn])) {
                $errors[$i['barcode']] = "Temu'da \"$sn\" stok koduyla SKU bulunamadı.";
                continue;
            }
            $byGoods[$map[$sn]['goods_id']][] = ['item' => $i, 'sku' => $map[$sn]];
        }
        $changed = false;
        foreach ($byGoods as $goodsId => $rows) {
            try {
                $this->api($config, 'bg.local.goods.stock.edit', ['goodsId' => $goodsId,
                    'skuStockTargetList' => array_map(fn($x) => ['skuId' => $x['sku']['sku_id'], 'stockTarget' => max(0, (int) $x['item']['stock'])], $rows)]);
                $prices = [];
                foreach ($rows as $x) {
                    $p = $this->toCurrency((float) $x['item']['price'], $cur, $config);
                    if (abs($p - $x['sku']['price']) >= 0.01) {   // değişmeyen fiyat için fiyat talebi açılmaz
                        $prices[] = ['skuId' => $x['sku']['sku_id'], 'newSupplierPrice' => ['amount' => number_format($p, 2, '.', ''), 'currency' => $cur]];
                    }
                }
                if ($prices) {
                    $res = $this->api($config, 'bg.local.goods.priceorder.change.sku.price', ['goodsId' => $goodsId,
                        'changeSkuPriceDTOList' => [['skuChangePriceBaseDTOList' => $prices]]]);
                    $changed = true;
                    foreach ((array) ($res['failedSkuReasonMap'] ?? []) as $skuId => $why) {
                        foreach ($rows as $x) {
                            if ((string) $x['sku']['sku_id'] === (string) $skuId) {
                                $errors[$x['item']['barcode']] = 'Temu fiyatı kabul etmedi: ' . mb_substr((string) $why, 0, 200);
                            }
                        }
                    }
                }
            } catch (\RuntimeException $e) {
                foreach ($rows as $x) {
                    $errors[$x['item']['barcode']] = $e->getMessage();
                }
            }
            $this->pause(0.3);
        }
        if ($changed) {
            $this->cacheClear('skus');
        }
        return ['ok' => true, 'errors' => $errors, 'message' => $changed ? 'Temu\'da fiyat artışları onaydan geçebilir.' : ''];
    }

    public static function mapStatus(int $s): string
    {
        return match ($s) {
            3 => 'cancelled',
            4, 41 => 'shipped',
            5, 51 => 'delivered',
            default => 'new',
        };
    }

    public function fetchOrders(array $config, int $since): array
    {
        $cur = $this->currency($config);
        try {
            $bySku = [];
            foreach ($this->skus($config) as $s) {
                $bySku[(string) $s['sku_id']] = $s;
            }
            $orders = [];
            for ($page = 1; $page <= 20; $page++) {
                $res = $this->api($config, 'bg.order.list.v2.get', ['pageNumber' => $page, 'pageSize' => 100,
                    'updateAtStart' => max($since, time() - 30 * 86400), 'updateAtEnd' => time()]);
                $rows = (array) ($res['pageItems'] ?? []);
                foreach ($rows as $row) {
                    $orders[] = $this->order($config, (array) $row, $bySku, $cur);
                }
                if (count($rows) < 100) {
                    break;
                }
            }
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        return ['ok' => true, 'orders' => $orders];
    }

    private function order(array $config, array $row, array $bySku, string $cur): array
    {
        $p = (array) ($row['parentOrderMap'] ?? []);
        $sn = (string) ($p['parentOrderSn'] ?? '');
        $status = self::mapStatus((int) ($p['parentOrderStatus'] ?? 2));
        $lines = [];
        $total = 0.0;
        foreach ((array) ($row['orderList'] ?? []) as $o) {
            $qty = (int) ($o['quantity'] ?? 1) - (int) ($o['canceledQuantityBeforeShipment'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $s = $bySku[(string) ($o['skuId'] ?? '')] ?? null;
            $code = $s['sn'] ?? (string) ($o['productList'][0]['extCode'] ?? '');
            $unit = $this->toTry((float) ($s['price'] ?? 0), $cur, $config);
            $total += $unit * $qty;
            $lines[] = $this->line($config, '', $code, (string) ($o['goodsName'] ?? $s['name'] ?? ''), $qty, $unit, 0);
        }
        $addr = ['full_name' => '', 'phone' => '', 'city' => '', 'district' => '', 'address' => '', 'postcode' => '', 'company' => '', 'tax_number' => '', 'tax_office' => ''];
        if ($status === 'new' && $sn !== '') {
            try {
                $si = $this->api($config, 'bg.order.shippinginfo.v2.get', ['parentOrderSn' => $sn]);
                $addr = ['full_name' => (string) ($si['receiptName'] ?? ''), 'phone' => (string) ($si['mobile'] ?? ''), 'city' => (string) ($si['regionName3'] ?? $si['regionName2'] ?? ''),
                    'district' => (string) ($si['regionName4'] ?? ''), 'address' => trim(implode(' ', array_filter([(string) ($si['addressLine1'] ?? ''), (string) ($si['addressLine2'] ?? ''),
                        (string) ($si['addressLine3'] ?? ''), (string) ($si['regionName1'] ?? '')]))), 'postcode' => (string) ($si['postCode'] ?? ''),
                    'company' => '', 'tax_number' => '', 'tax_office' => ''];
            } catch (\RuntimeException) {
                // adres izni yoksa sipariş adressiz alınır; Temu panelinden bakılır
            }
        }
        $t = (int) ($p['parentOrderTime'] ?? 0);
        return [
            'remote_id' => $sn, 'number' => $sn, 'status' => $status, 'date' => $t > 0 ? date('Y-m-d H:i:s', $t > 2_000_000_000 ? intdiv($t, 1000) : $t) : date('Y-m-d H:i:s'),
            'total' => round($total, 2), 'customer' => ['name' => $addr['full_name'], 'email' => '', 'phone' => $addr['phone']],
            'shipping' => $addr, 'billing' => $addr, 'lines' => $lines, 'carrier' => '', 'tracking_number' => '',
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        try {
            $map = $this->skus($config, $cursor === '');
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $cur = $this->currency($config);
        $items = [];
        try {
            $this->rate($cur, $config);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        foreach ($map as $s) {
            $items[] = ['barcode' => '', 'sku' => $s['sn'], 'group' => (string) $s['goods_id'], 'name' => $s['name'], 'description' => '',
                'price' => (string) $this->toTry($s['price'], $cur, $config), 'list_price' => '', 'stock' => (string) $s['stock'], 'brand' => '', 'category' => '',
                'images' => $s['image'] !== '' ? [$s['image']] : [], 'vat' => ''];
        }
        return ['ok' => true, 'items' => $items, 'next' => null];
    }
}
