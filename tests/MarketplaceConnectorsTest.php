<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Http\Client;
use Sp\Modules\Marketplace\Connectors\Base;
use Sp\Modules\Marketplace\Connectors\Temu;

/**
 * Trendyol dışındaki pazaryeri bağlantıları: istekler belgedeki biçimde mi, yanıtlar ortak biçime doğru mu çevriliyor?
 * Pazaryerlerinin yanıtları belgelerdeki örneklerden alındı; canlı hesapla deneme ayrıca yapılmalı.
 */
final class MarketplaceConnectorsTest extends TestCase
{
    /** @var list<array{m: string, u: string, h: array, b: string}> */
    private array $calls = [];

    private function app(array $routes): \Sp\Core\App
    {
        Base::$noSleep = true;
        $this->calls = [];
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'profit', 'importer', 'marketplace']);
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
        $app->container->get('catalog')->save(['name' => 'Roborock S7 Yan Fırça', 'sku' => 'RB-S7-F', 'barcode' => '8690000000017', 'price' => 1000, 'cost' => 300,
            'stock' => 10, 'vat_rate' => 20]);
        return $app;
    }

    private function connect(\Sp\Core\App $app, string $code, array $config): void
    {
        $s = $app->settings();
        $c = $app->container->get('marketplaces')->connector($code);
        foreach ($c->fields() as $f) {
            if (array_key_exists($f['key'], $config)) {
                $f['type'] === 'secret' ? $s->setSecret("mp.$code." . $f['key'], (string) $config[$f['key']]) : $s->set("mp.$code." . $f['key'], (string) $config[$f['key']]);
            }
        }
        $s->set("mp.$code.active", '1');
        $s->set("mp.$code.rounding", 'none');
        $app->container->get('marketplaces')->link($code);
    }

    private function find(string $needle): array
    {
        foreach (array_reverse($this->calls) as $c) {
            if (str_contains($c['u'], $needle)) {
                return $c;
            }
        }
        throw new \RuntimeException("İstek yok: $needle");
    }

    private function json(string $needle): array
    {
        return (array) json_decode($this->find($needle)['b'], true);
    }

    public function testPanelListsEveryMarketplaceAsWrittenNotPending(): void
    {
        $app = $this->app([]);
        $page = $this->request('GET', '/yonetim/pazaryeri');
        $this->assertSame(200, $page->status);
        foreach (['Trendyol', 'Hepsiburada', 'N11', 'Amazon Türkiye', 'Amazon Avrupa', 'Amazon Amerika', 'Çiçeksepeti', 'Pazarama', 'PttAVM', 'İdefix', 'Temu', 'Ozon'] as $n) {
            $this->assertContains($n, $page->body);
        }
        $this->assertNotContains('Teknik belge bekleniyor', $page->body);
        foreach ($app->container->get('marketplaces')->connectors() as $code => $c) {
            $this->assertSame('untested', $c->status(), $code);
            $this->assertSame(200, $this->request('GET', '/yonetim/pazaryeri/' . $code)->status, $code);
            $this->assertFalse($c->test([])['ok'], $code . ' boş bilgiyle bağlanmamalı');
        }
        // eşleştirme seçimi panelde kaydedilir
        $this->request('POST', '/yonetim/pazaryeri/n11', ['f_app_key' => 'K', 'f_app_secret' => 'S', 'f_match' => 'barcode', 'markup_percent' => '0', 'markup_fixed' => '0',
            'rounding' => 'none', 'stock_buffer' => '0', 'commission' => '12']);
        $this->assertSame('barcode', $app->container->get('marketplaces')->config('n11')['match']);
        $this->assertContains('<option value="barcode" selected', $this->request('GET', '/yonetim/pazaryeri/n11')->body);
    }

    public function testHepsiburadaSkuMapPriceStockAndOrders(): void
    {
        $app = $this->app([
            'listings/merchantid/M-1?offset=0&limit=1000' => ['status' => 200, 'body' => json_encode(['totalCount' => 1, 'listings' => [['merchantSku' => 'RB-S7-F', 'hepsiburadaSku' => 'HBV000001']]])],
            'POST /price-uploads' => ['status' => 200, 'body' => '{"id":"p-1"}'],
            'POST /stock-uploads' => ['status' => 200, 'body' => '{"id":"s-1"}'],
            'oms-external.hepsiburada.com/orders/merchantid/M-1?' => ['status' => 200, 'body' => json_encode(['totalCount' => 1, 'items' => [[
                'id' => 'L1', 'orderNumber' => '4001234', 'orderDate' => '2026-12-22T10:00:00', 'merchantSku' => 'RB-S7-F', 'quantity' => 2,
                'totalPrice' => ['currency' => 'TRY', 'amount' => 2300], 'unitPrice' => ['amount' => 1150], 'vatRate' => 20, 'customerName' => 'Ayşe Kaya',
                'shippingAddress' => ['name' => 'Ayşe Kaya', 'address' => 'Moda Cad. 5', 'town' => 'Kadıköy', 'city' => 'İstanbul', 'phoneNumber' => '05551112233', 'email' => 'a@hb.example'],
                'cargoCompany' => 'HepsiJET']]])],
        ]);
        $this->connect($app, 'hepsiburada', ['merchant_id' => 'M-1', 'password' => 'KEY', 'username' => 'supurgeci_dev', 'match' => 'sku']);
        $mp = $app->container->get('marketplaces');
        $app->settings()->set('mp.hepsiburada.markup_percent', '15');
        $this->assertSame(1, $mp->sync('hepsiburada')['sent']);
        $c = $this->find('/price-uploads');
        $this->assertSame('Basic ' . base64_encode('M-1:KEY'), $c['h']['Authorization']);
        $this->assertSame('supurgeci_dev', $c['h']['User-Agent']);
        $this->assertContains('https://listing-external.hepsiburada.com/listings/merchantid/M-1/price-uploads', $c['u']);
        $this->assertSame([['hepsiburadaSku' => 'HBV000001', 'merchantSku' => 'RB-S7-F', 'price' => 1150.0]], json_decode($c['b'], true));
        $this->assertSame([['hepsiburadaSku' => 'HBV000001', 'merchantSku' => 'RB-S7-F', 'availableStock' => 10]], $this->json('/stock-uploads'));

        $this->assertSame(1, $mp->importOrders('hepsiburada')['created']);
        $o = $app->db()->first("SELECT * FROM orders WHERE channel = 'hepsiburada'");
        $this->assertSame('HE4001234', $o['number']);
        $this->assertSame(2300.0, (float) $o['grand_total']);
        $this->assertSame(8, (int) $app->db()->value("SELECT stock FROM products WHERE sku = 'RB-S7-F'"), 'stok kodundan eşleşti');
        $this->assertContains('Kadıköy', (string) $o['shipping_address']);
    }

    public function testHepsiburadaUnknownSkuIsReportedPerProduct(): void
    {
        $app = $this->app(['listings/merchantid/M-1?offset=0&limit=1000' => ['status' => 200, 'body' => '{"totalCount":0,"listings":[]}']]);
        $this->connect($app, 'hepsiburada', ['merchant_id' => 'M-1', 'password' => 'KEY', 'username' => 'u']);
        $res = $app->container->get('marketplaces')->sync('hepsiburada');
        $this->assertSame(1, $res['errors']);
        $this->assertContains('RB-S7-F', (string) $app->db()->value("SELECT error FROM mp_listings WHERE channel = 'hepsiburada'"));
    }

    public function testN11PriceStockTaskAndShipmentPackages(): void
    {
        $app = $this->app([
            'POST /ms/product/tasks/price-stock-update' => ['status' => 200, 'body' => '{"id":1092,"type":"SKU_UPDATE","status":"IN_QUEUE","reasons":["1 sku işlenmeye alındı."]}'],
            '/rest/delivery/v1/shipmentPackages' => ['status' => 200, 'body' => json_encode(['totalPages' => 1, 'content' => [[
                'id' => 77001, 'orderNumber' => '205566778899', 'shipmentPackageStatus' => 'Created', 'totalAmount' => 999.9, 'customerEmail' => 'x@n11.example',
                'customerfullName' => 'Mehmet Demir', 'packageHistories' => [['createdDate' => (time() - 600) * 1000, 'status' => 'Created']],
                'shippingAddress' => ['fullName' => 'Mehmet Demir', 'gsm' => '05320000000', 'city' => 'Ankara', 'district' => 'Çankaya', 'neighborhood' => 'Kızılay', 'address' => 'Atatürk Blv 1'],
                'billingAddress' => ['fullName' => 'Mehmet Demir', 'city' => 'Ankara', 'district' => 'Çankaya', 'address' => 'Atatürk Blv 1', 'taxId' => '1234567890', 'taxHouse' => 'Kavaklıdere'],
                'lines' => [['barcode' => '8690000000017', 'stockCode' => 'RB-S7-F', 'productName' => 'Yan Fırça', 'quantity' => 1, 'price' => 999.9, 'vatRate' => 20]],
                'cargoProviderName' => 'Yurtiçi', 'cargoTrackingNumber' => 'YK1']]])],
        ]);
        $this->connect($app, 'n11', ['app_key' => 'AK', 'app_secret' => 'AS']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('n11')['sent']);
        $c = $this->find('price-stock-update');
        $this->assertSame('AK', $c['h']['appkey']);
        $this->assertSame('AS', $c['h']['appsecret']);
        $this->assertSame(['stockCode' => 'RB-S7-F', 'listPrice' => 1000.0, 'salePrice' => 1000.0, 'quantity' => 10, 'currencyType' => 'TL'],
            json_decode($c['b'], true)['payload']['skus'][0]);
        $this->assertSame(1, $mp->importOrders('n11')['created']);
        $o = $app->db()->first("SELECT * FROM orders WHERE channel = 'n11'");
        $this->assertSame('N1205566778899', $o['number']);
        $this->assertSame('corporate', json_decode((string) $o['billing_address'], true)['invoice_type']);
        $this->assertSame(9, (int) $app->db()->value("SELECT stock FROM products WHERE sku = 'RB-S7-F'"));
    }

    public function testCiceksepetiPriceStockAndOrders(): void
    {
        $app = $this->app([
            'PUT /Products/price-and-stock' => ['status' => 200, 'body' => '{"batchId":"b-77"}'],
            'POST /Order/GetOrders' => ['status' => 200, 'body' => json_encode(['orderListCount' => 2, 'supplierOrderListWithBranch' => [
                ['orderId' => 9100, 'orderItemId' => 1, 'orderCreateDate' => '2026-12-22T09:00:00', 'orderProductStatus' => 'Yeni', 'productName' => 'Yan Fırça',
                    'code' => 'RB-S7-F', 'quantity' => 1, 'itemPrice' => 1000, 'totalPrice' => 1000, 'receiverName' => 'Zeynep', 'receiverAddress' => 'Bağdat Cad.',
                    'receiverCity' => 'İstanbul', 'receiverDistrict' => 'Maltepe', 'receiverPhone' => '0555', 'cargoCompany' => 'Aras'],
                ['orderId' => 9100, 'orderItemId' => 2, 'orderProductStatus' => 'İptal', 'code' => 'X', 'quantity' => 1, 'itemPrice' => 50, 'totalPrice' => 50],
            ]])],
        ]);
        $this->connect($app, 'ciceksepeti', ['seller_id' => '123456', 'api_key' => 'CK', 'stage' => '1']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('ciceksepeti')['sent']);
        $c = $this->find('price-and-stock');
        $this->assertContains('https://sandbox-apis.ciceksepeti.com/api/v1/Products/price-and-stock', $c['u']);
        $this->assertSame('CK', $c['h']['x-api-key']);
        $this->assertSame('123456', $c['h']['User-Agent']);
        $this->assertSame(['stockCode' => 'RB-S7-F', 'stockQuantity' => 10, 'listPrice' => 1000.0, 'salesPrice' => 1000.0], json_decode($c['b'], true)['items'][0]);
        $this->assertSame(1, $mp->importOrders('ciceksepeti')['created']);
        $o = $app->db()->first("SELECT * FROM orders WHERE channel = 'ciceksepeti'");
        $this->assertSame(1000.0, (float) $o['grand_total'], 'iptal edilen kalem alınmaz');
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM order_items WHERE order_id = ?', [$o['id']]));
    }

    public function testPazaramaTokenPriceStockAndOrders(): void
    {
        $tokens = 0;
        $app = $this->app([
            'isortagimgiris.pazarama.com/connect/token' => function () use (&$tokens) {
                $tokens++;
                return ['status' => 200, 'body' => '{"access_token":"T-1","expires_in":3600}'];
            },
            'POST /product/updatePrice' => ['status' => 200, 'body' => '{"success":true,"data":{"success":[{"code":"8690000000017"}],"fail":[]}}'],
            'POST /product/updateStock' => ['status' => 200, 'body' => '{"success":true,"data":{"success":[],"fail":[]}}'],
            'POST /order/getOrdersForApi' => ['status' => 200, 'body' => json_encode(['success' => true, 'data' => [[
                'orderId' => 'f1c2', 'orderNumber' => 735071747, 'orderDate' => '2026-12-22T08:00:00', 'orderAmount' => 1000, 'customerName' => 'Can Yılmaz',
                'customerEmail' => 'c@pz.example', 'shipmentAddress' => ['nameSurname' => 'Can Yılmaz', 'cityName' => 'İzmir', 'districtName' => 'Bornova', 'addressDetail' => 'Kazımdirik',
                    'phoneNumber' => '0532'], 'billingAddress' => ['nameSurname' => 'Can Yılmaz', 'cityName' => 'İzmir', 'districtName' => 'Bornova'],
                'items' => [['orderItemStatus' => 3, 'quantity' => 1, 'salePrice' => 1000, 'totalPrice' => 1000,
                    'product' => ['name' => 'Yan Fırça', 'code' => '8690000000017', 'stockCode' => 'RB-S7-F', 'vatRate' => 20], 'cargo' => ['companyName' => 'Yurtiçi']]]]]])],
        ]);
        $this->connect($app, 'pazarama', ['client_id' => 'CID', 'client_secret' => 'SEC']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('pazarama')['sent']);
        $tok = $this->find('connect/token');
        $this->assertSame('Basic ' . base64_encode('CID:SEC'), $tok['h']['Authorization']);
        $this->assertContains('scope=merchantgatewayapi.fullaccess', $tok['b']);
        $this->assertSame('Bearer T-1', $this->find('/product/updatePrice')['h']['Authorization']);
        $this->assertSame(['code' => '8690000000017', 'listPrice' => 1000.0, 'salePrice' => 1000.0], $this->json('/product/updatePrice')['items'][0]);
        $this->assertSame(['code' => '8690000000017', 'stockCount' => 10], $this->json('/product/updateStock')['items'][0]);
        $this->assertSame(1, $mp->importOrders('pazarama')['created']);
        $this->assertSame(1, $tokens, 'jeton saklanır, her istekte yeniden alınmaz');
        $this->assertSame('PA735071747', $app->db()->value("SELECT number FROM orders WHERE channel = 'pazarama'"));
    }

    public function testIdefixInventoryUploadAndShipments(): void
    {
        $app = $this->app([
            'POST /pim/catalog/V9/inventory-upload' => ['status' => 200, 'body' => '{"items":[{"barcode":"8690000000017","status":"completed"}],"batchRequestId":"br-1"}'],
            '/oms/V9/list' => ['status' => 200, 'body' => json_encode(['pageCount' => 1, 'items' => [[
                'id' => 555, 'orderNumber' => 'IDX-1', 'status' => 'shipment_ready', 'orderDate' => '2026-12-22 10:00:00', 'discountedTotalPrice' => 2000,
                'customerContactName' => 'Ece', 'customerContactMail' => 'e@idx.example',
                'shippingAddress' => ['fullName' => 'Ece Ak', 'city' => 'Bursa', 'county' => 'Nilüfer', 'fullAddress' => 'Görükle', 'phone' => '0533'],
                'invoiceAddress' => ['fullName' => 'Ece Ak', 'city' => 'Bursa', 'county' => 'Nilüfer', 'fullAddress' => 'Görükle'],
                'items' => [['barcode' => '8690000000017', 'merchantSku' => 'RB-S7-F', 'productName' => 'Yan Fırça', 'price' => 1000, 'vatRate' => 20, 'itemStatus' => 'shipment_ready'],
                    ['barcode' => '8690000000017', 'merchantSku' => 'RB-S7-F', 'productName' => 'Yan Fırça', 'price' => 1000, 'vatRate' => 20, 'itemStatus' => 'shipment_ready']]]]])],
        ]);
        $this->connect($app, 'idefix', ['vendor_id' => 'V9', 'api_key' => 'K', 'api_secret' => 'S']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('idefix')['sent']);
        $c = $this->find('inventory-upload');
        $this->assertSame(base64_encode('K:S'), $c['h']['X-API-KEY']);
        $this->assertSame(['barcode' => '8690000000017', 'price' => 1000.0, 'comparePrice' => 0, 'inventoryQuantity' => 10], json_decode($c['b'], true)['items'][0]);
        $this->assertSame(1, $mp->importOrders('idefix')['created']);
        $this->assertSame(2, (int) $app->db()->value("SELECT qty FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.channel = 'idefix'"), 'aynı barkodlu kalemler toplanır');
        $this->assertSame(8, (int) $app->db()->value("SELECT stock FROM products WHERE sku = 'RB-S7-F'"));
    }

    public function testPttavmSoapEnvelopeAndOrders(): void
    {
        $orderXml = '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><SiparisKontrolListesiV2Response xmlns="http://tempuri.org/">'
            . '<SiparisKontrolListesiV2Result xmlns:a="http://schemas.datacontract.org/2004/07/ePttAVMService" xmlns:i="http://www.w3.org/2001/XMLSchema-instance">'
            . '<a:TedarikciSiparisKontrolV2><a:FaturaAdresi>Fatura sok.</a:FaturaAdresi><a:FaturaIlce>Merkez</a:FaturaIlce><a:FaturaIli>Sivas</a:FaturaIli>'
            . '<a:IslemTarihi>2026-12-22T11:00:00</a:IslemTarihi><a:KargoBarkod>2710243114843</a:KargoBarkod><a:MusteriAdi>Ali</a:MusteriAdi><a:MusteriSoyadi>Kurt</a:MusteriSoyadi>'
            . '<a:SiparisAdresi>Teslim sok.</a:SiparisAdresi><a:SiparisIlce>Merkez</a:SiparisIlce><a:SiparisIli>Sivas</a:SiparisIli><a:SiparisNo>PTT-A1712HP2E-071024</a:SiparisNo>'
            . '<a:SiparisUrunler><a:SiparisUrun><a:KdvDahilToplamTutar>1000</a:KdvDahilToplamTutar><a:KdvOrani>20</a:KdvOrani><a:SiparisDurumu>yeni</a:SiparisDurumu>'
            . '<a:ToplamIslemAdedi>1</a:ToplamIslemAdedi><a:Urun>Yan Fırça</a:Urun><a:UrunBarkod>8690000000017</a:UrunBarkod><a:VariantBarkod>8690000000017</a:VariantBarkod></a:SiparisUrun>'
            . '</a:SiparisUrunler><a:TelefonNo>123</a:TelefonNo></a:TedarikciSiparisKontrolV2></SiparisKontrolListesiV2Result></SiparisKontrolListesiV2Response></s:Body></s:Envelope>';
        $app = $this->app([
            'UpdateProductsStockPrice' => ['status' => 200, 'body' => '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><UpdateProductsStockPriceResponse xmlns="http://tempuri.org/">'
                . '<UpdateProductsStockPriceResult xmlns:a="x"><a:Message>sıraya alındı</a:Message><a:Success>true</a:Success><a:TrackingId>6722b5</a:TrackingId></UpdateProductsStockPriceResult>'
                . '</UpdateProductsStockPriceResponse></s:Body></s:Envelope>'],
            'SiparisKontrolListesiV2' => ['status' => 200, 'body' => $orderXml],
        ]);
        $this->connect($app, 'pttavm', ['username' => 'ptt<user>', 'password' => 'p&w']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('pttavm')['sent']);
        $c = $this->find('ws.pttavm.com');
        $this->assertSame('"http://tempuri.org/IService/UpdateProductsStockPrice"', $c['h']['SOAPAction']);
        $this->assertContains('<wsse:Username>ptt&lt;user&gt;</wsse:Username>', $c['b']);
        $this->assertContains('p&amp;w</wsse:Password>', $c['b']);
        $this->assertContains('<ept:Barcode>8690000000017</ept:Barcode><ept:Discount>0</ept:Discount><ept:PriceWithVAT>0</ept:PriceWithVAT><ept:PriceWithoutVAT>833.33</ept:PriceWithoutVAT>'
            . '<ept:Quantity>10</ept:Quantity><ept:VATRate>20</ept:VATRate>', $c['b']);
        $this->assertTrue(simplexml_load_string($c['b']) !== false, 'geçerli XML');
        $this->assertSame(1, $mp->importOrders('pttavm')['created']);
        $o = $app->db()->first("SELECT * FROM orders WHERE channel = 'pttavm'");
        $this->assertSame('Ali Kurt', $o['customer_name']);
        $this->assertSame('2710243114843', $o['tracking_number']);
        $this->assertSame(9, (int) $app->db()->value("SELECT stock FROM products WHERE sku = 'RB-S7-F'"));
    }

    public function testAmazonEuropeFeedPerCountryWithCurrencyAndOrders(): void
    {
        $app = $this->app([
            'api.amazon.com/auth/o2/token' => ['status' => 200, 'body' => '{"access_token":"Atza|X","expires_in":3600}'],
            'POST /feeds/2021-06-30/documents' => ['status' => 201, 'body' => '{"feedDocumentId":"doc-1","url":"https://tortuga-prod-eu.s3.example/upload"}'],
            'PUT tortuga-prod-eu' => ['status' => 200, 'body' => ''],
            'POST /feeds/2021-06-30/feeds' => ['status' => 202, 'body' => '{"feedId":"F1"}'],
            'restrictedDataToken' => ['status' => 200, 'body' => '{"restrictedDataToken":"RDT-1"}'],
            '/orderItems' => ['status' => 200, 'body' => '{"payload":{"OrderItems":[{"SellerSKU":"RB-S7-F","Title":"Side brush","QuantityOrdered":1,"ItemPrice":{"CurrencyCode":"EUR","Amount":"29.99"}}]}}'],
            '/orders/v0/orders?' => ['status' => 200, 'body' => json_encode(['payload' => ['Orders' => [
                ['AmazonOrderId' => '305-1111111-2222222', 'OrderStatus' => 'Unshipped', 'FulfillmentChannel' => 'MFN', 'MarketplaceId' => 'A1PA6795UKMFR9',
                    'PurchaseDate' => '2026-12-22T08:00:00Z', 'OrderTotal' => ['CurrencyCode' => 'EUR', 'Amount' => '29.99'],
                    'ShippingAddress' => ['Name' => 'Hans Müller', 'AddressLine1' => 'Hauptstr. 1', 'City' => 'Berlin', 'PostalCode' => '10115', 'CountryCode' => 'DE'],
                    'BuyerInfo' => ['BuyerEmail' => 'h@marketplace.amazon.de']],
                ['AmazonOrderId' => '305-FBA', 'OrderStatus' => 'Shipped', 'FulfillmentChannel' => 'AFN', 'MarketplaceId' => 'A1PA6795UKMFR9'],
            ]]])],
        ]);
        $this->connect($app, 'amazon_eu', ['seller_id' => 'A2SELLER', 'client_id' => 'amzn1.app', 'client_secret' => 'cs', 'refresh_token' => 'Atzr|R',
            'marketplaces' => 'DE, FR, US', 'fx' => 'EUR=40']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(['DE', 'FR'], $mp->connector('amazon_eu')->markets($mp->config('amazon_eu')), 'Avrupa kanalına ABD girmez');
        $this->assertSame(1, $mp->sync('amazon_eu')['sent']);
        $feeds = array_values(array_filter($this->calls, fn($c) => str_contains($c['u'], '/feeds/2021-06-30/feeds')));
        $this->assertSame(2, count($feeds), 'her ülke için ayrı feed');
        $this->assertSame('Atza|X', $feeds[0]['h']['x-amz-access-token']);
        $this->assertContains('https://sellingpartnerapi-eu.amazon.com', $feeds[0]['u']);
        $this->assertSame(['feedType' => 'JSON_LISTINGS_FEED', 'marketplaceIds' => ['A1PA6795UKMFR9'], 'inputFeedDocumentId' => 'doc-1'], json_decode($feeds[0]['b'], true));
        $feed = json_decode($this->find('tortuga-prod-eu')['b'], true);
        $this->assertSame('A2SELLER', $feed['header']['sellerId']);
        $msg = $feed['messages'][0];
        $this->assertSame('RB-S7-F', $msg['sku']);
        $this->assertSame(10, $msg['patches'][0]['value'][0]['quantity']);
        $this->assertSame(['marketplace_id' => 'A13V1IB3VIYZZH', 'currency' => 'EUR', 'our_price' => [['schedule' => [['value_with_tax' => 25.0]]]]], $msg['patches'][1]['value'][0],
            '1000 TL / 40 = 25 EUR');

        $this->assertSame(1, $mp->importOrders('amazon_eu')['created'], 'FBA siparişi alınmaz');
        $this->assertSame('RDT-1', $this->find('/orders/v0/orders?')['h']['x-amz-access-token']);
        $o = $app->db()->first("SELECT * FROM orders WHERE channel = 'amazon_eu'");
        $this->assertSame(1199.6, (float) $o['grand_total'], '29,99 EUR × 40');
        $this->assertContains('Berlin', (string) $o['shipping_address']);
        $this->assertSame(9, (int) $app->db()->value("SELECT stock FROM products WHERE sku = 'RB-S7-F'"));
    }

    public function testAmazonTurkeyUsesTryAndMissingRateIsClear(): void
    {
        $app = $this->app([
            'api.amazon.com/auth/o2/token' => ['status' => 200, 'body' => '{"access_token":"A","expires_in":3600}'],
            'POST /feeds/2021-06-30/documents' => ['status' => 201, 'body' => '{"feedDocumentId":"d","url":"https://s3.example/u"}'],
            'PUT s3.example' => ['status' => 200, 'body' => ''],
            'POST /feeds/2021-06-30/feeds' => ['status' => 202, 'body' => '{"feedId":"F"}'],
        ]);
        $this->connect($app, 'amazon', ['seller_id' => 'S', 'client_id' => 'c', 'client_secret' => 's', 'refresh_token' => 'r']);
        $this->connect($app, 'amazon_us', ['seller_id' => 'S', 'client_id' => 'c', 'client_secret' => 's', 'refresh_token' => 'r']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('amazon')['sent']);
        $msg = json_decode($this->find('s3.example')['b'], true)['messages'][0];
        $this->assertSame(['marketplace_id' => 'A33AVAJ2PDY3EV', 'currency' => 'TRY', 'our_price' => [['schedule' => [['value_with_tax' => 1000.0]]]]], $msg['patches'][1]['value'][0]);
        $res = $mp->sync('amazon_us');
        $this->assertSame(1, $res['errors']);
        $this->assertContains('USD kuru bulunamadı', (string) $app->db()->value("SELECT error FROM mp_listings WHERE channel = 'amazon_us'"));
    }

    public function testTemuSignatureMatchesOfficialExample(): void
    {
        // developer guide "Signature Method" örneği
        $params = ['access_token' => '2nifvmpyymvypwmcms5ct4uqqudrwgpmzbcnmkt1jzjkuaf3x56iixym', 'app_key' => 'f9d5cc9313893a20d5aa85c654e8f503', 'data_type' => 'JSON',
            'sendRequestList' => [['orderSendInfoList' => [['quantity' => 1, 'orderSn' => '211-21905473070712792', 'parentOrderSn' => 'PO-211-21905452099192792',
                'goodsId' => 601099548666279, 'skuId' => 17592352673534]], 'carrierId' => '699272611', 'trackingNumber' => '270324232756']],
            'sendType' => 0, 'timestamp' => 1711009072, 'type' => 'bg.logistics.shipment.confirm'];
        $this->assertSame('4CCF219942D4180C6DDA3CE36C1B838F', Temu::sign($params, 'c7e0a1a63542be4de3cb5488f9fba8149e8fc290'));
    }

    public function testTemuStockPriceAndOrders(): void
    {
        $skuList = ['success' => true, 'result' => ['total' => 1, 'skuList' => [['skuId' => 51481625557677, 'goodsId' => 603050097881935, 'skuSn' => 'RB-S7-F',
            'price' => '20.00', 'stock' => 3, 'goodsName' => 'Side brush', 'specName' => 'Black']]]];
        $app = $this->app([
            '"type":"bg.local.goods.sku.list.query"' => ['status' => 200, 'body' => json_encode($skuList)],
            '"type":"bg.local.goods.stock.edit"' => ['status' => 200, 'body' => '{"success":true,"result":{"operateResult":true}}'],
            '"type":"bg.local.goods.priceorder.change.sku.price"' => ['status' => 200, 'body' => '{"success":true,"result":{"successSkuList":[51481625557677]}}'],
            '"type":"bg.order.list.v2.get"' => ['status' => 200, 'body' => json_encode(['success' => true, 'result' => ['totalItemNum' => 1, 'pageItems' => [[
                'parentOrderMap' => ['parentOrderSn' => 'PO-211-1', 'parentOrderStatus' => 2, 'parentOrderTime' => time() - 300],
                'orderList' => [['orderSn' => '211-1', 'skuId' => 51481625557677, 'goodsName' => 'Side brush', 'quantity' => 2]]]]]])],
            '"type":"bg.order.shippinginfo.v2.get"' => ['status' => 200, 'body' => '{"success":true,"result":{"receiptName":"Marie Dupont","addressLine1":"1 rue","regionName3":"Paris"}}'],
        ]);
        $this->connect($app, 'temu', ['app_key' => 'ak', 'app_secret' => 'sec', 'access_token' => 'tok', 'region' => 'eu', 'currency' => 'EUR', 'fx' => 'EUR=40']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('temu')['sent']);
        $stock = $this->json('openapi-b-eu.temu.com/openapi/router');
        $calls = array_map(fn($c) => json_decode($c['b'], true), array_filter($this->calls, fn($c) => str_contains($c['u'], 'temu.com')));
        $edit = array_values(array_filter($calls, fn($c) => $c['type'] === 'bg.local.goods.stock.edit'))[0];
        $this->assertSame([['skuId' => 51481625557677, 'stockTarget' => 10]], $edit['skuStockTargetList']);
        $this->assertSame(603050097881935, $edit['goodsId']);
        $this->assertSame(Temu::sign($edit, 'sec'), $edit['sign']);
        $price = array_values(array_filter($calls, fn($c) => $c['type'] === 'bg.local.goods.priceorder.change.sku.price'))[0];
        $this->assertSame(['amount' => '25.00', 'currency' => 'EUR'], $price['changeSkuPriceDTOList'][0]['skuChangePriceBaseDTOList'][0]['newSupplierPrice']);
        $this->assertTrue(is_array($stock));

        $this->assertSame(1, $mp->importOrders('temu')['created']);
        $o = $app->db()->first("SELECT * FROM orders WHERE channel = 'temu'");
        $this->assertSame('Marie Dupont', $o['customer_name']);
        $this->assertSame(8, (int) $app->db()->value("SELECT stock FROM products WHERE sku = 'RB-S7-F'"));
    }

    public function testOzonPricesStocksAndPostings(): void
    {
        $app = $this->app([
            'POST /v1/product/import/prices' => ['status' => 200, 'body' => '{"result":[{"offer_id":"RB-S7-F","updated":true,"errors":[]}]}'],
            'POST /v2/products/stocks' => ['status' => 200, 'body' => '{"result":[{"offer_id":"RB-S7-F","updated":true,"errors":[]}]}'],
            'POST /v3/posting/fbs/list' => ['status' => 200, 'body' => json_encode(['result' => ['has_next' => false, 'postings' => [[
                'posting_number' => '05708065-0029-1', 'status' => 'awaiting_packaging', 'in_process_at' => '2026-12-22T07:00:00Z',
                'products' => [['offer_id' => 'RB-S7-F', 'name' => 'Щётка', 'quantity' => 1, 'price' => '2500.00', 'currency_code' => 'RUB']],
                'analytics_data' => ['city' => 'Москва', 'region' => 'Москва']]]]])],
        ]);
        $this->connect($app, 'ozon', ['client_id' => '836', 'api_key' => 'k', 'warehouse_id' => '22142605386000', 'currency' => 'RUB', 'fx' => 'RUB=0,40']);
        $mp = $app->container->get('marketplaces');
        $this->assertSame(1, $mp->sync('ozon')['sent']);
        $p = $this->find('/v1/product/import/prices');
        $this->assertSame('836', $p['h']['Client-Id']);
        $this->assertSame(['offer_id' => 'RB-S7-F', 'price' => '2500.00', 'old_price' => '0', 'currency_code' => 'RUB'], json_decode($p['b'], true)['prices'][0]);
        $this->assertSame(['offer_id' => 'RB-S7-F', 'stock' => 10, 'warehouse_id' => 22142605386000], $this->json('/v2/products/stocks')['stocks'][0]);
        $this->assertSame(1, $mp->importOrders('ozon')['created']);
        $this->assertSame(1000.0, (float) $app->db()->value("SELECT grand_total FROM orders WHERE channel = 'ozon'"), '2500 RUB × 0,40');
    }

    public function testPullProductsFromEveryNewMarketplace(): void
    {
        $app = $this->app([
            'api.n11.com/ms/product-query' => ['status' => 200, 'body' => json_encode(['totalPages' => 1, 'content' => [['stockCode' => 'N-1', 'barcode' => '8691111111111',
                'title' => 'Filtre', 'salePrice' => 199.9, 'listPrice' => 249.9, 'quantity' => 4, 'imageUrls' => ['https://n11.example/1.jpg'],
                'attributes' => [['attributeName' => 'Marka', 'attributeValue' => 'Roborock']], 'vatRate' => 20]]])],
            'merchantapi.idefix.com/pim/pool/V/list' => ['status' => 200, 'body' => json_encode(['products' => [['barcode' => '8692222222222', 'title' => 'Mop', 'price' => 99,
                'inventoryQuantity' => 2, 'vendorStockCode' => 'I-1', 'images' => [['url' => 'https://idx.example/1.jpg']]]]])],
        ]);
        $this->connect($app, 'n11', ['app_key' => 'a', 'app_secret' => 'b']);
        $this->connect($app, 'idefix', ['vendor_id' => 'V', 'api_key' => 'a', 'api_secret' => 'b']);
        $mp = $app->container->get('marketplaces');
        $f = tempnam(sys_get_temp_dir(), 'mp');
        $this->assertSame(1, $mp->dumpProducts('n11', $f));
        $row = json_decode(trim((string) file_get_contents($f)), true);
        $this->assertSame(['8691111111111', 'N-1', 'Filtre', '199.9', 'Roborock', ['https://n11.example/1.jpg']], [$row['barcode'], $row['sku'], $row['name'], $row['price'], $row['brand'], $row['images']]);
        $this->assertSame(1, $mp->dumpProducts('idefix', $f));
        $this->assertSame('8692222222222', json_decode(trim((string) file_get_contents($f)), true)['barcode']);
        @unlink($f);
        // Amazon Avrupa kanal kodu (alt çizgili) ürün aktarımında bozulmaz
        $this->request('POST', '/yonetim/pazaryeri/amazon_eu/urunleri-cek');
        $this->assertSame('amazon_eu', (string) $app->db()->value("SELECT url FROM import_sources WHERE type = 'marketplace'"));
    }
}
