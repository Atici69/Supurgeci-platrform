<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

use Sp\Core\App;

/**
 * Amazon Selling Partner API (developer-docs.amazon.com/sp-api). Türkiye, Avrupa ve Amerika ayrı kanallardır; her birinin kendi API bilgileri,
 * fiyat kuralı ve komisyonu olur.
 *  - Kimlik: LWA (POST https://api.amazon.com/auth/o2/token, grant_type=refresh_token) → x-amz-access-token başlığı. İmza (SigV4) artık gerekmez.
 *  - Bölge adresi: Türkiye ve Avrupa sellingpartnerapi-eu.amazon.com, Amerika sellingpartnerapi-na.amazon.com
 *  - Fiyat/stok: JSON_LISTINGS_FEED (POST /feeds/2021-06-30/documents → belgeyi yükle → POST /feeds/2021-06-30/feeds), her ülke için ayrı
 *  - Siparişler: GET /orders/v0/orders (LastUpdatedAfter) + /orders/v0/orders/{id}/orderItems; adres için Restricted Data Token denenir
 *  - Ürünler: GET /listings/2021-08-01/items/{sellerId} (searchListingsItems)
 * Amazon'un depodan gönderdiği (FBA) siparişler stoktan düşülmez, alınmaz.
 */
final class Amazon extends Base
{
    /** pazar kodu => [Amazon pazar kimliği, para birimi] */
    public const MARKETS = [
        'TR' => ['A33AVAJ2PDY3EV', 'TRY'],
        'DE' => ['A1PA6795UKMFR9', 'EUR'], 'FR' => ['A13V1IB3VIYZZH', 'EUR'], 'IT' => ['APJ6JRA9NG5V4', 'EUR'], 'ES' => ['A1RKKUPIHCS9HS', 'EUR'],
        'NL' => ['A1805IZSGTT6HS', 'EUR'], 'BE' => ['AMEN7PMS3EDWL', 'EUR'], 'IE' => ['A28R8C7NBKEWEA', 'EUR'], 'UK' => ['A1F83G8C2ARO7P', 'GBP'],
        'SE' => ['A2NODRKZP88ZB9', 'SEK'], 'PL' => ['A1C3SOZRARQ6R3', 'PLN'],
        'US' => ['ATVPDKIKX0DER', 'USD'], 'CA' => ['A2EUQ1WTGCTBG2', 'CAD'], 'MX' => ['A1AM78C64UM0Y8', 'MXN'], 'BR' => ['A2Q3Y263D00KWC', 'BRL'],
    ];
    private const NA = ['US', 'CA', 'MX', 'BR'];

    public function __construct(App $app, private string $channel)
    {
        parent::__construct($app);
    }

    public function code(): string { return $this->channel; }

    public function label(): string
    {
        return match ($this->channel) { 'amazon_eu' => 'Amazon Avrupa', 'amazon_us' => 'Amazon Amerika', default => 'Amazon Türkiye' };
    }

    public function defaultCommission(): float { return 15.0; }

    public function fields(): array
    {
        $f = [
            ['key' => 'seller_id', 'label' => 'Satıcı ID (Merchant Token)', 'type' => 'text'],
            ['key' => 'client_id', 'label' => 'LWA Client ID', 'type' => 'text'],
            ['key' => 'client_secret', 'label' => 'LWA Client Secret', 'type' => 'secret'],
            ['key' => 'refresh_token', 'label' => 'Refresh token', 'type' => 'secret'],
        ];
        if ($this->channel === 'amazon_eu') {
            $f[] = ['key' => 'marketplaces', 'label' => 'Ülkeler', 'type' => 'text', 'help' => 'Virgülle: DE, FR, IT, ES, NL, BE, IE, UK, SE, PL. Boşsa DE.'];
            $f[] = $this->fxField('EUR=36,50; GBP=43,20; SEK=3,30; PLN=8,50');
        } elseif ($this->channel === 'amazon_us') {
            $f[] = ['key' => 'marketplaces', 'label' => 'Ülkeler', 'type' => 'text', 'help' => 'Virgülle: US, CA, MX, BR. Boşsa US.'];
            $f[] = $this->fxField('USD=34,20; CAD=25,10; MXN=1,90');
        }
        $f[] = $this->matchField('sku');
        $f[] = ['key' => 'sandbox', 'label' => 'Deneme ortamı (sandbox)', 'type' => 'bool'];
        return $f;
    }

    /** @return list<string> pazar kodları */
    public function markets(array $c): array
    {
        if ($this->channel === 'amazon') {
            return ['TR'];
        }
        $allowed = $this->channel === 'amazon_us' ? self::NA : array_values(array_diff(array_keys(self::MARKETS), array_merge(self::NA, ['TR'])));
        $list = array_values(array_intersect(array_map(fn($x) => strtoupper(trim($x)) === 'GB' ? 'UK' : strtoupper(trim($x)), explode(',', (string) ($c['marketplaces'] ?? ''))), $allowed));
        return $list ?: [$this->channel === 'amazon_us' ? 'US' : 'DE'];
    }

    private function host(array $c): string
    {
        $na = $this->channel === 'amazon_us';
        return 'https://' . (($c['sandbox'] ?? '') === '1' ? 'sandbox.' : '') . 'sellingpartnerapi-' . ($na ? 'na' : 'eu') . '.amazon.com';
    }

    private function token(array $c, bool $fresh = false): string
    {
        $key = 'lwa_' . substr(sha1((string) ($c['client_id'] ?? '') . ($c['refresh_token'] ?? '')), 0, 12);
        if (!$fresh && ($t = $this->cacheGet($key)) !== null) {
            return $t;
        }
        $r = $this->call('POST', 'https://api.amazon.com/auth/o2/token', ['Content-Type' => 'application/x-www-form-urlencoded'], null, http_build_query([
            'grant_type' => 'refresh_token', 'refresh_token' => (string) ($c['refresh_token'] ?? ''), 'client_id' => trim((string) ($c['client_id'] ?? '')),
            'client_secret' => (string) ($c['client_secret'] ?? '')]));
        $t = (string) ($r['json']['access_token'] ?? '');
        if ($r['status'] !== 200 || $t === '') {
            throw new \RuntimeException('Amazon oturumu açılamadı: ' . (string) ($r['json']['error_description'] ?? $r['json']['error'] ?? 'HTTP ' . $r['status'])
                . '. Client ID, Client Secret ve refresh token\'ı kontrol edin.');
        }
        $this->cacheSet($key, $t, max(60, (int) ($r['json']['expires_in'] ?? 3600) - 120));
        return $t;
    }

    private function req(array $c, string $method, string $path, ?array $json = null, ?string $token = null): array
    {
        $r = $this->call($method, $this->host($c) . $path, ['x-amz-access-token' => $token ?? $this->token($c)], $json);
        if ($r['status'] === 403 && $token === null && str_contains($r['body'], 'xpired')) {
            $r = $this->call($method, $this->host($c) . $path, ['x-amz-access-token' => $this->token($c, true)], $json);
        }
        return $r;
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['seller_id' => 'Satıcı ID', 'client_id' => 'LWA Client ID', 'client_secret' => 'LWA Client Secret', 'refresh_token' => 'Refresh token'])) {
            return ['ok' => false, 'message' => $e];
        }
        try {
            $r = $this->req($config, 'GET', '/sellers/v1/marketplaceParticipations');
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $have = array_map(fn($p) => (string) ($p['marketplace']['id'] ?? ''), (array) ($r['json']['payload'] ?? []));
        $missing = array_filter($this->markets($config), fn($m) => !in_array(self::MARKETS[$m][0], $have, true));
        return $missing ? ['ok' => false, 'message' => 'Bağlantı kuruldu ama hesabınız şu ülkelerde satış yapmıyor: ' . implode(', ', $missing) . '.']
            : ['ok' => true, 'message' => 'Bağlantı başarılı: ' . implode(', ', $this->markets($config)) . '.'];
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $seller = trim((string) ($config['seller_id'] ?? ''));
        $refs = [];
        foreach ($this->markets($config) as $m) {
            [$mid, $cur] = self::MARKETS[$m];
            $messages = [];
            foreach (array_values($items) as $n => $i) {
                $messages[] = ['messageId' => $n + 1, 'sku' => $this->codeOf($i, $config), 'operationType' => 'PATCH', 'productType' => 'PRODUCT', 'patches' => [
                    ['op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [['fulfillment_channel_code' => 'DEFAULT', 'quantity' => max(0, (int) $i['stock'])]]],
                    ['op' => 'replace', 'path' => '/attributes/purchasable_offer', 'value' => [['marketplace_id' => $mid, 'currency' => $cur,
                        'our_price' => [['schedule' => [['value_with_tax' => $this->toCurrency((float) $i['price'], $cur, $config)]]]]]]],
                ]];
            }
            $feed = (string) json_encode(['header' => ['sellerId' => $seller, 'version' => '2.0', 'issueLocale' => 'en_US'], 'messages' => $messages],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            $type = 'application/json; charset=UTF-8';
            $doc = $this->req($config, 'POST', '/feeds/2021-06-30/documents', ['contentType' => $type]);
            if (!in_array($doc['status'], [200, 201], true) || empty($doc['json']['url'])) {
                return ['ok' => false, 'message' => "$m: " . $this->error($doc)];
            }
            $up = $this->app->http()->request('PUT', (string) $doc['json']['url'], ['Content-Type' => $type], $feed, 60);
            if ((int) $up['status'] !== 200) {
                return ['ok' => false, 'message' => "$m: Amazon'a ürün dosyası yüklenemedi (HTTP {$up['status']})."];
            }
            $f = $this->req($config, 'POST', '/feeds/2021-06-30/feeds', ['feedType' => 'JSON_LISTINGS_FEED', 'marketplaceIds' => [$mid],
                'inputFeedDocumentId' => (string) $doc['json']['feedDocumentId']]);
            if (!in_array($f['status'], [200, 202], true)) {
                return ['ok' => false, 'message' => "$m: " . $this->error($f)];
            }
            $refs[] = $m . ':' . (string) ($f['json']['feedId'] ?? '');
        }
        return ['ok' => true, 'ref' => implode(',', $refs), 'message' => 'Amazon fiyat ve stoğu sıraya aldı; işlenmesi birkaç dakika sürebilir.'];
    }

    /** Alıcı adı ve adresi için kısıtlı veri jetonu; izin yoksa normal jetonla devam edilir. */
    private function rdt(array $c): ?string
    {
        $r = $this->req($c, 'POST', '/tokens/2021-03-01/restrictedDataToken', ['restrictedResources' => [
            ['method' => 'GET', 'path' => '/orders/v0/orders', 'dataElements' => ['buyerInfo', 'shippingAddress']]]]);
        return $r['status'] === 200 && !empty($r['json']['restrictedDataToken']) ? (string) $r['json']['restrictedDataToken'] : null;
    }

    public function fetchOrders(array $config, int $since): array
    {
        $mids = [];
        foreach ($this->markets($config) as $m) {
            $mids[self::MARKETS[$m][0]] = self::MARKETS[$m][1];
        }
        try {
            $rdt = $this->rdt($config);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $orders = [];
        $next = '';
        for ($page = 0; $page < 10; $page++) {
            $q = $next !== '' ? ['MarketplaceIds' => implode(',', array_keys($mids)), 'NextToken' => $next]
                : ['MarketplaceIds' => implode(',', array_keys($mids)), 'LastUpdatedAfter' => gmdate('Y-m-d\TH:i:s\Z', max($since, time() - 30 * 86400)), 'MaxResultsPerPage' => 100];
            $r = $this->req($config, 'GET', '/orders/v0/orders?' . http_build_query($q), null, $rdt);
            if ($r['status'] !== 200) {
                return ['ok' => false, 'message' => $this->error($r, (string) ($r['json']['errors'][0]['message'] ?? '')), 'orders' => $orders];
            }
            foreach ((array) ($r['json']['payload']['Orders'] ?? []) as $o) {
                if (($o['FulfillmentChannel'] ?? 'MFN') === 'AFN' || ($o['OrderStatus'] ?? '') === 'Pending') {
                    continue;   // Amazon depodan gönderir ya da ödeme onaylanmadı
                }
                if ($orders || $page > 0) {
                    $this->pause(2.1);   // getOrderItems: saniyede 0,5 istek
                }
                $it = $this->req($config, 'GET', '/orders/v0/orders/' . rawurlencode((string) $o['AmazonOrderId']) . '/orderItems');
                if ($it['status'] !== 200) {
                    return ['ok' => false, 'message' => $this->error($it), 'orders' => $orders];
                }
                $orders[] = $this->order($config, (array) $o, (array) ($it['json']['payload']['OrderItems'] ?? []), $mids[(string) ($o['MarketplaceId'] ?? '')] ?? 'TRY');
            }
            $next = (string) ($r['json']['payload']['NextToken'] ?? '');
            if ($next === '') {
                break;
            }
        }
        return ['ok' => true, 'orders' => $orders];
    }

    private function order(array $config, array $o, array $items, string $cur): array
    {
        $status = match ((string) ($o['OrderStatus'] ?? '')) {
            'Canceled', 'Unfulfillable' => 'cancelled',
            'Shipped' => 'shipped',
            default => 'new',
        };
        $a = (array) ($o['ShippingAddress'] ?? []);
        $buyer = (array) ($o['BuyerInfo'] ?? []);
        $addr = ['full_name' => (string) ($a['Name'] ?? ''), 'phone' => (string) ($a['Phone'] ?? ''), 'city' => (string) ($a['City'] ?? ''),
            'district' => (string) ($a['County'] ?? $a['District'] ?? $a['StateOrRegion'] ?? ''),
            'address' => trim(implode(' ', array_filter([(string) ($a['AddressLine1'] ?? ''), (string) ($a['AddressLine2'] ?? ''), (string) ($a['AddressLine3'] ?? '')]))
                . (($a['CountryCode'] ?? 'TR') !== 'TR' ? ' / ' . ($a['StateOrRegion'] ?? '') . ' ' . ($a['CountryCode'] ?? '') : '')),
            'postcode' => (string) ($a['PostalCode'] ?? ''), 'company' => '', 'tax_number' => '', 'tax_office' => ''];
        $lines = [];
        foreach ($items as $i) {
            $qty = max(1, (int) ($i['QuantityOrdered'] ?? 1));
            $sum = (float) ($i['ItemPrice']['Amount'] ?? 0);
            $lines[] = $this->line($config, '', (string) ($i['SellerSKU'] ?? ''), (string) ($i['Title'] ?? ''), $qty, $this->toTry($sum / $qty, $cur, $config), 0);
        }
        return [
            'remote_id' => (string) ($o['AmazonOrderId'] ?? ''), 'number' => (string) ($o['AmazonOrderId'] ?? ''), 'status' => $status,
            'date' => !empty($o['PurchaseDate']) ? date('Y-m-d H:i:s', (int) strtotime((string) $o['PurchaseDate'])) : date('Y-m-d H:i:s'),
            'total' => $this->toTry((float) ($o['OrderTotal']['Amount'] ?? 0), $cur, $config),
            'customer' => ['name' => (string) ($buyer['BuyerName'] ?? $a['Name'] ?? ''), 'email' => (string) ($buyer['BuyerEmail'] ?? ''), 'phone' => (string) ($a['Phone'] ?? '')],
            'shipping' => $addr, 'billing' => $addr, 'lines' => $lines, 'carrier' => '', 'tracking_number' => '',
        ];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        $m = $this->markets($config)[0];
        [$mid, $cur] = self::MARKETS[$m];
        $q = ['marketplaceIds' => $mid, 'includedData' => 'summaries,offers,fulfillmentAvailability', 'pageSize' => 20];
        if ($cursor !== '') {
            $q['pageToken'] = $cursor;
        }
        try {
            $r = $this->req($config, 'GET', '/listings/2021-08-01/items/' . rawurlencode(trim((string) ($config['seller_id'] ?? ''))) . '?' . http_build_query($q));
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        if ($r['status'] !== 200) {
            return ['ok' => false, 'message' => $this->error($r)];
        }
        $items = [];
        foreach ((array) ($r['json']['items'] ?? []) as $it) {
            $s = (array) ($it['summaries'][0] ?? []);
            $price = '';
            foreach ((array) ($it['offers'] ?? []) as $of) {
                if (($of['offerType'] ?? 'B2C') === 'B2C' && isset($of['price']['amount'])) {
                    $price = (string) $this->toTry((float) $of['price']['amount'], (string) ($of['price']['currencyCode'] ?? $cur), $config);
                }
            }
            $qty = '';
            foreach ((array) ($it['fulfillmentAvailability'] ?? []) as $fa) {
                if (($fa['fulfillmentChannelCode'] ?? '') === 'DEFAULT') {
                    $qty = (string) (int) ($fa['quantity'] ?? 0);
                }
            }
            $items[] = ['barcode' => '', 'sku' => (string) ($it['sku'] ?? ''), 'group' => (string) ($s['asin'] ?? ''), 'name' => (string) ($s['itemName'] ?? ''),
                'description' => '', 'price' => $price, 'list_price' => '', 'stock' => $qty, 'brand' => (string) ($s['brand'] ?? ''), 'category' => (string) ($s['productType'] ?? ''),
                'images' => !empty($s['mainImage']['link']) ? [(string) $s['mainImage']['link']] : [], 'vat' => ''];
        }
        $next = (string) ($r['json']['pagination']['nextToken'] ?? '');
        return ['ok' => true, 'items' => $items, 'next' => $next !== '' ? $next : null];
    }
}
