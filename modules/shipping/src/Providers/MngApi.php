<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping\Providers;

use Sp\Core\App;

/**
 * MNG Kargo / DHL eCommerce Türkiye (apizone.mngkargo.com.tr REST API).
 *   Giriş:   POST /mngapi/api/token (müşteri numarası + şifre; her istekte X-IBM-Client-Id / Secret)
 *   Gönderi: POST /mngapi/api/standardcmdapi/createOrder, ardından POST /mngapi/api/barcodecmdapi/createbarcode
 *            (barkod = gönderi numarası + ZPL etiket)
 *   Takip:   GET /mngapi/api/standardqueryapi/getshipmentstatus/{referenceId}
 *            shipmentStatusCode: 1 hazırlandı, 2 transfer, 3 teslimat biriminde, 4 dağıtımda, 5 teslim edildi,
 *            6 teslim edilemedi, 7 geri geliyor, 8 destek gerekiyor
 *   İl/ilçe kodları CBS Info API'den (getcities / getdistricts) çözülüp bir hafta saklanır.
 * Apizone'da uygulama açılıp "Identity, Standard Command, Barcode Command, Standard Query, CBS Info" ürünlerine abone olunmalı.
 */
final class MngApi extends CarrierBase
{
    private const LIVE = 'https://api.mngkargo.com.tr';
    private const TEST = 'https://testapi.mngkargo.com.tr';

    public function fields(): array
    {
        return array_merge([
            ['key' => 'client_id', 'label' => 'API Client ID', 'type' => 'text'],
            ['key' => 'client_secret', 'label' => 'API Client Secret', 'type' => 'secret'],
            ['key' => 'customer_number', 'label' => 'Müşteri numarası', 'type' => 'text'],
            ['key' => 'password', 'label' => 'Müşteri şifresi', 'type' => 'secret'],
        ], $this->commonFields());
    }

    private function base(array $c): string
    {
        return $this->baseUrl($c, self::LIVE, self::TEST) . '/mngapi/api';
    }

    private function headers(array $c): array
    {
        return ['X-IBM-Client-Id' => (string) $c['client_id'], 'X-IBM-Client-Secret' => (string) $c['client_secret']];
    }

    /** @return array{ok: bool, token?: string, message?: string} */
    private function token(App $app, array $c, bool $fresh = false): array
    {
        if ($m = $this->missing($c, ['client_id', 'client_secret', 'customer_number', 'password'])) {
            return ['ok' => false, 'message' => $m];
        }
        $ck = 'mng.jwt.' . md5($this->base($c) . '|' . $c['customer_number'] . '|' . $c['client_id']);
        if (!$fresh && is_string($t = $app->cache()->get($ck)) && $t !== '') {
            return ['ok' => true, 'token' => $t];
        }
        $r = $this->http($app, 'POST', $this->base($c) . '/token', $this->headers($c),
            ['customerNumber' => (string) $c['customer_number'], 'password' => (string) $c['password'], 'identityType' => 1]);
        $jwt = is_array($r['json']) ? (string) ($r['json']['jwt'] ?? '') : '';
        if ($r['status'] !== 200 || $jwt === '') {
            return ['ok' => false, 'message' => $this->failure($r)];
        }
        $app->cache()->set($ck, $jwt, 50 * 60);
        return ['ok' => true, 'token' => $jwt];
    }

    /** Yetkili istek; süresi dolmuş anahtarda bir kez yeniden giriş yapar. */
    private function call(App $app, array $c, string $method, string $path, ?array $json = null): array
    {
        $t = $this->token($app, $c);
        if (!$t['ok']) {
            return ['status' => -1, 'body' => '', 'json' => null, 'error' => (string) $t['message']];
        }
        $r = $this->http($app, $method, $this->base($c) . $path, $this->headers($c) + ['Authorization' => 'Bearer ' . $t['token']], $json);
        if ($r['status'] === 401) {
            $t = $this->token($app, $c, true);
            if ($t['ok']) {
                $r = $this->http($app, $method, $this->base($c) . $path, $this->headers($c) + ['Authorization' => 'Bearer ' . $t['token']], $json);
            }
        }
        return $r;
    }

    private function fail(array $r): string
    {
        return $r['status'] === -1 ? (string) $r['error'] : $this->failure($r);
    }

    /** @return array{0: int, 1: int} il ve ilçe kodu (bulunamazsa 0; MNG adla da eşleştirir) */
    private function codes(App $app, array $c, string $city, string $district): array
    {
        $cities = $this->list($app, $c, 'mng.cities', '/cbsinfoapi/getcities');
        $cityCode = (int) ($cities[self::fold($city)] ?? 0);
        if (!$cityCode) {
            return [0, 0];
        }
        $districts = $this->list($app, $c, 'mng.districts.' . $cityCode, '/cbsinfoapi/getdistricts/' . $cityCode);
        return [$cityCode, (int) ($districts[self::fold($district)] ?? 0)];
    }

    /** İl/ilçe listesi (ad => kod), bir hafta saklanır; boş yanıt saklanmaz. @return array<string, int> */
    private function list(App $app, array $c, string $cacheKey, string $path): array
    {
        $cached = $app->cache()->get($cacheKey);
        if (is_array($cached) && $cached) {
            return $cached;
        }
        $r = $this->call($app, $c, 'GET', $path);
        $out = [];
        foreach (is_array($r['json']) && $r['status'] === 200 ? $r['json'] : [] as $x) {
            if (is_array($x)) {
                $out[self::fold((string) ($x['name'] ?? ''))] = (int) ($x['code'] ?? 0);
            }
        }
        if ($out) {
            $app->cache()->set($cacheKey, $out, 7 * 86400);
        }
        return $out;
    }

    public function createShipment(App $app, array $order, array $config): array
    {
        $rc = $this->receiver($order);
        if ($rc['address'] === '' || $rc['city'] === '' || $rc['district'] === '' || $rc['phone'] === '') {
            return ['ok' => false, 'message' => 'Alıcı adresi, ilçe, il ya da telefon eksik.'];
        }
        $t = $this->token($app, $config);
        if (!$t['ok']) {
            return ['ok' => false, 'message' => (string) $t['message']];
        }
        $p = $this->parcel($app, $order);
        $ref = self::key($order);
        [$cityCode, $districtCode] = $this->codes($app, $config, $rc['city'], $rc['district']);
        $piece = ['barcode' => $ref . '_1', 'desi' => (int) ceil($p['desi']), 'kg' => (int) ceil($p['kg']), 'content' => mb_substr($p['content'], 0, 100)];
        $create = $this->call($app, $config, 'POST', '/standardcmdapi/createOrder', [
            'order' => [
                'referenceId' => $ref, 'barcode' => $ref, 'billOfLandingId' => (string) $order['number'], 'isCOD' => 0, 'codAmount' => 0,
                'shipmentServiceType' => 1, 'packagingType' => 3, 'content' => mb_substr($p['content'], 0, 200),
                'smsPreference1' => 1, 'smsPreference2' => 0, 'smsPreference3' => 0, 'paymentType' => 1, 'deliveryType' => 1,
                'description' => '', 'marketPlaceShortCode' => '', 'marketPlaceSaleCode' => '', 'pudoId' => '',
            ],
            'orderPieceList' => [$piece],
            'recipient' => [
                'customerId' => '', 'refCustomerId' => '', 'cityCode' => $cityCode, 'districtCode' => $districtCode,
                'cityName' => self::upper($rc['city']), 'districtName' => self::upper($rc['district']), 'address' => mb_substr($rc['address'], 0, 250),
                'fullName' => mb_substr($rc['name'], 0, 100), 'mobilePhoneNumber' => $rc['phone'], 'bussinessPhoneNumber' => '', 'homePhoneNumber' => '',
                'email' => $rc['email'], 'taxOffice' => '', 'taxNumber' => '',
            ],
        ]);
        // aynı referansla daha önce kayıt açıldıysa (önceki deneme yarıda kaldıysa) barkod adımına geçilir
        if ($create['status'] !== 200 && !self::isDuplicate($create)) {
            return ['ok' => false, 'message' => $this->fail($create)];
        }
        $bc = $this->call($app, $config, 'POST', '/barcodecmdapi/createbarcode', [
            'referenceId' => $ref, 'billOfLandingId' => (string) $order['number'], 'isCOD' => 0, 'codAmount' => 0, 'printReferenceBarcodeOnError' => 0,
            'message' => '', 'additionalContent1' => '', 'additionalContent2' => '', 'additionalContent3' => '', 'additionalContent4' => '',
            'packagingType' => 3, 'orderPieceList' => [$piece],
        ]);
        if ($bc['status'] !== 200 || !is_array($bc['json'])) {
            return ['ok' => false, 'message' => 'Sipariş MNG\'ye kaydedildi ama barkod alınamadı: ' . $this->fail($bc)];
        }
        $list = array_is_list($bc['json']) ? $bc['json'] : [$bc['json']];
        $first = (array) ($list[0] ?? []);
        $shipmentId = trim((string) ($first['shipmentId'] ?? ''));
        $zpl = [];
        foreach ($list as $el) {
            foreach ((array) ($el['barcodes'] ?? []) as $b) {
                if (is_array($b) && trim((string) ($b['value'] ?? '')) !== '') {
                    $zpl[] = (string) $b['value'];
                }
            }
        }
        if ($shipmentId === '' && !$zpl) {
            return ['ok' => false, 'message' => 'MNG barkod yanıtında gönderi numarası yok.'];
        }
        $out = ['ok' => true, 'tracking_number' => $shipmentId !== '' ? $shipmentId : $ref, 'reference' => $ref];
        if ($zpl) {
            $out['label'] = ['format' => 'zpl', 'content' => implode("\n", $zpl)];
        }
        return $out;
    }

    public function track(App $app, array $shipment, array $config): array
    {
        $ref = (string) ($shipment['reference'] ?: $shipment['tracking_number']);
        $r = $this->call($app, $config, 'GET', '/standardqueryapi/getshipmentstatus/' . rawurlencode($ref));
        if ($r['status'] === 404) {
            return ['ok' => true, 'status' => 'created'];
        }
        if ($r['status'] !== 200 || !is_array($r['json'])) {
            return ['ok' => false, 'message' => $this->fail($r)];
        }
        $d = array_is_list($r['json']) ? (array) ($r['json'][0] ?? []) : $r['json'];
        $code = (int) ($d['shipmentStatusCode'] ?? 0);
        $text = trim((string) ($d['shipmentStatus'] ?? ''));
        $status = match (true) {
            $code === 5 => 'delivered',
            $code === 7 => 'returned',
            in_array($code, [2, 3, 4, 6, 8], true) => 'in_transit',
            default => 'created',
        };
        return ['ok' => true, 'status' => $status, 'event' => str_replace('_', ' ', $text)];
    }

    public function test(App $app, array $config): array
    {
        $t = $this->token($app, $config, true);
        return $t['ok'] ? ['ok' => true, 'message' => 'Giriş başarılı, API anahtarı alındı.'] : ['ok' => false, 'message' => (string) $t['message']];
    }

    private static function isDuplicate(array $r): bool
    {
        $f = self::fold((string) $r['body']);
        return $r['status'] >= 400 && $r['status'] < 500 && (str_contains($f, 'dahaonce') || str_contains($f, 'mevcut') || str_contains($f, 'already') || str_contains($f, 'exist'));
    }
}
