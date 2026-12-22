<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

/**
 * PttAVM SOAP servisi (developers.pttavm.com), https://ws.pttavm.com:93/service.svc:
 *  - Kimlik: WS-Security UsernameToken (PttAVM'nin verdiği kullanıcı adı ve şifre)
 *  - Fiyat/stok: UpdateProductsStockPrice (ProductStockPriceRequest: Barcode, Quantity, PriceWithoutVAT, VATRate...) — sıraya alınır
 *  - Ürünler: StokKontrolListesi (ShopId, SearchPage 0..) — sayfa başına 1000 ürün
 *  - Siparişler: SiparisKontrolListesiV2 (BaslangicTarihi, BitisTarihi, AktifSiparisler)
 */
final class Pttavm extends Base
{
    private const URL = 'https://ws.pttavm.com:93/service.svc';
    private const NS_REQ = 'http://schemas.datacontract.org/2004/07/ePttAVMService.Model.Requests';

    public function code(): string { return 'pttavm'; }
    public function label(): string { return 'PttAVM'; }
    public function defaultCommission(): float { return 10.0; }

    public function fields(): array
    {
        return [
            ['key' => 'username', 'label' => 'API kullanıcı adı', 'type' => 'text'],
            ['key' => 'password', 'label' => 'API şifresi', 'type' => 'secret'],
            ['key' => 'shop_id', 'label' => 'Mağaza (Shop) ID', 'type' => 'text', 'help' => 'Ürünleri siteye çekmek için gerekir.'],
        ];
    }

    private static function x(string $v): string
    {
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @return array{status: int, body: string, xml: ?\SimpleXMLElement, fault: string} */
    private function soap(array $c, string $action, string $bodyXml): array
    {
        $created = gmdate('Y-m-d\TH:i:s.000\Z');
        $expires = gmdate('Y-m-d\TH:i:s.000\Z', time() + 300);
        $env = '<?xml version="1.0" encoding="utf-8"?>'
            . '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tem="http://tempuri.org/" xmlns:ept="' . self::NS_REQ . '">'
            . '<soapenv:Header><wsse:Security soapenv:mustUnderstand="1" xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd"'
            . ' xmlns:wsu="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd">'
            . '<wsu:Timestamp wsu:Id="TS-1"><wsu:Created>' . $created . '</wsu:Created><wsu:Expires>' . $expires . '</wsu:Expires></wsu:Timestamp>'
            . '<wsse:UsernameToken wsu:Id="UT-1"><wsse:Username>' . self::x(trim((string) ($c['username'] ?? ''))) . '</wsse:Username>'
            . '<wsse:Password Type="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText">' . self::x((string) ($c['password'] ?? '')) . '</wsse:Password>'
            . '</wsse:UsernameToken></wsse:Security></soapenv:Header>'
            . '<soapenv:Body>' . $bodyXml . '</soapenv:Body></soapenv:Envelope>';
        $r = $this->app->http()->request('POST', self::URL, ['Content-Type' => 'text/xml;charset=UTF-8', 'SOAPAction' => '"http://tempuri.org/IService/' . $action . '"'], $env, 60);
        $xml = null;
        $fault = '';
        if ((string) $r['body'] !== '') {
            $prev = libxml_use_internal_errors(true);
            $loaded = simplexml_load_string((string) $r['body'], \SimpleXMLElement::class, LIBXML_NONET);
            $xml = $loaded === false ? null : $loaded;   // SOAP kökü boş öğe gibi false sayılır; === ile bakılmalı
            libxml_use_internal_errors($prev);
            if ($xml !== null && ($f = $xml->xpath('//*[local-name()="Fault"]//*[local-name()="faultstring" or local-name()="Text"]'))) {
                $fault = trim((string) $f[0]);
            }
        }
        return ['status' => (int) $r['status'], 'body' => (string) $r['body'], 'xml' => $xml, 'fault' => $fault, 'error' => (string) ($r['error'] ?? '')];
    }

    private function soapError(array $r): string
    {
        if ($r['fault'] !== '') {
            return str_contains(mb_strtolower($r['fault']), 'security') || str_contains(mb_strtolower($r['fault']), 'authenticat')
                ? 'PttAVM kullanıcı adı ya da şifre hatalı.' : 'PttAVM hatası: ' . mb_substr($r['fault'], 0, 300);
        }
        return $this->error(['status' => $r['status'], 'json' => null, 'error' => $r['error']]);
    }

    /** Yanıttaki ilk eşleşen öğenin metni (ad alanı önekinden bağımsız). */
    private static function val(\SimpleXMLElement $n, string $name): string
    {
        $r = $n->xpath('./*[local-name()="' . $name . '"]');
        return $r ? trim((string) $r[0]) : '';
    }

    private static function all(?\SimpleXMLElement $n, string $name): array
    {
        return $n !== null ? ($n->xpath('//*[local-name()="' . $name . '"]') ?: []) : [];
    }

    public function test(array $config): array
    {
        if ($e = self::need($config, ['username' => 'API kullanıcı adı', 'password' => 'API şifresi'])) {
            return ['ok' => false, 'message' => $e];
        }
        $d = date('Y-m-d');
        $r = $this->soap($config, 'SiparisKontrolListesiV2', '<tem:SiparisKontrolListesiV2><tem:BaslangicTarihi>' . $d . '</tem:BaslangicTarihi><tem:BitisTarihi>' . $d
            . '</tem:BitisTarihi><tem:AktifSiparisler>0</tem:AktifSiparisler></tem:SiparisKontrolListesiV2>');
        return $r['status'] === 200 && $r['fault'] === '' ? ['ok' => true, 'message' => 'Bağlantı başarılı.'] : ['ok' => false, 'message' => $this->soapError($r)];
    }

    public function pushPriceStock(array $config, array $items): array
    {
        $xml = '';
        foreach ($items as $i) {
            $vat = (int) ($i['vat'] ?? 20);
            // WCF sözleşmesinde alanlar alfabetik sırada olmalı
            $xml .= '<ept:ProductStockPriceRequest><ept:Active>true</ept:Active><ept:Barcode>' . self::x((string) $i['barcode']) . '</ept:Barcode><ept:Discount>0</ept:Discount>'
                . '<ept:PriceWithVAT>0</ept:PriceWithVAT><ept:PriceWithoutVAT>' . number_format(self::net((float) $i['price'], $vat), 2, '.', '') . '</ept:PriceWithoutVAT>'
                . '<ept:Quantity>' . max(0, (int) $i['stock']) . '</ept:Quantity><ept:VATRate>' . $vat . '</ept:VATRate></ept:ProductStockPriceRequest>';
        }
        $r = $this->soap($config, 'UpdateProductsStockPrice', '<tem:UpdateProductsStockPrice><tem:items>' . $xml . '</tem:items></tem:UpdateProductsStockPrice>');
        if ($r['status'] !== 200 || $r['fault'] !== '' || $r['xml'] === null) {
            return ['ok' => false, 'message' => $this->soapError($r)];
        }
        $ok = self::all($r['xml'], 'Success');
        if ($ok && strtolower(trim((string) $ok[0])) !== 'true') {
            $m = self::all($r['xml'], 'Message');
            return ['ok' => false, 'message' => 'PttAVM: ' . ($m ? trim((string) $m[0]) : 'istek reddedildi')];
        }
        $t = self::all($r['xml'], 'TrackingId');
        return ['ok' => true, 'ref' => $t ? trim((string) $t[0]) : ''];
    }

    public static function mapStatus(string $s): string
    {
        $s = self::lower($s);
        return match (true) {
            str_contains($s, 'iptal') => 'cancelled',
            str_contains($s, 'iade') => 'returned',
            str_contains($s, 'teslim') => 'delivered',
            str_contains($s, 'kargo') || str_contains($s, 'gönderil') || str_contains($s, 'yolda') => 'shipped',
            default => 'new',
        };
    }

    public function fetchOrders(array $config, int $since): array
    {
        $from = date('Y-m-d', max($since, time() - 30 * 86400));
        $r = $this->soap($config, 'SiparisKontrolListesiV2', '<tem:SiparisKontrolListesiV2><tem:BaslangicTarihi>' . $from . '</tem:BaslangicTarihi><tem:BitisTarihi>'
            . date('Y-m-d', time() + 86400) . '</tem:BitisTarihi><tem:AktifSiparisler>0</tem:AktifSiparisler></tem:SiparisKontrolListesiV2>');
        if ($r['status'] !== 200 || $r['fault'] !== '' || $r['xml'] === null) {
            return ['ok' => false, 'message' => $this->soapError($r)];
        }
        $orders = [];
        foreach (self::all($r['xml'], 'TedarikciSiparisKontrolV2') as $o) {
            $lines = [];
            $statuses = [];
            $total = 0.0;
            foreach ($o->xpath('.//*[local-name()="SiparisUrun"]') ?: [] as $u) {
                $st = self::mapStatus(self::val($u, 'SiparisDurumu'));
                $statuses[] = $st;
                if ($st === 'cancelled') {
                    continue;
                }
                $qty = max(1, (int) self::val($u, 'ToplamIslemAdedi'));
                $sum = (float) self::val($u, 'KdvDahilToplamTutar');
                $total += $sum;
                $bc = self::val($u, 'VariantBarkod') ?: self::val($u, 'UrunBarkod');
                $lines[] = ['barcode' => $bc, 'sku' => '', 'name' => self::val($u, 'Urun'), 'qty' => $qty, 'unit_price' => round($sum / $qty, 2),
                    'vat_rate' => (int) self::val($u, 'KdvOrani') ?: 20];
            }
            $status = !$lines ? 'cancelled' : (in_array('returned', $statuses, true) ? 'returned' : (in_array('delivered', $statuses, true) ? 'delivered'
                : (in_array('shipped', $statuses, true) ? 'shipped' : 'new')));
            $name = trim(self::val($o, 'MusteriAdi') . ' ' . self::val($o, 'MusteriSoyadi'));
            $phone = self::val($o, 'TelefonNo');
            $date = self::val($o, 'IslemTarihi');
            $no = self::val($o, 'SiparisNo');
            $orders[] = [
                'remote_id' => $no, 'number' => $no, 'status' => $status,
                'date' => $date !== '' && strtotime($date) ? date('Y-m-d H:i:s', (int) strtotime($date)) : date('Y-m-d H:i:s'),
                'total' => round($total, 2),
                'customer' => ['name' => $name, 'email' => self::val($o, 'Eposta'), 'phone' => $phone],
                'shipping' => ['full_name' => $name, 'phone' => $phone, 'city' => self::val($o, 'SiparisIli'), 'district' => self::val($o, 'SiparisIlce'),
                    'address' => self::val($o, 'SiparisAdresi'), 'postcode' => '', 'company' => '', 'tax_number' => '', 'tax_office' => ''],
                'billing' => ['full_name' => trim(self::val($o, 'FaturaMusteriAdi') . ' ' . self::val($o, 'FaturaMusteriSoyadi')) ?: $name, 'phone' => $phone,
                    'city' => self::val($o, 'FaturaIli'), 'district' => self::val($o, 'FaturaIlce'), 'address' => self::val($o, 'FaturaAdresi'), 'postcode' => '',
                    'company' => self::val($o, 'FirmaUnvani'), 'tax_number' => self::val($o, 'VergiNo') ?: self::val($o, 'TCKN'), 'tax_office' => self::val($o, 'VergiDaire')],
                'lines' => $lines, 'carrier' => 'PTT Kargo', 'tracking_number' => self::val($o, 'KargoBarkod'),
            ];
        }
        return ['ok' => true, 'orders' => array_values(array_filter($orders, fn($o) => $o['remote_id'] !== ''))];
    }

    public function fetchProducts(array $config, string $cursor = ''): array
    {
        if ($e = self::need($config, ['shop_id' => 'Mağaza (Shop) ID'])) {
            return ['ok' => false, 'message' => $e];
        }
        $page = (int) $cursor;
        $body = '<tem:StokKontrolListesi><tem:ShopId>' . (int) $config['shop_id'] . '</tem:ShopId><tem:SearchKategoriId>0</tem:SearchKategoriId>'
            . '<tem:SearchAltKategoriId>0</tem:SearchAltKategoriId><tem:SearchUrunAdi></tem:SearchUrunAdi><tem:SearchBarkod></tem:SearchBarkod>'
            . '<tem:SearchAktifPasif>0</tem:SearchAktifPasif><tem:SearchMevcut>0</tem:SearchMevcut><tem:SearchTedarikciKategoriId>0</tem:SearchTedarikciKategoriId>'
            . '<tem:SearchYeniKategoriId>0</tem:SearchYeniKategoriId><tem:SearchPage>' . $page . '</tem:SearchPage></tem:StokKontrolListesi>';
        $r = $this->soap($config, 'StokKontrolListesi', $body);
        if ($r['status'] !== 200 || $r['fault'] !== '' || $r['xml'] === null) {
            return ['ok' => false, 'message' => $this->soapError($r)];
        }
        $items = [];
        $rows = self::all($r['xml'], 'StokKontrolDetay');
        foreach ($rows as $p) {
            $images = array_values(array_filter([self::val($p, 'Resim1Url'), self::val($p, 'Resim2Url'), self::val($p, 'Resim3Url')]));
            $items[] = ['barcode' => self::val($p, 'Barkod'), 'sku' => self::val($p, 'UrunKodu'), 'group' => '', 'name' => self::val($p, 'UrunAdi'),
                'description' => self::val($p, 'UzunAciklama') ?: self::val($p, 'Aciklama'), 'price' => self::val($p, 'KDVli'), 'list_price' => '',
                'stock' => self::val($p, 'Miktar'), 'brand' => '', 'category' => self::val($p, 'AltKategoriAdi'), 'images' => $images, 'vat' => self::val($p, 'KDVOran')];
        }
        return ['ok' => true, 'items' => $items, 'next' => count($rows) >= 1000 && $page < 1000 ? (string) ($page + 1) : null];
    }
}
