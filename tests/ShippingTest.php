<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/FakeCarrier.php';

final class ShippingTest extends TestCase
{
    public function testCarriersTrackingUrlAndHeavyFee(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping']);
        $s = $app->settings();
        $s->set('store.shipping_fee', '50');
        $s->set('store.free_shipping_limit', '2000');
        $s->set('shipping.track.yurtici', 'https://kargo.example/takip?no={no}');
        $s->set('shipping.heavy_desi', '10');
        $s->set('shipping.heavy_fee', '30');
        $carriers = (array) $app->events()->filter('shop.carriers', []);
        $this->assertSame('Yurtiçi Kargo', $carriers['yurtici']);

        $pid = $app->container->get('catalog')->save(['name' => 'İstasyon', 'price' => 500, 'stock' => 5, 'track_stock' => 1, 'active' => 1, 'desi' => 6]);
        $cart = $app->container->get('cart');
        $cart->add($pid, 0, 1);
        $this->assertSame(50.0, $cart->totals()['shipping']);
        $cart->add($pid, 0, 1);
        $this->assertSame(80.0, $cart->totals()['shipping'], '12 desi: ağır gönderi ücreti eklenir');

        $order = $app->container->get('orders');
        $this->request('POST', '/odeme', ['email' => 'k@test.local', 'payment' => 'x', 'accept_terms' => '1']);
        $id = $app->db()->insert('orders', ['number' => 'SPG1', 'track_token' => str_repeat('b', 40), 'email' => 'k@test.local', 'status' => 'processing',
            'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
        $order->setStatus($id, 'shipped', '', true, 0, ['carrier' => 'yurtici', 'tracking_number' => 'AB 12']);
        $o = $order->find($id);
        $this->assertSame('https://kargo.example/takip?no=AB%2012', $o['tracking_url']);
        $this->assertSame('Yurtiçi Kargo', $o['carrier_label']);
        $mail = end($app->mailer()->sent);
        $this->assertContains('Yurtiçi Kargo', $mail['html']);
        $this->assertContains('https://kargo.example/takip?no=AB%2012', $mail['html']);
    }

    private function order(\Sp\Core\App $app, string $status = 'processing'): int
    {
        return $app->db()->insert('orders', ['number' => 'SPG' . random_int(1000, 99999), 'track_token' => bin2hex(random_bytes(20)), 'email' => 'k@test.local',
            'status' => $status, 'payment_status' => 'pending', 'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '',
            'admin_note' => '', 'grand_total' => 100, 'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
    }

    public function testCarrierApiPanelAutoShipmentAndDeliveryTracking(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping']);
        $app->events()->on('shipping.providers', fn(array $l) => array_merge($l, [new Support\FakeCarrier()]));
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/kargo');
        $this->assertSame(200, $page->status, mb_substr(preg_replace('/\s+/', ' ', strip_tags($page->body)), 0, 2500));
        foreach (['Aras Kargo', 'Yurtiçi Kargo', 'PTT Kargo', 'MNG Kargo', 'DHL Express', 'Teknik belge bekleniyor', 'Test Kargo'] as $t) {
            $this->assertContains($t, $page->body);
        }
        // panelden bilgiler girilip aktif edilir; şifre şifreli saklanır, sayfada görünmez
        $this->request('POST', '/yonetim/kargo/firma/fake', ['f_api_key' => 'K1', 'f_secret' => 'gizli', 'active' => '1']);
        $this->assertSame('gizli', $app->settings()->secret('shipping.api.fake.secret'));
        $this->assertNotContains('gizli', $this->request('GET', '/yonetim/kargo')->body);
        $this->request('POST', '/yonetim/kargo/firma/fake', ['f_api_key' => 'K1', 'f_secret' => '', 'active' => '1']);
        $this->assertSame('gizli', $app->settings()->secret('shipping.api.fake.secret'), 'boş bırakılan şifre korunur');
        $this->request('POST', '/yonetim/kargo/ayarlar', ['auto_create' => '1', 'auto_carrier' => 'fake', 'sender_name' => 'Süpürgeci']);

        // ödeme alınınca gönderi kendiliğinden oluşur, müşteriye takip numarası gider
        $orders = $app->container->get('orders');
        $id = $this->order($app, 'pending');
        $orders->markPaid($id, 1, 'REF1');
        $app->queue()->work(5, 'shipping.create');
        $o = $orders->find($id);
        $this->assertSame('shipped', $o['status']);
        $this->assertSame('TK' . $id . '-K1-gizli', $o['tracking_number']);
        $this->assertSame('fake', $o['carrier']);
        $mail = end($app->mailer()->sent);
        $this->assertContains('TK' . $id, $mail['html']);
        $this->assertSame('created', $app->db()->value('SELECT status FROM shipments WHERE order_id = ?', [$id]));
        $this->assertContains('Test Kargo', $this->request('GET', '/yonetim/siparisler/' . $id)->body);

        // teslim takibi
        $sh = $app->container->get('shipments');
        $sh->trackDue();
        $this->assertSame('in_transit', $app->db()->value('SELECT status FROM shipments WHERE order_id = ?', [$id]));
        Support\FakeCarrier::$trackStatus = 'delivered';
        $app->db()->query('UPDATE shipments SET last_checked_at = NULL');
        $sh->trackDue();
        $this->assertSame('delivered', $orders->find($id)['status']);

        // hata: sipariş elle oluşturma için bekler, panelde görünür
        Support\FakeCarrier::$fail = true;
        $id2 = $this->order($app);
        $r = $this->request('POST', '/yonetim/kargo/gonderi/' . $id2, ['carrier' => 'fake']);
        $this->assertSame(302, $r->status);
        $this->assertSame('', $orders->find($id2)['tracking_number']);
        $this->assertContains('Adres eksik', $this->request('GET', '/yonetim/kargo')->body);
        Support\FakeCarrier::$fail = false;
        $this->request('POST', '/yonetim/kargo/gonderi/' . $id2, ['carrier' => 'fake']);
        $this->assertSame('shipped', $orders->find($id2)['status']);
        $this->assertSame('Bu sipariş için gönderi zaten oluşturuldu.', $sh->create($id2, 'fake') === 'Siparişin zaten takip numarası var.' ? 'Bu sipariş için gönderi zaten oluşturuldu.' : (string) $sh->create($id2, 'fake'));

        // teknik belgesi gelmemiş firma (PTT) açıkça hata verir; bilgisi girilmemiş firma eksik alanı söyler
        $app->settings()->set('shipping.api.ptt.active', '1');
        $this->assertContains('teknik belgesi', (string) $sh->create($this->order($app), 'ptt'));
        $app->settings()->set('shipping.api.aras.active', '1');
        $this->assertContains('eksik', (string) $sh->create($this->order($app), 'aras'));
        Support\FakeCarrier::$trackStatus = 'in_transit';
    }

    public function testEtbisCodeAndHttpsRedirect(): void
    {
        $etbis = \Sp\Modules\Storefront\Storefront::etbis('<div id="ETBIS"><a href="https://etbis.ticaret.gov.tr/tr/Home/SearchSiteResult?siteId=abc" target="_blank">'
            . '<img src="data:image/jpeg;base64,/9j/4AAQ SkZJRg==" style="width:100px"></a><script>alert(1)</script></div>');
        $this->assertSame('https://etbis.ticaret.gov.tr/tr/Home/SearchSiteResult?siteId=abc', $etbis['url']);
        $this->assertSame('data:image/jpeg;base64,/9j/4AAQSkZJRg==', $etbis['img']);
        $this->assertSame(null, \Sp\Modules\Storefront\Storefront::etbis('<a href="https://kotu.example.com/x"><img src="https://kotu.example.com/a.png"></a>'));
        $this->assertSame(null, \Sp\Modules\Storefront\Storefront::etbis('javascript:alert(1)'));

        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront']);
        $app->settings()->set('store.etbis', '<a href="https://etbis.ticaret.gov.tr/x"><img src="data:image/png;base64,iVBORw0KGgo="></a>');
        $home = $this->request('GET', '/');
        $this->assertContains('256 bit SSL', $home->body);
        $this->assertContains('https://etbis.ticaret.gov.tr/x', $home->body);
        $this->assertNotContains('<script>alert', $home->body);
    }
}
