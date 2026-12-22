<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Http\Client;

/**
 * Aras, Yurtiçi, MNG ve DHL Express bağlantıları: istekler firmaların belgelerindeki biçimde mi gidiyor,
 * yanıtlar (gönderi no, etiket, takip durumu) doğru okunuyor mu? Yanıtlar belgelerdeki örneklere göre hazırlandı;
 * firmaların gerçek test hesabıyla deneme ayrıca yapılmalı.
 */
final class CarrierApisTest extends TestCase
{
    /** @var list<array{m: string, u: string, h: array, b: string}> */
    private array $calls = [];

    private function app(array $routes): \Sp\Core\App
    {
        $this->calls = [];
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping']);
        $this->loginAsAdmin();
        $app->container->instance('http', new Client(function (string $m, string $u, array $h, string $b) use ($routes) {
            $this->calls[] = ['m' => $m, 'u' => $u, 'h' => $h, 'b' => $b];
            foreach ($routes as $pattern => $resp) {
                [$pm, $pp] = str_contains($pattern, ' ') ? explode(' ', $pattern, 2) : ['', $pattern];
                if (($pm === '' || $pm === $m) && str_contains($u . ' ' . $b, $pp)) {
                    return is_callable($resp) ? $resp($u, $b, $h) : $resp;
                }
            }
            return ['status' => 404, 'body' => '{}'];
        }));
        $s = $app->settings();
        foreach (['sender_name' => 'Süpürgeci', 'sender_phone' => '0850 000 00 00', 'sender_address' => 'Atatürk Cad. No 1', 'sender_district' => 'Osmangazi', 'sender_city' => 'Bursa'] as $k => $v) {
            $s->set('shipping.' . $k, $v);
        }
        return $app;
    }

    private function connect(\Sp\Core\App $app, string $code, array $config): void
    {
        $s = $app->settings();
        foreach ($app->container->get('shipments')->provider($code)->fields() as $f) {
            if (array_key_exists($f['key'], $config)) {
                $f['type'] === 'secret' ? $s->setSecret("shipping.api.$code." . $f['key'], (string) $config[$f['key']]) : $s->set("shipping.api.$code." . $f['key'], (string) $config[$f['key']]);
            }
        }
        $s->set("shipping.api.$code.active", '1');
    }

    private function order(\Sp\Core\App $app, array $ship = []): int
    {
        $pid = $app->container->get('catalog')->save(['name' => 'Roborock S7 Yan Fırça', 'price' => 400, 'stock' => 10, 'weight' => 0.4, 'desi' => 2]);
        $db = $app->db();
        $ship += ['full_name' => 'Ayşe Yılmaz', 'phone' => '+90 532 111 22 33', 'address' => 'Caferağa Mah. Moda Cad. No 5 D 3', 'district' => 'Kadıköy', 'city' => 'İstanbul', 'postcode' => '34710'];
        $id = $db->insert('orders', ['number' => 'SPG' . random_int(10000, 99999), 'track_token' => bin2hex(random_bytes(20)), 'email' => 'ayse@test.local',
            'customer_name' => 'Ayşe Yılmaz', 'status' => 'processing', 'payment_status' => 'paid', 'shipping_address' => json_encode($ship, JSON_UNESCAPED_UNICODE),
            'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'grand_total' => 800, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $db->insert('order_items', ['order_id' => $id, 'product_id' => $pid, 'variant_id' => 0, 'sku' => 'RB-S7', 'name' => 'Roborock S7 Yan Fırça', 'variant_label' => '',
            'unit_price' => 400, 'qty' => 2, 'vat_rate' => 20, 'line_total' => 800, 'image' => '']);
        return $id;
    }

    private function find(string $needle): array
    {
        foreach (array_reverse($this->calls) as $c) {
            if (str_contains($c['u'] . ' ' . $c['b'], $needle)) {
                return $c;
            }
        }
        throw new \RuntimeException('İstek gönderilmedi: ' . $needle);
    }

    private static function soap(string $inner): array
    {
        return ['status' => 200, 'body' => '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>' . $inner . '</soap:Body></soap:Envelope>'];
    }

    public function testArasCreatesOrderGetsZplLabelAndTracksDelivery(): void
    {
        $delivered = false;
        $app = $this->app([
            'SetOrder' => self::soap('<SetOrderResponse xmlns="http://tempuri.org/"><SetOrderResult><OrderResultInfo><ResultCode>0</ResultCode><ResultMessage>Başarılı</ResultMessage><InvoiceKey>X</InvoiceKey></OrderResultInfo></SetOrderResult></SetOrderResponse>'),
            'GetBarcode' => self::soap('<GetBarcodeResponse xmlns="http://tempuri.org/"><GetBarcodeResult><ZebraZpl><string>^XA^FO50,50^BCN,100^FDSPG^FS^XZ</string></ZebraZpl></GetBarcodeResult></GetBarcodeResponse>'),
            'GetQueryJSON' => function () use (&$delivered) {
                $json = json_encode(['QueryResult' => ['Cargo' => ['KARGO_TAKIP_NO' => '1234567890123', 'DURUM_KODU' => $delivered ? '6' : '3', 'DURUMU' => $delivered ? 'TESLİM EDİLDİ' : 'YOLDA']]], JSON_UNESCAPED_UNICODE);
                return self::soap('<GetQueryJSONResponse xmlns="http://tempuri.org/"><GetQueryJSONResult>' . htmlspecialchars((string) $json) . '</GetQueryJSONResult></GetQueryJSONResponse>');
            },
        ]);
        $this->connect($app, 'aras', ['username' => 'ARASUSER', 'password' => 'p<&>w', 'customer_code' => '1234', 'test_mode' => '1']);
        $sh = $app->container->get('shipments');
        $id = $this->order($app);
        $this->assertSame(null, $sh->create($id, 'aras'));
        $c = $this->find('SetOrder');
        $this->assertContains('customerservicestest.araskargo.com.tr/arascargoservice/arascargoservice.asmx', $c['u']);
        $this->assertSame('"http://tempuri.org/SetOrder"', $c['h']['SOAPAction']);
        $this->assertContains('<tem:Password>p&lt;&amp;&gt;w</tem:Password>', $c['b'], 'şifre XML için kaçırılır');
        $this->assertContains('<tem:ReceiverCityName>İSTANBUL</tem:ReceiverCityName>', $c['b']);
        $this->assertContains('<tem:ReceiverTownName>KADIKÖY</tem:ReceiverTownName>', $c['b']);
        $this->assertContains('<tem:ReceiverPhone1>5321112233</tem:ReceiverPhone1>', $c['b']);
        $this->assertContains('<tem:Weight>1</tem:Weight>', $c['b'], '2 × 0,4 kg, en az 1 kg');
        $this->assertContains('<tem:VolumetricWeight>4</tem:VolumetricWeight>', $c['b'], '2 × 2 desi');
        $o = $app->container->get('orders')->find($id);
        $key = preg_replace('/[^A-Za-z0-9]/', '', $o['number']);
        $this->assertSame('shipped', $o['status']);
        $this->assertSame($key, $o['tracking_number']);
        $shipment = $app->db()->first('SELECT * FROM shipments WHERE order_id = ?', [$id]);
        $this->assertTrue(str_starts_with($shipment['label_url'], 'file:') && str_ends_with($shipment['label_url'], '.zpl'));
        $r = $this->request('GET', '/yonetim/kargo/etiket/' . $shipment['id']);
        $this->assertSame(200, $r->status);
        $this->assertContains('^XA', $r->body);
        $this->assertContains('Etiket (ZPL', $this->request('GET', '/yonetim/siparisler/' . $id)->body);
        // yazdırılabilir etiket: barkod + alıcı
        $p = $this->request('GET', '/yonetim/kargo/etiket/' . $shipment['id'] . '?bicim=yazdir');
        $this->assertContains('<svg', $p->body);
        $this->assertContains('Ayşe Yılmaz', $p->body);

        // takip: Aras'ın takip numarası siparişe yazılır, teslimde sipariş kapanır
        $sh->trackDue();
        $this->assertSame('1234567890123', $app->container->get('orders')->find($id)['tracking_number']);
        $this->assertSame('in_transit', $app->db()->value('SELECT status FROM shipments WHERE order_id = ?', [$id]));
        $q = $this->find('GetQueryJSON');
        $this->assertContains('ArasCargoIntegrationService.svc', $q['u']);
        $this->assertContains('&lt;IntegrationCode&gt;' . $key . '&lt;/IntegrationCode&gt;', $q['b']);
        $delivered = true;
        $app->db()->query('UPDATE shipments SET last_checked_at = NULL');
        $sh->trackDue();
        $this->assertSame('delivered', $app->container->get('orders')->find($id)['status']);
    }

    public function testArasErrorIsShownAndShipmentFails(): void
    {
        $app = $this->app(['SetOrder' => self::soap('<SetOrderResponse><SetOrderResult><OrderResultInfo><ResultCode>936</ResultCode><ResultMessage>Kullanıcı adı veya şifre hatalı</ResultMessage></OrderResultInfo></SetOrderResult></SetOrderResponse>')]);
        $this->connect($app, 'aras', ['username' => 'U', 'password' => 'P']);
        $id = $this->order($app);
        $this->assertSame('Aras Kargo: Kullanıcı adı veya şifre hatalı', $app->container->get('shipments')->create($id, 'aras'));
        $this->assertSame('', $app->container->get('orders')->find($id)['tracking_number']);
        $this->assertContains('customerws.araskargo.com.tr', $this->find('SetOrder')['u'], 'test ortamı kapalıyken canlı adres');
        // eksik adres firmaya gitmeden durur
        $id2 = $this->order($app, ['address' => '']);
        $this->assertContains('adresi', (string) $app->container->get('shipments')->create($id2, 'aras'));
    }

    public function testYurticiCreatesShipmentAndPicksUpDocIdOnTracking(): void
    {
        $status = 'NOP';
        $app = $this->app([
            'createShipment' => self::soap('<ns2:createShipmentResponse xmlns:ns2="http://yurticikargo.com.tr/ShippingOrderDispatcherServices"><ShippingOrderResultVO><outFlag>0</outFlag><outResult>Başarılı</outResult><count>1</count>'
                . '<shippingOrderDetailVO><cargoKey>K1</cargoKey><errCode>0</errCode><invoiceKey>K1</invoiceKey></shippingOrderDetailVO></ShippingOrderResultVO></ns2:createShipmentResponse>'),
            'queryShipment' => function () use (&$status) {
                return self::soap('<ns2:queryShipmentResponse xmlns:ns2="http://yurticikargo.com.tr/ShippingOrderDispatcherServices"><ShippingDeliveryVO><outFlag>0</outFlag><count>1</count>'
                    . '<shippingDeliveryDetailVO><cargoKey>K1</cargoKey><operationCode>' . ['NOP' => 0, 'IND' => 1, 'DLV' => 5][$status] . '</operationCode><operationMessage>' . ($status === 'DLV' ? 'Kargo teslim edilmiştir' : 'Kargo yolda') . '</operationMessage>'
                    . '<operationStatus>' . $status . '</operationStatus><shippingDeliveryItemDetailVO><docId>' . ($status === 'NOP' ? '' : '207912345678') . '</docId>'
                    . '<cargoEventExplanation>Transfer merkezinde</cargoEventExplanation></shippingDeliveryItemDetailVO></shippingDeliveryDetailVO></ShippingDeliveryVO></ns2:queryShipmentResponse>');
            },
        ]);
        $this->connect($app, 'yurtici', ['username' => 'YKTEST', 'password' => 'YK', 'test_mode' => '1']);
        $sh = $app->container->get('shipments');
        $id = $this->order($app);
        $this->assertSame(null, $sh->create($id, 'yurtici'));
        $c = $this->find('createShipment');
        $this->assertSame('http://testwebservices.yurticikargo.com:9090/KOPSWebServices/ShippingOrderDispatcherServices', $c['u']);
        $this->assertContains('<wsUserName>YKTEST</wsUserName>', $c['b']);
        $this->assertContains('<cityName>İSTANBUL</cityName><townName>KADIKÖY</townName>', $c['b']);
        $this->assertContains('<desi>4</desi><kg>1</kg>', $c['b']);
        $o = $app->container->get('orders')->find($id);
        $this->assertSame('K1', $o['tracking_number']);
        // şube işlem yapmadan (NOP) durum değişmez; işlem görünce gönderi kodu siparişe yazılır
        $sh->trackDue();
        $this->assertSame('created', $app->db()->value('SELECT status FROM shipments WHERE order_id = ?', [$id]));
        $status = 'IND';
        $app->db()->query('UPDATE shipments SET last_checked_at = NULL');
        $sh->trackDue();
        $this->assertSame('207912345678', $app->container->get('orders')->find($id)['tracking_number']);
        $this->assertContains('<keyType>0</keyType>', $this->find('queryShipment')['b']);
        $this->assertContains('<keys>K1</keys>', $this->find('queryShipment')['b'], 'takip kargo anahtarıyla sorgulanır');
        $status = 'DLV';
        $app->db()->query('UPDATE shipments SET last_checked_at = NULL');
        $sh->trackDue();
        $this->assertSame('delivered', $app->container->get('orders')->find($id)['status']);
        // etiket dosyası yok: barkodlu etiket yazdırılır
        $sid = (int) $app->db()->value('SELECT id FROM shipments WHERE order_id = ?', [$id]);
        $this->assertContains('<svg', $this->request('GET', '/yonetim/kargo/etiket/' . $sid)->body);
    }

    public function testYurticiErrorMessage(): void
    {
        $app = $this->app(['createShipment' => self::soap('<createShipmentResponse><ShippingOrderResultVO><outFlag>1</outFlag><outResult>Hata</outResult>'
            . '<shippingOrderDetailVO><errCode>60017</errCode><errMessage>Alıcı ilçe bilgisi hatalı</errMessage></shippingOrderDetailVO></ShippingOrderResultVO></createShipmentResponse>')]);
        $this->connect($app, 'yurtici', ['username' => 'U', 'password' => 'P']);
        $this->assertSame('Yurtiçi Kargo: Alıcı ilçe bilgisi hatalı', $app->container->get('shipments')->create($this->order($app), 'yurtici'));
        $this->assertContains('https://ws.yurticikargo.com/KOPSWebServices', $this->find('createShipment')['u']);
    }

    public function testMngTokenCreateOrderBarcodeAndStatus(): void
    {
        $code = 2;
        $app = $this->app([
            'POST /mngapi/api/token' => ['status' => 200, 'body' => json_encode(['jwt' => 'JWT1', 'refreshToken' => 'R', 'jwtExpireDate' => '01.01.2030 10:00:00'])],
            'GET /cbsinfoapi/getcities' => ['status' => 200, 'body' => json_encode([['code' => '34', 'name' => 'İSTANBUL'], ['code' => '16', 'name' => 'BURSA']])],
            'GET /cbsinfoapi/getdistricts/34' => ['status' => 200, 'body' => json_encode([['code' => '1421', 'name' => 'KADIKÖY'], ['code' => '1183', 'name' => 'BEŞİKTAŞ']])],
            'POST /standardcmdapi/createOrder' => ['status' => 200, 'body' => json_encode([['orderInvoiceId' => '99', 'orderInvoiceDetailId' => '1', 'shipperBranchCode' => '16']])],
            'POST /barcodecmdapi/createbarcode' => ['status' => 200, 'body' => json_encode([['referenceId' => 'R', 'invoiceId' => '555', 'shipmentId' => '6012345678901',
                'barcodes' => [['pieceNumber' => 1, 'value' => '^XA^FDMNG^FS^XZ']]]])],
            'GET /standardqueryapi/getshipmentstatus/' => function () use (&$code) {
                return ['status' => 200, 'body' => json_encode([['shipmentStatusCode' => $code, 'shipmentStatus' => $code === 5 ? 'Teslim_Edildi' : 'Transfer_Aşamasında']])];
            },
        ]);
        $this->connect($app, 'mng', ['client_id' => 'CID', 'client_secret' => 'CS', 'customer_number' => '123456', 'password' => 'pw', 'test_mode' => '1']);
        $sh = $app->container->get('shipments');
        $id = $this->order($app);
        $this->assertSame(null, $sh->create($id, 'mng'));
        $t = $this->find('/mngapi/api/token');
        $this->assertSame('https://testapi.mngkargo.com.tr/mngapi/api/token', $t['u']);
        $this->assertSame('CID', $t['h']['X-IBM-Client-Id']);
        $this->assertSame(['customerNumber' => '123456', 'password' => 'pw', 'identityType' => 1], json_decode($t['b'], true));
        $c = $this->find('createOrder');
        $this->assertSame('Bearer JWT1', $c['h']['Authorization']);
        $body = json_decode($c['b'], true);
        $this->assertSame(34, $body['recipient']['cityCode']);
        $this->assertSame(1421, $body['recipient']['districtCode']);
        $this->assertSame('5321112233', $body['recipient']['mobilePhoneNumber']);
        $this->assertSame(4, $body['orderPieceList'][0]['desi']);
        $o = $app->container->get('orders')->find($id);
        $this->assertSame('6012345678901', $o['tracking_number']);
        $shipment = $app->db()->first('SELECT * FROM shipments WHERE order_id = ?', [$id]);
        $this->assertSame(preg_replace('/[^A-Za-z0-9]/', '', $o['number']), $shipment['reference']);
        $this->assertContains('^FDMNG', $this->request('GET', '/yonetim/kargo/etiket/' . $shipment['id'])->body);
        // token önbellekte: ikinci gönderide yeniden giriş yapılmaz
        $before = count(array_filter($this->calls, fn($x) => str_contains($x['u'], '/token')));
        $this->assertSame(null, $sh->create($this->order($app), 'mng'));
        $this->assertSame($before, count(array_filter($this->calls, fn($x) => str_contains($x['u'], '/token'))));
        // takip
        $sh->trackDue();
        $this->assertSame('in_transit', $app->db()->value('SELECT status FROM shipments WHERE order_id = ?', [$id]), (string) $app->db()->value('SELECT error FROM shipments WHERE order_id = ?', [$id]));
        $this->find('/getshipmentstatus/' . $shipment['reference']);
        $code = 5;
        $app->db()->query('UPDATE shipments SET last_checked_at = NULL');
        $sh->trackDue();
        $this->assertSame('delivered', $app->container->get('orders')->find($id)['status']);
        $this->assertSame('Teslim Edildi', $app->db()->value('SELECT last_event FROM shipments WHERE order_id = ?', [$id]));
    }

    public function testMngWrongCredentials(): void
    {
        $app = $this->app(['POST /mngapi/api/token' => ['status' => 401, 'body' => json_encode(['error' => ['Code' => '401', 'Message' => 'Müşteri numarası veya şifre hatalı']])]]);
        $this->connect($app, 'mng', ['client_id' => 'C', 'client_secret' => 'S', 'customer_number' => '1', 'password' => 'x']);
        $r = $app->container->get('shipments')->provider('mng')->test($app, $app->container->get('shipments')->config('mng'));
        $this->assertFalse($r['ok']);
        $this->assertContains('hatalı', $r['message']);
        $this->assertContains('https://api.mngkargo.com.tr', $this->find('/token')['u']);
    }

    public function testDhlExpressDomesticAndInternationalShipmentAndTracking(): void
    {
        $delivered = false;
        $app = $this->app([
            'POST /shipments' => ['status' => 201, 'body' => json_encode(['shipmentTrackingNumber' => '1234567890', 'packages' => [['referenceNumber' => 1, 'trackingNumber' => 'JD014600006281230704']],
                'documents' => [['imageFormat' => 'PDF', 'content' => base64_encode('%PDF-1.4 etiket'), 'typeCode' => 'label']]])],
            'GET /shipments/1234567890/tracking' => function () use (&$delivered) {
                $ev = [['date' => '2026-12-23', 'time' => '09:00:00', 'typeCode' => 'PU', 'description' => 'Shipment picked up']];
                if ($delivered) {
                    $ev[] = ['date' => '2026-12-24', 'time' => '14:30:00', 'typeCode' => 'OK', 'description' => 'Delivered'];
                }
                return ['status' => 200, 'body' => json_encode(['shipments' => [['shipmentTrackingNumber' => '1234567890', 'status' => 'Success', 'events' => $ev]]])];
            },
            'GET /address-validate' => ['status' => 200, 'body' => json_encode(['address' => [['countryCode' => 'TR']]])],
        ]);
        $this->connect($app, 'dhl', ['api_key' => 'KEY', 'api_secret' => 'SEC', 'account_number' => '950000002', 'sender_postcode' => '16050', 'test_mode' => '1']);
        $sh = $app->container->get('shipments');
        $this->assertTrue($sh->provider('dhl')->test($app, $sh->config('dhl'))['ok']);
        $id = $this->order($app);
        $this->assertSame(null, $sh->create($id, 'dhl'));
        $c = $this->find('/mydhlapi/test/shipments');
        $this->assertSame('Basic ' . base64_encode('KEY:SEC'), $c['h']['Authorization']);
        $b = json_decode($c['b'], true);
        $this->assertSame('N', $b['productCode'], 'yurt içi: Domestic Express');
        $this->assertSame('950000002', $b['accounts'][0]['number']);
        $this->assertFalse($b['content']['isCustomsDeclarable']);
        $this->assertSame('TR', $b['customerDetails']['receiverDetails']['postalAddress']['countryCode']);
        $this->assertSame('16050', $b['customerDetails']['shipperDetails']['postalAddress']['postalCode']);
        $this->assertSame(1.0, (float) $b['content']['packages'][0]['weight']);
        $this->assertTrue(str_ends_with($b['plannedShippingDateAndTime'], 'GMT+03:00'));
        $this->assertSame('1234567890', $app->container->get('orders')->find($id)['tracking_number']);
        $sid = (int) $app->db()->value('SELECT id FROM shipments WHERE order_id = ?', [$id]);
        $lab = $this->request('GET', '/yonetim/kargo/etiket/' . $sid);
        $this->assertSame('application/pdf', $lab->headers['Content-Type']);
        $this->assertContains('%PDF', $lab->body);
        $sh->trackDue();
        $this->assertSame('in_transit', $app->db()->value('SELECT status FROM shipments WHERE order_id = ?', [$id]));
        $delivered = true;
        $app->db()->query('UPDATE shipments SET last_checked_at = NULL');
        $sh->trackDue();
        $this->assertSame('delivered', $app->container->get('orders')->find($id)['status']);

        // yurt dışı: ürün P, gümrük satırları
        $id2 = $this->order($app, ['country' => 'DE', 'city' => 'Berlin', 'district' => '', 'postcode' => '10115', 'address' => 'Invalidenstr. 10']);
        $this->assertSame(null, $sh->create($id2, 'dhl'));
        $b = json_decode($this->find('/mydhlapi/test/shipments')['b'], true);
        $this->assertSame('P', $b['productCode']);
        $this->assertTrue($b['content']['isCustomsDeclarable']);
        $this->assertSame(2, $b['content']['exportDeclaration']['lineItems'][0]['quantity']['value']);
        $this->assertSame('DE', $b['customerDetails']['receiverDetails']['postalAddress']['countryCode']);
        // yurt dışında posta kodu zorunlu
        $this->assertContains('posta kodu', (string) $sh->create($this->order($app, ['country' => 'DE', 'postcode' => '']), 'dhl'));
    }

    public function testPanelShowsNewFieldsAndConnectionTest(): void
    {
        $app = $this->app(['GetQueryJSON' => self::soap('<GetQueryJSONResponse><GetQueryJSONResult>{"QueryResult":{"Cargo":[]}}</GetQueryJSONResult></GetQueryJSONResponse>')]);
        $page = $this->request('GET', '/yonetim/kargo');
        foreach (['Takip servisi kullanıcı adı', 'Gönderici posta kodu', 'Servis adresi', 'API Client Secret'] as $t) {
            $this->assertContains($t, $page->body);
        }
        $this->request('POST', '/yonetim/kargo/firma/aras', ['f_username' => 'U', 'f_password' => 'P', 'f_test_mode' => '1', 'active' => '1']);
        $r = $this->request('POST', '/yonetim/kargo/firma/aras/dene');
        $this->assertSame(302, $r->status);
        $this->assertContains('Takip servisine bağlanıldı', $this->request('GET', '/yonetim/kargo')->body);
    }
}
