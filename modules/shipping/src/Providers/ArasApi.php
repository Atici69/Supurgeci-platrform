<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping\Providers;

use Sp\Core\App;

/**
 * Aras Kargo.
 *   Gönderi:  arascargoservice.asmx → SetOrder (sipariş kaydı; kargo şubede barkodlanır)
 *   Etiket:   arascargoservice.asmx → GetBarcode (ZPL ya da resim; hesapta açıksa)
 *   Takip:    ArasCargoIntegrationService.svc → GetQueryJSON (QueryType 1, entegrasyon kodu ile)
 * Sipariş servisi ile takip servisinin kullanıcı bilgileri Aras'ta ayrı verilebilir; takip için ayrı bilgi
 * verildiyse panelde "Takip servisi" alanlarına yazılır, boşsa sipariş servisinin bilgileri kullanılır.
 */
final class ArasApi extends CarrierBase
{
    private const NS = 'http://tempuri.org/';
    private const ORDER_LIVE = 'https://customerws.araskargo.com.tr/arascargoservice/arascargoservice.asmx';
    private const ORDER_TEST = 'https://customerservicestest.araskargo.com.tr/arascargoservice/arascargoservice.asmx';
    private const QUERY_LIVE = 'https://customerservices.araskargo.com.tr/ArasCargoCustomerIntegrationService/ArasCargoIntegrationService.svc';
    private const QUERY_TEST = 'https://customerservicestest.araskargo.com.tr/ArasCargoCustomerIntegrationService/ArasCargoIntegrationService.svc';

    public function fields(): array
    {
        return array_merge([
            ['key' => 'username', 'label' => 'Kullanıcı adı', 'type' => 'text'],
            ['key' => 'password', 'label' => 'Şifre', 'type' => 'secret'],
            ['key' => 'customer_code', 'label' => 'Müşteri kodu', 'type' => 'text'],
            ['key' => 'query_username', 'label' => 'Takip servisi kullanıcı adı (boşsa yukarıdaki)', 'type' => 'text'],
            ['key' => 'query_password', 'label' => 'Takip servisi şifresi (boşsa yukarıdaki)', 'type' => 'secret'],
        ], $this->commonFields());
    }

    private function orderUrl(array $c): string
    {
        return $this->baseUrl($c, self::ORDER_LIVE, self::ORDER_TEST);
    }

    private function queryUrl(array $c): string
    {
        return $this->testMode($c) ? self::QUERY_TEST : self::QUERY_LIVE;
    }

    public function createShipment(App $app, array $order, array $config): array
    {
        if ($m = $this->missing($config, ['username', 'password'])) {
            return ['ok' => false, 'message' => $m];
        }
        $rc = $this->receiver($order);
        if ($rc['address'] === '' || $rc['city'] === '' || $rc['district'] === '') {
            return ['ok' => false, 'message' => 'Alıcı adresi, ilçe ya da il eksik.'];
        }
        $p = $this->parcel($app, $order);
        $key = self::key($order);
        $u = self::esc($config['username']);
        $pw = self::esc($config['password']);
        $xml = '<tem:SetOrder xmlns:tem="' . self::NS . '"><tem:orderInfo><tem:Order>'
            . "<tem:UserName>$u</tem:UserName><tem:Password>$pw</tem:Password>"
            . '<tem:TradingWaybillNumber>' . self::esc($key) . '</tem:TradingWaybillNumber>'
            . '<tem:InvoiceNumber>' . self::esc($key) . '</tem:InvoiceNumber>'
            . '<tem:IntegrationCode>' . self::esc($key) . '</tem:IntegrationCode>'
            . '<tem:ReceiverName>' . self::esc($rc['name']) . '</tem:ReceiverName>'
            . '<tem:ReceiverAddress>' . self::esc($rc['address']) . '</tem:ReceiverAddress>'
            . '<tem:ReceiverPhone1>' . self::esc($rc['phone']) . '</tem:ReceiverPhone1>'
            . '<tem:ReceiverCityName>' . self::esc(self::upper($rc['city'])) . '</tem:ReceiverCityName>'
            . '<tem:ReceiverTownName>' . self::esc(self::upper($rc['district'])) . '</tem:ReceiverTownName>'
            . '<tem:VolumetricWeight>' . self::num($p['desi']) . '</tem:VolumetricWeight>'
            . '<tem:Weight>' . self::num($p['kg']) . '</tem:Weight>'
            . '<tem:PieceCount>1</tem:PieceCount>'
            . '<tem:Description>' . self::esc($p['content']) . '</tem:Description>'
            . '<tem:PayorTypeCode>1</tem:PayorTypeCode><tem:IsWorldWide>0</tem:IsWorldWide>'
            . '<tem:IsCod>0</tem:IsCod><tem:CodAmount>0</tem:CodAmount>'
            . '<tem:PieceDetails><tem:PieceDetail>'
            . '<tem:VolumetricWeight>' . self::num($p['desi']) . '</tem:VolumetricWeight><tem:Weight>' . self::num($p['kg']) . '</tem:Weight>'
            . '<tem:BarcodeNumber>' . self::esc($key) . '</tem:BarcodeNumber><tem:Description>' . self::esc(mb_substr($p['content'], 0, 100)) . '</tem:Description>'
            . '</tem:PieceDetail></tem:PieceDetails>'
            . "</tem:Order></tem:orderInfo><tem:userName>$u</tem:userName><tem:password>$pw</tem:password></tem:SetOrder>";
        $r = $this->soap($app, $this->orderUrl($config), self::NS . 'SetOrder', $xml);
        if ($r['status'] !== 200 || !$r['xml'] || $r['fault'] !== '') {
            return ['ok' => false, 'message' => $this->failure($r)];
        }
        $info = $this->xall($r['xml'], 'OrderResultInfo')[0] ?? null;
        $code = $this->xtext($r['xml'], 'ResultCode', $info);
        $msg = $this->xtext($r['xml'], 'ResultMessage', $info);
        if ($code !== '' && $code !== '0' && !self::isDuplicate($msg)) {
            return ['ok' => false, 'message' => 'Aras Kargo: ' . ($msg !== '' ? $msg : 'gönderi oluşturulamadı (kod ' . $code . ').')];
        }
        $out = ['ok' => true, 'tracking_number' => $key, 'reference' => $key];
        if ($label = $this->fetchLabel($app, $config, $key)) {
            $out['label'] = $label;
        }
        return $out;
    }

    /** Barkod etiketi (hesapta açık değilse boş döner; gönderi yine oluşur). @return array{format: string, content: string}|null */
    private function fetchLabel(App $app, array $config, string $key): ?array
    {
        $xml = '<tem:GetBarcode xmlns:tem="' . self::NS . '"><tem:userName>' . self::esc($config['username']) . '</tem:userName>'
            . '<tem:password>' . self::esc($config['password']) . '</tem:password><tem:integrationCode>' . self::esc($key) . '</tem:integrationCode></tem:GetBarcode>';
        try {
            $r = $this->soap($app, $this->orderUrl($config), self::NS . 'GetBarcode', $xml);
        } catch (\Throwable) {
            return null;
        }
        if ($r['status'] !== 200 || !$r['xml']) {
            return null;
        }
        $zpl = [];
        foreach ($this->xall($r['xml'], 'ZebraZpl') as $n) {
            foreach ($n->childNodes->length > 1 ? iterator_to_array($n->childNodes) : [$n] as $c) {
                $t = trim((string) $c->textContent);
                if ($t !== '') {
                    $zpl[] = $t;
                }
            }
        }
        if ($zpl) {
            return ['format' => 'zpl', 'content' => implode("\n", $zpl)];
        }
        $img = $this->xtext($r['xml'], 'Images');
        $bin = $img !== '' ? base64_decode($img, true) : false;
        return $bin !== false && $bin !== '' ? ['format' => 'png', 'content' => $bin] : null;
    }

    public function track(App $app, array $shipment, array $config): array
    {
        $key = (string) ($shipment['reference'] ?: $shipment['tracking_number']);
        $r = $this->query($app, $config, $key);
        if (!$r['ok']) {
            return $r;
        }
        $rows = $r['rows'];
        if (!$rows) {
            return ['ok' => true, 'status' => 'created'];
        }
        $last = $rows[array_key_last($rows)];
        $codeNo = trim((string) ($last['DURUM_KODU'] ?? ''));
        $text = trim((string) ($last['DURUMU'] ?? $last['ACIKLAMA'] ?? ''));
        $f = self::fold($text);
        $status = match (true) {
            $codeNo === '6' || str_contains($f, 'teslimedildi') => 'delivered',
            $codeNo === '7' || str_contains($f, 'iade') => 'returned',
            in_array($codeNo, ['2', '3', '4', '5'], true) || $f !== '' => 'in_transit',
            default => 'created',
        };
        $out = ['ok' => true, 'status' => $status, 'event' => $text];
        $no = trim((string) ($last['KARGO_TAKIP_NO'] ?? ''));
        if ($no !== '') {
            $out['tracking_number'] = $no;   // müşterinin Aras sitesinde sorgulayacağı numara
        }
        return $out;
    }

    /** @return array{ok: bool, rows?: list<array<string, mixed>>, message?: string} */
    private function query(App $app, array $config, string $key): array
    {
        if ($m = $this->missing($config, ['username', 'password'])) {
            return ['ok' => false, 'message' => $m];
        }
        $user = trim((string) ($config['query_username'] ?? '')) ?: (string) $config['username'];
        $pass = (string) ($config['query_password'] ?? '') !== '' ? (string) $config['query_password'] : (string) $config['password'];
        $login = '<LoginInfo><UserName>' . self::esc($user) . '</UserName><Password>' . self::esc($pass) . '</Password><CustomerCode>'
            . self::esc((string) ($config['customer_code'] ?? '')) . '</CustomerCode></LoginInfo>';
        $q = '<QueryInfo><QueryType>1</QueryType><IntegrationCode>' . self::esc($key) . '</IntegrationCode></QueryInfo>';
        $xml = '<tem:GetQueryJSON xmlns:tem="' . self::NS . '"><tem:loginInfo>' . self::esc($login) . '</tem:loginInfo><tem:queryInfo>' . self::esc($q) . '</tem:queryInfo></tem:GetQueryJSON>';
        $r = $this->soap($app, $this->queryUrl($config), self::NS . 'IArasCargoIntegrationService/GetQueryJSON', $xml);
        if ($r['status'] !== 200 || !$r['xml'] || $r['fault'] !== '') {
            return ['ok' => false, 'message' => $this->failure($r)];
        }
        $json = $this->xtext($r['xml'], 'GetQueryJSONResult');
        $d = json_decode($json, true);
        if (!is_array($d)) {
            $f = self::fold($json);
            if ($json !== '' && (str_contains($f, 'hatali') || str_contains($f, 'yetki') || str_contains($f, 'gecersiz') || str_contains($f, 'login'))) {
                return ['ok' => false, 'message' => 'Aras Kargo takip servisi: ' . mb_substr($json, 0, 200)];
            }
            return ['ok' => true, 'rows' => []];
        }
        $cargo = $d['QueryResult']['Cargo'] ?? $d['Cargo'] ?? [];
        $rows = is_array($cargo) ? (array_is_list($cargo) ? array_values(array_filter($cargo, 'is_array')) : [$cargo]) : [];
        return ['ok' => true, 'rows' => $rows];
    }

    public function test(App $app, array $config): array
    {
        $r = $this->query($app, $config, 'BAGLANTI-TESTI');
        return $r['ok'] ? ['ok' => true, 'message' => 'Takip servisine bağlanıldı, bilgiler kabul edildi.'] : ['ok' => false, 'message' => (string) $r['message']];
    }

    private static function isDuplicate(string $msg): bool
    {
        $f = self::fold($msg);
        return str_contains($f, 'dahaonce') || str_contains($f, 'mevcut') || str_contains($f, 'already');
    }
}
