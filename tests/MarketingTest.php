<?php
declare(strict_types=1);

namespace Sp\Tests;

final class MarketingTest extends TestCase
{
    private function app2(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'marketing']);
        $app->settings()->set('store.shipping_fee', '50');
        $app->settings()->set('store.free_shipping_limit', '5000');
        return $app;
    }

    public function testCouponsPercentFixedFreeShippingAndLimits(): void
    {
        $app = $this->app2();
        $this->loginAsAdmin();
        $catalog = $app->container->get('catalog');
        $db = $app->db();
        $brand = $db->insert('brands', ['name' => 'Roborock', 'slug' => 'roborock', 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $p1 = $catalog->save(['name' => 'Fırça', 'price' => 400, 'stock' => 10, 'brand_id' => $brand]);
        $p2 = $catalog->save(['name' => 'Torba', 'price' => 100, 'stock' => 10]);
        $this->assertSame(200, $this->request('GET', '/yonetim/kuponlar')->status);
        $this->request('POST', '/yonetim/kuponlar', ['code' => 'yuzde10', 'type' => 'percent', 'value' => '10', 'min_total' => '300', 'max_discount' => '0',
            'usage_limit' => '2', 'per_customer' => '1', 'active' => '1']);
        $this->request('POST', '/yonetim/kuponlar', ['code' => 'ROBO50', 'type' => 'fixed', 'value' => '50', 'brand_ids' => [$brand], 'active' => '1']);
        $this->request('POST', '/yonetim/kuponlar', ['code' => 'KARGO', 'type' => 'free_shipping', 'value' => '0', 'active' => '1']);
        $this->request('POST', '/yonetim/kuponlar', ['code' => 'ESKI', 'type' => 'fixed', 'value' => '20', 'ends_at' => '2020-01-01T00:00', 'active' => '1']);
        $this->assertSame(4, (int) $db->value('SELECT COUNT(*) FROM coupons'));

        $cart = $app->container->get('cart');
        $cart->add($p1, 0, 1);
        $cart->add($p2, 0, 1);
        $this->request('POST', '/sepet/kupon', ['code' => ' yuzde10 ']);
        $t = $cart->totals();
        $this->assertSame(50.0, $t['discount_total'], '%10 × 500');
        $this->assertContains('YUZDE10', $this->request('GET', '/sepet')->body);
        $this->request('POST', '/sepet/kupon', ['code' => 'ROBO50']);
        $this->assertSame(50.0, $cart->totals()['discount_total'], 'yalnızca Roborock ürününe');
        $this->request('POST', '/sepet/kupon', ['code' => 'KARGO']);
        $t = $cart->totals();
        $this->assertSame(0.0, $t['discount_total']);
        $this->assertSame(0.0, $t['shipping']);
        $r = $this->request('POST', '/sepet/kupon', ['code' => 'ESKI']);
        $this->assertSame('KARGO', $cart->row()['coupon_code'], 'süresi dolan kupon uygulanmaz');
        $this->request('POST', '/sepet/kupon', ['remove' => '1']);
        $this->assertSame(50.0, $cart->totals()['shipping']);

        // kullanım kaydı ve sınır
        $cp = $app->container->get('coupons');
        $now = $db->now();
        $oid = $db->insert('orders', ['number' => 'SPG1', 'track_token' => str_repeat('a', 40), 'email' => 'ayse@test.local', 'coupon_code' => 'YUZDE10', 'discount_total' => 50,
            'status' => 'processing', 'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $now, 'updated_at' => $now]);
        $cp->recordUse($oid);
        $cp->recordUse($oid);
        $this->assertSame(1, (int) $db->value("SELECT used_count FROM coupons WHERE code = 'YUZDE10'"));
        $c = $cp->find('yuzde10');
        $items = $cart->items();
        $this->assertSame('Bu kuponu daha önce kullandınız.', $cp->evaluate($c, $items, 500, null, 'AYSE@test.local')['message']);
        $this->assertTrue($cp->evaluate($c, $items, 500, null, 'baska@test.local')['ok']);
        $this->assertContains('300', $cp->evaluate($c, $items, 200, null, 'x@test.local')['message']);
        $cp->releaseUse($oid);
        $this->assertSame(0, (int) $db->value("SELECT used_count FROM coupons WHERE code = 'YUZDE10'"));
    }

    public function testReviewsModerationRatingAndStockPriceAlerts(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $pid = $catalog->save(['name' => 'Ana fırça', 'price' => 300, 'stock' => 0, 'track_stock' => 1, 'active' => 1]);
        $p = $catalog->find($pid);
        $url = \Sp\Modules\Catalog\Catalog::productUrl($p);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $page = $this->request('GET', $path);
        $this->assertSame(200, $page->status);
        $this->assertContains('Gelince haber ver', $page->body);
        $this->assertContains('Değerlendirmeler', $page->body);

        // stok alarmı
        $this->request('POST', '/urun/' . $pid . '/alarm', ['email' => 'Musteri@Test.local', 'type' => 'stock']);
        $this->request('POST', '/urun/' . $pid . '/alarm', ['email' => 'musteri@test.local', 'type' => 'stock']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM product_alerts'));
        $this->request('POST', '/urun/' . $pid . '/alarm', ['email' => 'bot@test.local', 'type' => 'stock', 'website' => 'spam']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM product_alerts'), 'bot tuzağı');
        $catalog->adjustStock($pid, 5, null, 'giriş');
        $app->queue()->work(5, 'marketing.alerts');
        $mail = end($app->mailer()->sent);
        $this->assertSame('musteri@test.local', $mail['to']);
        $this->assertContains('stokta', $mail['subject']);
        $this->assertTrue($db->value('SELECT notified_at FROM product_alerts') !== null);

        // fiyat alarmı: fiyat düşünce bir kez
        $this->request('POST', '/urun/' . $pid . '/alarm', ['email' => 'fiyat@test.local', 'type' => 'price']);
        $catalog->save(['price' => 320], $pid);
        $app->queue()->work(5, 'marketing.alerts');
        $this->assertNotSame('fiyat@test.local', end($app->mailer()->sent)['to'], 'fiyat yükselince gitmez');
        $catalog->save(['price' => 250], $pid);
        $app->queue()->work(5, 'marketing.alerts');
        $this->assertSame('fiyat@test.local', end($app->mailer()->sent)['to']);
        $this->assertContains('250', end($app->mailer()->sent)['html']);

        // yorum: üye olmayan yazamaz, üye yazar, onaylanınca puan güncellenir
        $this->request('POST', '/urun/' . $pid . '/yorum', ['rating' => '5', 'body' => 'Çok iyi bir ürün, tam uydu.']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_reviews'));
        $customers = $app->container->get('customers');
        $cid = $customers->register(['name' => 'Ayşe Kaya', 'first_name' => 'Ayşe', 'last_name' => 'Kaya', 'email' => 'ayse@test.local', 'password' => 'gizli-sifre-123', 'phone' => '']);
        $this->assertTrue(is_int($cid), (string) $cid);
        $customers->login($customers->find($cid));
        $this->request('POST', '/urun/' . $pid . '/yorum', ['rating' => '4', 'title' => 'Güzel', 'body' => 'Robotuma tam uydu, teşekkürler.']);
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM product_reviews WHERE status = 'pending'"));
        $this->request('POST', '/urun/' . $pid . '/yorum', ['rating' => '1', 'body' => 'İkinci yorum denemesi burada.']);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM product_reviews'), 'aynı ürüne bir yorum');
        $rid = (int) $db->value('SELECT id FROM product_reviews');
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/yorumlar')->status);
        $this->assertSame(200, $this->request('GET', '/yonetim/alarmlar')->status);
        $this->request('POST', '/yonetim/yorumlar/' . $rid, ['status' => 'approved', 'reply' => 'Teşekkür ederiz!']);
        $p = $catalog->find($pid);
        $this->assertSame(1, (int) $p['review_count']);
        $this->assertSame(4.0, (float) $p['rating']);
        $page = $this->request('GET', $path);
        $this->assertContains('Robotuma tam uydu', $page->body);
        $this->assertContains('"aggregateRating"', $page->body);
        $this->assertContains('Teşekkür ederiz!', $page->body);
    }
}
