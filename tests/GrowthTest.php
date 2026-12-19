<?php
declare(strict_types=1);

namespace Sp\Tests;

final class GrowthTest extends TestCase
{
    private function app2(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'shipping', 'growth']);
        $app->settings()->set('store.shipping_fee', '50');
        $app->settings()->set('store.free_shipping_limit', '5000');
        $app->settings()->set('mail.admin_to', 'admin@test.local');
        return $app;
    }

    private function order(\Sp\Core\App $app, array $o, array $items): int
    {
        $db = $app->db();
        $now = $db->now();
        $id = $db->insert('orders', $o + ['number' => 'SPG' . random_int(1000, 9999), 'track_token' => bin2hex(random_bytes(20)), 'email' => 'm@test.local', 'status' => 'pending',
            'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $now, 'updated_at' => $now]);
        foreach ($items as $i) {
            $db->insert('order_items', $i + ['order_id' => $id, 'variant_id' => 0, 'name' => 'x', 'sku' => 'x', 'variant_label' => '', 'vat_rate' => 20, 'image' => '']);
        }
        return $id;
    }

    public function testQuestionsBundlesAndCollections(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $a = $catalog->save(['name' => 'Yan Fırça', 'sku' => 'SPG-1', 'price' => 200, 'stock' => 10]);
        $b = $catalog->save(['name' => 'HEPA Filtre', 'sku' => 'SPG-2', 'price' => 300, 'stock' => 10]);
        $slugA = $catalog->find($a)['slug'];

        // satıcıya sor
        $this->request('POST', '/urun/' . $a . '/soru', ['name' => 'Ali', 'email' => 'ali@test.local', 'question' => 'Roborock S7 ile uyumlu mu acaba?']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM product_questions'));
        $this->assertSame('admin@test.local', end($app->mailer()->sent)['to']);
        $this->request('POST', '/urun/' . $a . '/soru', ['email' => 'ali@test.local', 'question' => 'kısa']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM product_questions'), 'kısa soru reddedilir');
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/sorular')->status);
        $qid = (int) $db->value('SELECT id FROM product_questions');
        $this->request('POST', '/yonetim/sorular/' . $qid, ['answer' => 'Evet, S7 ve S7 MaxV ile uyumludur.', 'public' => '1', 'notify' => '1']);
        $this->assertSame('ali@test.local', end($app->mailer()->sent)['to']);
        $page = $this->request('GET', '/urun/' . $slugA)->body;
        $this->assertContains('S7 MaxV ile uyumludur', $page);
        $this->assertContains('Satıcıya sor (1)', $page);

        // takım: panelden stok koduyla, sepette indirim
        $this->assertSame(200, $this->request('GET', '/yonetim/takimlar')->status);
        $this->request('POST', '/yonetim/takimlar', ['name' => 'S7 bakım seti', 'discount_percent' => '10', 'items' => "SPG-1 x2\nSPG-2", 'active' => '1']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM bundles'));
        $this->assertContains('Takımı sepete ekle', $this->request('GET', '/urun/' . $slugA)->body);
        $bid = (int) $db->value('SELECT id FROM bundles');
        $this->request('POST', '/takim/' . $bid . '/sepete');
        $t = $app->container->get('cart')->totals();
        $this->assertSame(700.0, $t['subtotal']);
        $this->assertSame(70.0, $t['discount_total'], '%10 × (2×200 + 300)');
        $this->assertContains('Takım indirimi', $t['discounts'][0]['label']);
        // bir parça eksilince indirim kalkar
        $cart = $app->container->get('cart');
        $itemB = (int) $db->value('SELECT id FROM cart_items WHERE product_id = ?', [$b]);
        $cart->remove($itemB);
        $this->assertSame(0.0, $cart->totals()['discount_total']);
        // sepetten çıkarılan ürün sepet sayfasında geri önerilir
        $this->assertContains('Son çıkardıkların', $this->request('GET', '/sepet')->body);
        $this->assertContains('HEPA Filtre', $this->request('GET', '/sepet')->body);

        // koleksiyon
        $this->request('POST', '/yonetim/koleksiyonlar', ['name' => 'Evcil hayvan sahipleri için', 'codes' => 'SPG-2, SPG-1, YOK-99', 'description' => '<p>Tüy için</p>', 'active' => '1']);
        $c = $db->first('SELECT * FROM collections');
        $this->assertSame('evcil-hayvan-sahipleri-icin', $c['slug']);
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM collection_products'));
        $list = $this->request('GET', '/koleksiyon/' . $c['slug']);
        $this->assertSame(200, $list->status);
        $this->assertContains('HEPA Filtre', $list->body);
        $this->assertContains('Tüy için', $list->body);
        $this->assertSame(404, $this->request('GET', '/koleksiyon/yok')->status);
    }

    public function testAffiliateAttributionAndCommission(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ortaklar', ['name' => 'Ahmet Robot', 'email' => 'ahmet@test.local', 'code' => 'ahmet', 'commission_percent' => '10', 'cookie_days' => '30', 'active' => '1']);
        $aff = $db->first('SELECT * FROM affiliates');
        $this->assertSame('AHMET', $aff['code']);
        $this->request('GET', '/?ref=AHMET');
        $this->request('GET', '/urunler?ref=AHMET');
        $this->assertSame(1, (int) $db->value('SELECT clicks FROM affiliates'), 'aynı oturumda bir kez sayılır');
        $oid = $this->order($app, ['email' => 'musteri@test.local', 'subtotal' => 1200, 'discount_total' => 0, 'points_used' => 0, 'grand_total' => 1200],
            [['product_id' => 1, 'unit_price' => 1200, 'qty' => 1, 'line_total' => 1200]]);
        $app->events()->dispatch('order.created', ['id' => $oid, 'number' => 'x', 'total' => 1200]);
        $ao = $db->first('SELECT * FROM affiliate_orders');
        $this->assertSame(1000.0, (float) $ao['base_amount'], 'KDV hariç');
        $this->assertSame(100.0, (float) $ao['commission']);
        $app->events()->dispatch('order.status_changed', ['id' => $oid, 'number' => 'x', 'from' => 'shipped', 'to' => 'delivered']);
        $this->assertSame('approved', $db->value('SELECT status FROM affiliate_orders'));
        // ortak kendi siparişini kendine yazdıramaz
        $own = $this->order($app, ['email' => 'AHMET@test.local', 'subtotal' => 100, 'discount_total' => 0, 'points_used' => 0, 'grand_total' => 100], [['product_id' => 1, 'unit_price' => 100, 'qty' => 1, 'line_total' => 100]]);
        $app->events()->dispatch('order.created', ['id' => $own, 'number' => 'y', 'total' => 100]);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM affiliate_orders'));
        $report = $this->request('GET', '/ortak/' . $aff['token']);
        $this->assertSame(200, $report->status);
        $this->assertContains('100,00', $report->body);
        $this->assertNotContains('musteri@test.local', $report->body);
        $this->assertSame(404, $this->request('GET', '/ortak/kisa')->status);
        $this->assertSame(200, $this->request('GET', '/yonetim/ortaklar')->status);
    }

    public function testTrashRestorePopupLoyaltyAndReturnCode(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $this->loginAsAdmin();

        // çöp kutusu: silinen ürün aynı numarayla geri gelir
        $pid = $catalog->save(['name' => 'Ana Fırça', 'sku' => 'SPG-9', 'price' => 150, 'stock' => 3]);
        $slug = $catalog->find($pid)['slug'];
        $catalog->delete($pid);
        $this->assertSame(null, $catalog->find($pid));
        $this->assertSame(200, $this->request('GET', '/yonetim/cop-kutusu')->status);
        $tid = (int) $db->value('SELECT id FROM product_trash');
        $this->request('POST', '/yonetim/cop-kutusu/' . $tid . '/geri');
        $p = $catalog->find($pid);
        $this->assertSame('SPG-9', $p['sku']);
        $this->assertSame($slug, $p['slug']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_trash'));

        // pop-up: yalnızca seçilen sayfada ve tarih aralığında
        $this->request('POST', '/yonetim/popuplar', ['title' => 'Kış kampanyası', 'body' => 'Filtrelerde %15', 'button_text' => 'Gör', 'button_url' => '/kampanyalar',
            'pages' => 'home', 'delay_seconds' => '3', 'frequency' => 'day', 'active' => '1']);
        $this->assertContains('Kış kampanyası', $this->request('GET', '/')->body);
        $this->assertNotContains('Kış kampanyası', $this->request('GET', '/sepet')->body, 'sepet');
        $this->request('POST', '/yonetim/popuplar', ['title' => 'Kötü bağlantı', 'button_url' => 'javascript:alert(1)', 'active' => '1']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM popups'));
        $db->update('popups', ['ends_at' => date('Y-m-d H:i:s', time() - 60)], ['id' => (int) $db->value('SELECT id FROM popups')]);
        $this->assertNotContains('Kış kampanyası', $this->request('GET', '/')->body);

        // sadakat: seviye çarpanı ve ilk sipariş bonusu
        $app->settings()->set('growth.tiers', '[{"name":"Bronz","min":0,"multiplier":1},{"name":"Gümüş","min":1000,"multiplier":2}]');
        $app->settings()->set('growth.first_order_bonus', '25');
        $app->settings()->set('shop.points_percent', '1');
        $customers = $app->container->get('customers');
        $cid = $customers->register(['first_name' => 'Ayşe', 'last_name' => 'Kaya', 'email' => 'ayse@test.local', 'password' => 'gizli-sifre-123', 'phone' => '']);
        $this->assertTrue(is_int($cid), (string) $cid);
        $growth = $app->container->get('growth');
        $this->assertSame('Bronz', $growth->tierFor($cid)['name']);
        $oid = $this->order($app, ['customer_id' => $cid, 'email' => 'ayse@test.local', 'subtotal' => 1500, 'discount_total' => 0, 'points_used' => 0, 'grand_total' => 1500, 'status' => 'processing'],
            [['product_id' => $pid, 'unit_price' => 1500, 'qty' => 1, 'line_total' => 1500]]);
        $this->assertSame('Gümüş', $growth->tierFor($cid)['name']);
        $this->assertSame(2.0, $app->events()->filter('shop.points_percent', 1.0, ['customer_id' => $cid, 'order' => []]));
        $app->events()->dispatch('order.status_changed', ['id' => $oid, 'number' => 'x', 'from' => 'pending', 'to' => 'processing']);
        $app->events()->dispatch('order.status_changed', ['id' => $oid, 'number' => 'x', 'from' => 'processing', 'to' => 'shipped']);
        $this->assertSame(25, (int) $customers->find($cid)['points'], 'ilk sipariş bonusu bir kez');

        // iade kargo kodu
        $rid = $db->insert('return_requests', ['order_id' => $oid, 'order_item_id' => (int) $db->value('SELECT id FROM order_items WHERE order_id = ?', [$oid]), 'customer_id' => $cid, 'qty' => 1,
            'type' => 'exchange', 'reason' => 'Uymadı', 'customer_note' => '', 'status' => 'requested', 'admin_note' => '', 'return_code' => '', 'return_carrier' => '', 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $this->assertContains('Ücretsiz gönderim kodu', $this->request('GET', '/yonetim/iadeler')->body);
        $this->request('POST', '/yonetim/iadeler/' . $rid, ['status' => 'approved', 'admin_note' => '', 'return_code' => 'ARS-778899', 'return_carrier' => 'aras']);
        $this->assertSame('ARS-778899', $db->value('SELECT return_code FROM return_requests WHERE id = ?', [$rid]));
        $mail = end($app->mailer()->sent);
        $this->assertSame('ayse@test.local', $mail['to']);
        $this->assertContains('ARS-778899', $mail['html']);
        $token = (string) $db->value('SELECT track_token FROM orders WHERE id = ?', [$oid]);
        $this->assertContains('ARS-778899', $this->request('GET', '/siparis/' . $token)->body);
    }
}
