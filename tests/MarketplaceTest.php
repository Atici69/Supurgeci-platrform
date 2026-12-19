<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Http\Client;

final class MarketplaceTest extends TestCase
{
    /** @var list<array{m: string, u: string, h: array, b: string}> */
    private array $calls = [];

    private function setup2(array $routes): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'profit', 'importer', 'marketplace']);
        $this->loginAsAdmin();
        $app->container->instance('http', new Client(function (string $m, string $u, array $h, string $b) use ($routes) {
            $this->calls[] = ['m' => $m, 'u' => $u, 'h' => $h, 'b' => $b];
            foreach ($routes as $pattern => $resp) {
                if (str_contains($u, $pattern)) {
                    return is_callable($resp) ? $resp($u, $b) : $resp;
                }
            }
            return ['status' => 404, 'body' => '{}'];
        }));
        return $app;
    }

    public function testTrendyolLinkSyncOrdersStockAndProfit(): void
    {
        $orders = ['totalPages' => 1, 'content' => [[
            'shipmentPackageId' => 9001, 'orderNumber' => '10443322', 'shipmentPackageStatus' => 'Created', 'orderDate' => (time() - 3600) * 1000,
            'customerFirstName' => 'Ali', 'customerLastName' => 'Veli', 'customerEmail' => 'pf+123@trendyolmail.com',
            'shipmentAddress' => ['fullName' => 'Ali Veli', 'phone' => '05550000000', 'city' => 'Ankara', 'district' => 'Çankaya', 'fullAddress' => 'Kızılay Mah. 1'],
            'invoiceAddress' => ['fullName' => 'Ali Veli', 'city' => 'Ankara', 'district' => 'Çankaya', 'fullAddress' => 'Kızılay Mah. 1'],
            'lines' => [['barcode' => '8690000000017', 'stockCode' => 'F1', 'productName' => 'Fırça', 'quantity' => 2, 'lineUnitPrice' => 575.0, 'vatRate' => 20]],
            'packageTotalPrice' => 1150.0, 'cargoProviderName' => 'Trendyol Express', 'cargoTrackingNumber' => '7330000000',
        ]]];
        $app = $this->setup2([
            '/products/approved?page=0&size=1' => ['status' => 200, 'body' => '{"totalElements":5}'],
            '/price-and-inventory' => ['status' => 200, 'body' => '{"batchRequestId":"b-1"}'],
            '/v2/orders' => function () use (&$orders) { return ['status' => 200, 'body' => json_encode($orders)]; },
        ]);
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $pid = $catalog->save(['name' => 'Fırça', 'sku' => 'F1', 'barcode' => '8690000000017', 'price' => 1000, 'cost' => 300, 'stock' => 10, 'vat_rate' => 20]);
        $catalog->save(['name' => 'Barkodsuz', 'price' => 10, 'stock' => 1]);
        $page = $this->request('GET', '/yonetim/pazaryeri');
        $this->assertSame(200, $page->status, mb_substr(strip_tags($page->body), 0, 400));
        foreach (['Trendyol', 'Hepsiburada', 'N11', 'Amazon (Türkiye ve Avrupa)', 'Çiçeksepeti', 'Pazarama', 'PttAVM', 'İdefix'] as $n) {
            $this->assertContains($n, $page->body);
        }
        $this->request('POST', '/yonetim/pazaryeri/trendyol', ['f_seller_id' => '12345', 'f_api_key' => 'KEY', 'f_api_secret' => 'SECRET', 'markup_percent' => '15',
            'markup_fixed' => '0', 'rounding' => 'x90', 'stock_buffer' => '1', 'commission' => '18', 'import_orders' => '1', 'active' => '1']);
        $this->request('POST', '/yonetim/pazaryeri/trendyol/dene');
        $call = end($this->calls);
        $this->assertSame('Basic ' . base64_encode('KEY:SECRET'), $call['h']['Authorization']);
        $this->assertSame('12345 - SelfIntegration', $call['h']['User-Agent']);
        $this->assertContains('https://apigw.trendyol.com/integration/product/sellers/12345/products/approved', $call['u']);

        $this->request('POST', '/yonetim/pazaryeri/trendyol/bagla');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM mp_listings WHERE channel = 'trendyol'"), 'barkodsuz ürün bağlanmaz');
        $mp = $app->container->get('marketplaces');
        $res = $mp->sync('trendyol');
        $this->assertSame(1, $res['sent']);
        $push = json_decode(end($this->calls)['b'], true);
        $this->assertSame(['barcode' => '8690000000017', 'quantity' => 9, 'salePrice' => 1150.9, 'listPrice' => 1150.9], $push['items'][0], '%15 marj, ,90 yuvarlama, 1 adet tampon');
        $this->assertSame(0, (int) $db->value('SELECT dirty FROM mp_listings'));
        $this->assertSame(['sent' => 0, 'errors' => 0, 'message' => 'Gönderilecek değişiklik yok.'], $mp->sync('trendyol'));

        // sipariş gelir: stok düşer, listeleme yeniden gönderilmeyi bekler, tekrar alınmaz
        $r = $mp->importOrders('trendyol');
        $this->assertSame(1, $r['created']);
        $o = $db->first("SELECT * FROM orders WHERE channel = 'trendyol'");
        $this->assertSame('TR10443322', $o['number']);
        $this->assertSame('processing', $o['status']);
        $this->assertSame(1150.0, (float) $o['grand_total']);
        $this->assertSame(8, (int) $db->value('SELECT stock FROM products WHERE id = ?', [$pid]));
        $this->assertSame(1, (int) $db->value('SELECT dirty FROM mp_listings'));
        $this->assertSame(0, $mp->importOrders('trendyol')['created']);
        $this->assertContains('Pazaryeri siparişi', $this->request('GET', '/yonetim/siparisler/' . $o['id'])->body);

        // kâr-zarar: %18 komisyon
        $rep = $app->container->get('profit')->report(date('Y-m-d', strtotime('-60 days')), date('Y-m-d'));
        $row = array_values(array_filter($rep['orders'], fn($x) => $x['number'] === 'TR10443322'))[0];
        $this->assertSame(207.0, $row['other']);

        // pazaryerinde iptal → sitede iptal, stok geri
        $orders['content'][0]['shipmentPackageStatus'] = 'Cancelled';
        $this->assertSame(1, $mp->importOrders('trendyol')['updated']);
        $this->assertSame('cancelled', $db->value('SELECT status FROM orders WHERE id = ?', [$o['id']]));
        $this->assertSame(10, (int) $db->value('SELECT stock FROM products WHERE id = ?', [$pid]));

        // hata yönetimi
        $this->assertSame(200, $this->request('GET', '/yonetim/pazaryeri/trendyol')->status);
        $this->assertContains('teknik belge', (string) $app->container->get('marketplaces')->connector('n11')->test([])['message']);
    }

    public function testPullOwnStoreProductsThroughImporter(): void
    {
        $app = $this->setup2(['/products/approved' => ['status' => 200, 'body' => json_encode(['totalPages' => 1, 'content' => [[
            'productMainId' => 'M1', 'title' => 'Roborock Q7 Yan Fırça', 'description' => 'Uyumlu', 'brand' => ['name' => 'Roborock'], 'category' => ['name' => 'Robot Süpürge Yedek Parça'],
            'images' => [['url' => '/ty/1.jpg']], 'variants' => [['barcode' => '8691111111111', 'stockCode' => 'Q7-1', 'vatRate' => 20,
                'stock' => ['quantity' => 4], 'price' => ['salePrice' => 349.9, 'listPrice' => 399.9]]]]]])]]);
        $s = $app->settings();
        $s->set('mp.trendyol.active', '1');
        $s->set('mp.trendyol.seller_id', '1');
        $r = $this->request('POST', '/yonetim/pazaryeri/trendyol/urunleri-cek');
        $this->assertSame(302, $r->status);
        $imp = $app->container->get('importer');
        $id = (int) $app->db()->value("SELECT id FROM import_sources WHERE type = 'marketplace'");
        $src = $imp->source($id);
        $this->assertSame('barcode', $src['mapping']['barcode']);
        $this->assertSame('price', $src['mapping']['price']);
        $this->assertSame(['images'], $src['mapping']['images']);
        $this->assertSame(200, $this->request('GET', '/yonetim/aktarim/' . $id)->status);
        $run = $imp->runNow($id);
        $this->assertSame(1, (int) $run['created'], (string) $run['message']);
        $p = $app->db()->first("SELECT * FROM products WHERE barcode = '8691111111111'");
        $this->assertSame('Roborock Q7 Yan Fırça', $p['name']);
        $this->assertSame(349.9, (float) $p['price']);
        $this->assertSame(4, (int) $p['stock']);
        $this->assertSame(['https://cdn.dsmcdn.com/ty/1.jpg'], json_decode((string) $app->db()->value("SELECT payload FROM jobs WHERE type = 'importer.images'"), true)['urls']);
    }

    public function testBuyboxFloorUndercutRaiseAndNotify(): void
    {
        $bb = ['8690000000017' => ['buyboxOrder' => 2, 'buyboxPrice' => 1100.0, 'secondBuyboxPrice' => 1150.9, 'hasMultipleSeller' => true]];
        $app = $this->setup2([
            '/buybox-information' => function ($u, $b) use (&$bb) {
                $out = [];
                foreach (json_decode($b, true)['barcodes'] as $code) {
                    if (isset($bb[$code])) {
                        $out[] = ['barcode' => $code] + $bb[$code];
                    }
                }
                return ['status' => 200, 'body' => json_encode(['buyboxInfo' => $out])];
            },
            '/price-and-inventory' => ['status' => 200, 'body' => '{"batchRequestId":"b-2"}'],
        ]);
        $s = $app->settings();
        foreach (['active' => '1', 'seller_id' => '7', 'markup_percent' => '15', 'rounding' => 'x90', 'commission' => '20', 'buybox' => '1', 'buybox_auto' => '1',
            'buybox_min_margin' => '10', 'buybox_step' => '1'] as $k => $v) {
            $s->set('mp.trendyol.' . $k, $v);
        }
        $s->set('mail.admin_to', 'yonetici@test.local');
        $db = $app->db();
        $pid = $app->container->get('catalog')->save(['name' => 'Fırça', 'barcode' => '8690000000017', 'price' => 1000, 'cost' => 600, 'stock' => 5, 'vat_rate' => 20]);
        $mp = $app->container->get('marketplaces');
        $mp->link('trendyol');
        $db->query('UPDATE mp_listings SET auto_price = 1');
        $mp->sync('trendyol');
        $box = $app->container->get('buybox');
        // taban = 600 × 1,20 × 1,10 ÷ 0,80 = 990 → rakip 1100: 1099'a iner
        $r = $box->run('trendyol');
        $this->assertSame(['checked' => 1, 'won' => 0, 'lost' => 1, 'changed' => 1], $r);
        $l = $db->first('SELECT * FROM mp_listings');
        $this->assertSame(1099.0, (float) $l['override_price']);
        $this->assertSame(990.0, $box->floor('trendyol', ['cost' => 600, 'vat_rate' => 20]));
        $mp->sync('trendyol');
        $this->assertSame(1099.0, (float) json_decode(end($this->calls)['b'], true)['items'][0]['salePrice']);
        $mail = end($app->mailer()->sent);
        $this->assertContains('Buybox kaybedildi', $mail['subject']);
        $this->assertContains('Fırça', $mail['html']);
        $sent = count($app->mailer()->sent);

        // rakip tabanın altına indi: kâr için normal fiyata dönülür, tekrar e-posta gitmez
        $bb['8690000000017']['buyboxPrice'] = 950.0;
        $box->run('trendyol');
        $this->assertSame(0.0, (float) $db->value('SELECT override_price FROM mp_listings'));
        $this->assertSame($sent, count($app->mailer()->sent));

        // buybox bizde, ikinci satıcı 1400: fiyat 1399 değil, normal fiyatın (1150,90) üstüne çıkmaz
        $bb['8690000000017'] = ['buyboxOrder' => 1, 'buyboxPrice' => 1000.0, 'secondBuyboxPrice' => 1400.0, 'hasMultipleSeller' => true];
        $db->query('UPDATE mp_listings SET override_price = 1000');
        $box->run('trendyol');
        $this->assertSame(0.0, (float) $db->value('SELECT override_price FROM mp_listings'), 'tavan normal fiyat: üst sınıra dönünce özel fiyat kalkar');
        $this->assertSame(1, (int) $db->value('SELECT buybox_order FROM mp_listings'));
        $page = $this->request('GET', '/yonetim/pazaryeri/trendyol');
        $this->assertSame(200, $page->status, mb_substr(strip_tags($page->body), 0, 400));
        $this->assertContains('Bizde', $page->body);
        $call = array_values(array_filter($this->calls, fn($c) => str_contains($c['u'], 'buybox')))[0];
        $this->assertSame('TR', $call['h']['storeFrontCode']);
    }
}
