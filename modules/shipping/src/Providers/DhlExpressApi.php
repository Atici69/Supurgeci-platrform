<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping\Providers;

use Sp\Core\App;

/**
 * DHL Express (MyDHL API, REST). Yurt içi (ürün N) ve yurt dışı (ürün P, gümrük beyanlı) gönderi.
 *   Gönderi + etiket: POST /shipments → shipmentTrackingNumber ve PDF etiket (documents[].content, base64)
 *   Takip:            GET /shipments/{no}/tracking → son olay kodu "OK" teslim edildi
 *   Bağlantı testi:   GET /address-validate
 * Giriş: API anahtarı / şifresi (Basic). Hesap numarası DHL Express müşteri numarasıdır.
 * Yurt dışı gönderide ürünlerin GTİP (HS) kodu ve İngilizce adı Mikro ihracat ekranından gelir.
 * Not: DHL eCommerce Türkiye (eski MNG) için "MNG Kargo" bağlantısını kullanın.
 */
final class DhlExpressApi extends CarrierBase
{
    private const LIVE = 'https://express.api.dhl.com/mydhlapi';
    private const TEST = 'https://express.api.dhl.com/mydhlapi/test';

    public function fields(): array
    {
        return array_merge([
            ['key' => 'api_key', 'label' => 'API anahtarı', 'type' => 'text'],
            ['key' => 'api_secret', 'label' => 'API şifresi', 'type' => 'secret'],
            ['key' => 'account_number', 'label' => 'Hesap numarası', 'type' => 'text'],
            ['key' => 'sender_postcode', 'label' => 'Gönderici posta kodu', 'type' => 'text'],
        ], $this->commonFields());
    }

    private function headers(array $c): array
    {
        return ['Authorization' => 'Basic ' . base64_encode($c['api_key'] . ':' . $c['api_secret'])];
    }

    public function createShipment(App $app, array $order, array $config): array
    {
        if ($m = $this->missing($config, ['api_key', 'api_secret', 'account_number', 'sender_postcode'])) {
            return ['ok' => false, 'message' => $m];
        }
        $rc = $this->receiver($order);
        $s = $this->sender();
        if ($rc['address'] === '' || $rc['city'] === '' || $rc['phone'] === '') {
            return ['ok' => false, 'message' => 'Alıcı adresi, il ya da telefon eksik.'];
        }
        if ($s['address'] === '' || $s['city'] === '' || $s['phone'] === '') {
            return ['ok' => false, 'message' => 'Kargo entegrasyonu ekranında gönderici adresi, il ve telefonu doldurun.'];
        }
        $intl = $rc['country'] !== 'TR';
        if ($intl && $rc['postcode'] === '') {
            return ['ok' => false, 'message' => 'Yurt dışı gönderide alıcı posta kodu zorunlu.'];
        }
        $p = $this->parcel($app, $order);
        $side = max(10, (int) ceil(($p['desi'] * 3000) ** (1 / 3)));   // desi → yaklaşık küp kutu (cm)
        $currency = (string) ($order['currency'] ?? 'TRY') ?: 'TRY';
        $content = [
            'packages' => [['weight' => $p['kg'], 'dimensions' => ['length' => $side, 'width' => $side, 'height' => $side], 'customerReferences' => [['value' => (string) $order['number']]]]],
            'isCustomsDeclarable' => $intl, 'description' => mb_substr($p['content'], 0, 70) ?: 'Robot süpürge parçası',
            'incoterm' => 'DAP', 'unitOfMeasurement' => 'metric',
            'declaredValue' => round($p['value'], 2), 'declaredValueCurrency' => $currency,
        ];
        if ($intl) {
            $content['exportDeclaration'] = ['lineItems' => $this->lineItems($app, $order), 'invoice' => ['number' => (string) $order['number'], 'date' => date('Y-m-d')],
                'exportReason' => 'Sale', 'exportReasonType' => 'permanent'];
        }
        $party = fn(array $a, string $pc, string $country) => [
            'postalAddress' => array_filter(['postalCode' => $pc, 'cityName' => $a['city'], 'countryCode' => $country,
                'addressLine1' => mb_substr($a['address'], 0, 45), 'addressLine2' => mb_substr($a['address'], 45, 45) ?: null, 'countyName' => $a['district'] ?: null], fn($v) => $v !== null),
            'contactInformation' => array_filter(['phone' => $a['phone'], 'companyName' => $a['name'], 'fullName' => $a['name'], 'email' => $a['email'] ?? null], fn($v) => $v !== null && $v !== ''),
        ];
        $body = [
            'plannedShippingDateAndTime' => self::plannedDate(),
            'pickup' => ['isRequested' => false],
            'productCode' => $intl ? 'P' : 'N',
            'accounts' => [['typeCode' => 'shipper', 'number' => (string) $config['account_number']]],
            'outputImageProperties' => ['encodingFormat' => 'pdf', 'imageOptions' => [['typeCode' => 'label', 'templateName' => 'ECOM26_84_001', 'isRequested' => true]]],
            'customerDetails' => [
                'shipperDetails' => $party($s, (string) $config['sender_postcode'], 'TR'),
                'receiverDetails' => $party($rc, $rc['postcode'] !== '' ? $rc['postcode'] : (string) $config['sender_postcode'], $rc['country']),
            ],
            'content' => $content,
        ];
        $r = $this->http($app, 'POST', $this->baseUrl($config, self::LIVE, self::TEST) . '/shipments', $this->headers($config), $body, '', 60);
        $j = is_array($r['json']) ? $r['json'] : [];
        $no = trim((string) ($j['shipmentTrackingNumber'] ?? ''));
        if (!in_array($r['status'], [200, 201], true) || $no === '') {
            return ['ok' => false, 'message' => $this->failure($r)];
        }
        $out = ['ok' => true, 'tracking_number' => $no, 'reference' => (string) $order['number']];
        foreach ((array) ($j['documents'] ?? []) as $d) {
            $bin = is_array($d) ? base64_decode((string) ($d['content'] ?? ''), true) : false;
            if ($bin !== false && $bin !== '' && strtolower((string) ($d['typeCode'] ?? 'label')) === 'label') {
                $out['label'] = ['format' => 'pdf', 'content' => $bin];
                break;
            }
        }
        return $out;
    }

    /** Gümrük satırları: ürünün GTİP kodu, menşei ve İngilizce adı (Mikro ihracat bilgisi). */
    private function lineItems(App $app, array $order): array
    {
        $exp = [];
        try {
            $ids = array_values(array_filter(array_map(fn($i) => (int) ($i['product_id'] ?? 0), (array) $order['items'])));
            if ($ids) {
                foreach ($app->db()->all('SELECT * FROM product_export WHERE product_id IN (' . implode(',', $ids) . ')') as $x) {
                    $exp[(int) $x['product_id']] = $x;
                }
            }
        } catch (\Throwable) {
            // Mikro ihracat modülü kurulu değil
        }
        $out = [];
        foreach (array_values((array) $order['items']) as $n => $i) {
            $x = $exp[(int) ($i['product_id'] ?? 0)] ?? [];
            $q = max(1, (int) $i['qty']);
            $w = max(0.1, (float) ($x['net_weight'] ?? 0.5));
            $line = ['number' => $n + 1, 'description' => mb_substr((string) (($x['name_en'] ?? '') ?: $i['name']), 0, 70),
                'price' => round((float) $i['unit_price'], 2), 'quantity' => ['value' => $q, 'unitOfMeasurement' => 'PCS'],
                'exportReasonType' => 'permanent', 'manufacturerCountry' => (string) (($x['origin'] ?? '') ?: 'TR'),
                'weight' => ['netValue' => round($w * $q, 3), 'grossValue' => round($w * $q * 1.1, 3)]];
            if (($x['hs_code'] ?? '') !== '') {
                $line['commodityCodes'] = [['typeCode' => 'outbound', 'value' => (string) $x['hs_code']]];
            }
            $out[] = $line;
        }
        return $out;
    }

    public function track(App $app, array $shipment, array $config): array
    {
        if ($m = $this->missing($config, ['api_key', 'api_secret'])) {
            return ['ok' => false, 'message' => $m];
        }
        $r = $this->http($app, 'GET', $this->baseUrl($config, self::LIVE, self::TEST) . '/shipments/' . rawurlencode((string) $shipment['tracking_number'])
            . '/tracking?trackingView=all-checkpoints&levelOfDetail=shipment', $this->headers($config));
        if ($r['status'] === 404) {
            return ['ok' => true, 'status' => 'created'];
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            return ['ok' => false, 'message' => $this->failure($r)];
        }
        $events = (array) ($r['json']['shipments'][0]['events'] ?? []);
        if (!$events) {
            return ['ok' => true, 'status' => 'created'];
        }
        usort($events, fn($a, $b) => strcmp(($a['date'] ?? '') . ' ' . ($a['time'] ?? ''), ($b['date'] ?? '') . ' ' . ($b['time'] ?? '')));
        $last = (array) end($events);
        $code = strtoupper((string) ($last['typeCode'] ?? ''));
        $desc = trim((string) ($last['description'] ?? ''));
        $status = match (true) {
            $code === 'OK' => 'delivered',
            in_array($code, ['RT', 'RR', 'TP'], true) && str_contains(strtolower($desc), 'return') => 'returned',
            default => 'in_transit',
        };
        return ['ok' => true, 'status' => $status, 'event' => $desc];
    }

    public function test(App $app, array $config): array
    {
        if ($m = $this->missing($config, ['api_key', 'api_secret'])) {
            return ['ok' => false, 'message' => $m];
        }
        $r = $this->http($app, 'GET', $this->baseUrl($config, self::LIVE, self::TEST) . '/address-validate?type=delivery&countryCode=TR&postalCode=34000&cityName=Istanbul', $this->headers($config));
        return $r['status'] === 200 ? ['ok' => true, 'message' => 'Bağlantı başarılı, API bilgileri kabul edildi.'] : ['ok' => false, 'message' => $this->failure($r)];
    }

    /** Ertesi iş günü 10:00 (İstanbul saati). */
    private static function plannedDate(): string
    {
        $t = new \DateTimeImmutable('tomorrow 10:00', new \DateTimeZone('Europe/Istanbul'));
        while ((int) $t->format('N') >= 6) {
            $t = $t->modify('+1 day');
        }
        return $t->format('Y-m-d\TH:i:s') . ' GMT+03:00';
    }
}
