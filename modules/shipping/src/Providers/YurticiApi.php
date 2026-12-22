<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping\Providers;

use Sp\Core\App;

/**
 * Yurtiçi Kargo (KOPS web servisi, ShippingOrderDispatcherServices).
 *   Gönderi: createShipment (kargo anahtarı = sipariş numarası; şube bu anahtarla gönderiyi bulur)
 *   Takip:   queryShipment (keyType 0 = kargo anahtarı); gönderi şubede işlem görünce "docId" (gönderi kodu) döner
 *   Etiket:  Yurtiçi etiket dosyası vermez; paket üzerine kargo anahtarı barkodu basılır (panelde "Etiket yazdır").
 * Test ortamı kullanıcısı Yurtiçi'nin belgesindeki YKTEST / YK'dır.
 */
final class YurticiApi extends CarrierBase
{
    private const NS = 'http://yurticikargo.com.tr/ShippingOrderDispatcherServices';
    private const PATH = '/KOPSWebServices/ShippingOrderDispatcherServices';
    private const LIVE = 'https://ws.yurticikargo.com';
    private const TEST = 'http://testwebservices.yurticikargo.com:9090';

    public function fields(): array
    {
        return array_merge([
            ['key' => 'username', 'label' => 'Web servis kullanıcı adı', 'type' => 'text'],
            ['key' => 'password', 'label' => 'Web servis şifresi', 'type' => 'secret'],
            ['key' => 'customer_code', 'label' => 'Müşteri / cari kodu', 'type' => 'text'],
        ], $this->commonFields());
    }

    private function url(array $c): string
    {
        $base = $this->baseUrl($c, self::LIVE, self::TEST);
        return str_contains($base, 'ShippingOrderDispatcherServices') ? $base : $base . self::PATH;
    }

    private function auth(array $c, string $langTag = 'userLanguage'): string
    {
        return '<wsUserName>' . self::esc($c['username']) . '</wsUserName><wsPassword>' . self::esc($c['password']) . "</wsPassword><$langTag>TR</$langTag>";
    }

    public function createShipment(App $app, array $order, array $config): array
    {
        if ($m = $this->missing($config, ['username', 'password'])) {
            return ['ok' => false, 'message' => $m];
        }
        $rc = $this->receiver($order);
        if ($rc['address'] === '' || $rc['city'] === '' || $rc['district'] === '' || $rc['phone'] === '') {
            return ['ok' => false, 'message' => 'Alıcı adresi, ilçe, il ya da telefon eksik.'];
        }
        $p = $this->parcel($app, $order);
        $key = self::key($order);
        $xml = '<tns:createShipment xmlns:tns="' . self::NS . '">' . $this->auth($config) . '<ShippingOrderVO>'
            . '<cargoKey>' . self::esc($key) . '</cargoKey><invoiceKey>' . self::esc($key) . '</invoiceKey>'
            . '<receiverCustName>' . self::esc(mb_substr($rc['name'], 0, 200)) . '</receiverCustName>'
            . '<receiverAddress>' . self::esc(mb_substr($rc['address'], 0, 200)) . '</receiverAddress>'
            . '<cityName>' . self::esc(self::upper($rc['city'])) . '</cityName><townName>' . self::esc(self::upper($rc['district'])) . '</townName>'
            . '<receiverPhone1>' . self::esc($rc['phone']) . '</receiverPhone1>'
            . '<emailAddress>' . self::esc($rc['email']) . '</emailAddress>'
            . '<desi>' . self::num($p['desi']) . '</desi><kg>' . self::num($p['kg']) . '</kg><cargoCount>1</cargoCount>'
            . '<description>' . self::esc(mb_substr($p['content'], 0, 200)) . '</description>'
            . '</ShippingOrderVO></tns:createShipment>';
        $r = $this->soap($app, $this->url($config), '', $xml);
        if ($r['status'] !== 200 || !$r['xml'] || $r['fault'] !== '') {
            return ['ok' => false, 'message' => $this->failure($r)];
        }
        $err = $this->error($r['xml']);
        if ($err !== '' && !self::isDuplicate($err)) {
            return ['ok' => false, 'message' => 'Yurtiçi Kargo: ' . $err];
        }
        $cargoKey = $this->xtext($r['xml'], 'cargoKey') ?: $key;
        return ['ok' => true, 'tracking_number' => $cargoKey, 'reference' => $cargoKey];
    }

    /** outFlag / errCode alanlarından hata metni; hata yoksa boş. */
    private function error(\DOMXPath $xp): string
    {
        $flag = $this->xtext($xp, 'outFlag');
        $code = $this->xtext($xp, 'errCode');
        if (($flag === '' || $flag === '0') && ($code === '' || $code === '0')) {
            return '';
        }
        $msg = $this->xtext($xp, 'errMessage') ?: $this->xtext($xp, 'outResult');
        return $msg !== '' ? $msg : 'işlem yapılamadı (kod ' . ($code ?: $flag) . ').';
    }

    public function track(App $app, array $shipment, array $config): array
    {
        if ($m = $this->missing($config, ['username', 'password'])) {
            return ['ok' => false, 'message' => $m];
        }
        $key = (string) ($shipment['reference'] ?: $shipment['tracking_number']);
        $xml = '<tns:queryShipment xmlns:tns="' . self::NS . '">' . $this->auth($config, 'wsLanguage')
            . '<keys>' . self::esc($key) . '</keys><keyType>0</keyType><addHistoricalData>true</addHistoricalData><onlyTracking>false</onlyTracking></tns:queryShipment>';
        $r = $this->soap($app, $this->url($config), '', $xml);
        if ($r['status'] !== 200 || !$r['xml'] || $r['fault'] !== '') {
            return ['ok' => false, 'message' => $this->failure($r)];
        }
        $xp = $r['xml'];
        $detail = $this->xall($xp, 'shippingDeliveryDetailVO')[0] ?? null;
        if (!$detail) {
            $err = $this->error($xp);
            return $err !== '' ? ['ok' => false, 'message' => 'Yurtiçi Kargo: ' . $err] : ['ok' => true, 'status' => 'created'];
        }
        $op = strtoupper($this->xtext($xp, 'operationStatus', $detail));
        $opCode = $this->xtext($xp, 'operationCode', $detail);
        $item = $this->xall($xp, 'shippingDeliveryItemDetailVO', $detail)[0] ?? null;
        $msg = $this->xtext($xp, 'operationMessage', $detail) ?: ($item ? $this->xtext($xp, 'cargoEventExplanation', $item) : '');
        $f = self::fold($msg . ' ' . ($item ? $this->xtext($xp, 'cargoReasonExplanation', $item) : ''));
        $status = match (true) {
            $op === 'DLV' || $opCode === '5' || (str_contains($f, 'teslimedildi') && !str_contains($f, 'teslimedilemedi')) => 'delivered',
            str_contains($f, 'iade') => 'returned',
            in_array($op, ['IND', 'ISR'], true) || in_array($opCode, ['1', '2', '3'], true) => 'in_transit',
            default => 'created',   // NOP: şube henüz işlem yapmadı; CNL/ISC: iptal (panelde görünür)
        };
        $out = ['ok' => true, 'status' => $status, 'event' => $msg];
        $doc = $item ? $this->xtext($xp, 'docId', $item) : '';
        if ($doc !== '') {
            $out['tracking_number'] = $doc;   // müşterinin Yurtiçi sitesinde sorgulayacağı gönderi kodu
        }
        return $out;
    }

    public function test(App $app, array $config): array
    {
        $r = $this->track($app, ['reference' => 'BAGLANTITESTI', 'tracking_number' => ''], $config);
        if (!$r['ok']) {
            $f = self::fold((string) $r['message']);
            // bilinmeyen anahtar için "kayıt bulunamadı" demesi, giriş bilgilerinin kabul edildiğini gösterir
            if (str_contains($f, 'bulunamad') || str_contains($f, 'kayityok')) {
                return ['ok' => true, 'message' => 'Servise bağlanıldı, bilgiler kabul edildi.'];
            }
            return ['ok' => false, 'message' => (string) $r['message']];
        }
        return ['ok' => true, 'message' => 'Servise bağlanıldı, bilgiler kabul edildi.'];
    }

    private static function isDuplicate(string $msg): bool
    {
        $f = self::fold($msg);
        return str_contains($f, 'dahaonce') || str_contains($f, 'mevcut');
    }
}
