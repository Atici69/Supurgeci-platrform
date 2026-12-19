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

    public function testHourlyDealStartsEndsAndRestoresPrice(): void
    {
        $app = $this->app2();
        $this->loginAsAdmin();
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $pid = $catalog->save(['name' => 'Süpürgeci Roborock S7 Yan Fırça', 'price' => 400, 'compare_price' => 0, 'stock' => 20]);
        $deals = $app->container->get('deals');
        $this->assertContains('düşük', (string) $deals->save(['product_id' => $pid, 'deal_price' => 450, 'starts_at' => date('Y-m-d H:i', time() - 60), 'ends_at' => date('Y-m-d H:i', time() + 3600)]));

        // panelden: hemen başlayan, 3 adet sınırlı fırsat
        $this->assertSame(200, $this->request('GET', '/yonetim/firsatlar?urun=' . $pid)->status);
        $this->request('POST', '/yonetim/firsatlar', ['product_id' => $pid, 'deal_price' => '299,90', 'starts_at' => date('Y-m-d\TH:i', time() - 60),
            'ends_at' => date('Y-m-d\TH:i', time() + 3600), 'stock_limit' => '3']);
        $d = $db->first('SELECT * FROM deals');
        $this->assertSame('running', $d['status']);
        $p = $catalog->find($pid);
        $this->assertSame(299.9, (float) $p['price']);
        $this->assertSame(400.0, (float) $p['compare_price'], 'eski fiyat üstü çizili');
        $this->assertSame(400.0, $deals->basePrice(299.9, $pid, 0), 'pazaryerine normal fiyat');
        $this->assertContains('aynı saatlerde', (string) $deals->save(['product_id' => $pid, 'deal_price' => 350, 'starts_at' => date('Y-m-d H:i', time() + 600), 'ends_at' => date('Y-m-d H:i', time() + 1200)]));

        // ana sayfada geri sayım, ürün sayfasında fırsat satırı
        $home = $this->request('GET', '/')->body;
        $this->assertContains('countdown', $home);
        $this->assertContains('Son <b>3</b> ürün', $home);
        $this->assertContains('Fırsat bitimine', $this->request('GET', '/urun/' . $p['slug'])->body);

        // 3 adet satılınca fırsat kapanır ve eski fiyat döner
        $now = $db->now();
        $oid = $db->insert('orders', ['number' => 'SPG9', 'track_token' => str_repeat('b', 40), 'email' => 'a@test.local', 'status' => 'pending', 'shipping_address' => '{}',
            'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('order_items', ['order_id' => $oid, 'product_id' => $pid, 'variant_id' => 0, 'name' => 'x', 'sku' => 'x', 'variant_label' => '', 'unit_price' => 299.9, 'qty' => 3, 'vat_rate' => 20, 'line_total' => 899.7, 'image' => '']);
        $deals->recordOrder($oid);
        $d = $db->first('SELECT * FROM deals');
        $this->assertSame('ended', $d['status']);
        $this->assertSame('fırsat stoğu bitti', $d['end_reason']);
        $p = $catalog->find($pid);
        $this->assertSame(400.0, (float) $p['price']);
        $this->assertSame(0.0, (float) $p['compare_price']);
        $this->assertNotContains('deal-clock', $this->request('GET', '/')->body);

        // süresi dolan fırsat; bu arada fiyatı elle değişen ürüne dokunulmaz
        $this->assertSame(null, $deals->save(['product_id' => $pid, 'deal_price' => 350, 'starts_at' => date('Y-m-d H:i', time() - 120), 'ends_at' => date('Y-m-d H:i', time() + 600)]));
        $id2 = (int) $db->value("SELECT id FROM deals WHERE status = 'running'");
        $this->assertTrue($id2 > 0);
        $db->update('deals', ['ends_at' => date('Y-m-d H:i:s', time() - 5)], ['id' => $id2]);
        $db->update('products', ['price' => 360], ['id' => $pid]);
        $deals->tick(true);
        $this->assertSame('ended', $db->value('SELECT status FROM deals WHERE id = ?', [$id2]));
        $this->assertSame(360.0, (float) $catalog->find($pid)['price'], 'yöneticinin elle girdiği fiyat korunur');

        // iptal
        $deals->save(['product_id' => $pid, 'deal_price' => 300, 'starts_at' => date('Y-m-d H:i', time() - 60), 'ends_at' => date('Y-m-d H:i', time() + 600)]);
        $id3 = (int) $db->value("SELECT id FROM deals WHERE status = 'running'");
        $this->request('POST', '/yonetim/firsatlar/' . $id3 . '/iptal');
        $this->assertSame('cancelled', $db->value('SELECT status FROM deals WHERE id = ?', [$id3]));
        $this->assertSame(360.0, (float) $catalog->find($pid)['price']);
    }

    public function testConsentsFromFormsOptOutAndAdmin(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $cs = $app->container->get('consents');
        $this->assertSame('+905321234567', \Sp\Modules\Marketing\Consents::normalize('sms', '0532 123 45 67'));
        $this->assertSame('+905321234567', \Sp\Modules\Marketing\Consents::normalize('sms', '+90 (532) 123-4567'));
        $this->assertSame('', \Sp\Modules\Marketing\Consents::normalize('sms', '0212 123 45 67'));

        // üyelik: yalnız e-posta onayı işaretli
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'Ayşe', 'last_name' => 'Kaya', 'email' => 'Ayse@Test.local', 'phone' => '05321234567', 'accept_kvkk' => '1',
            'password' => 'gizli-sifre-123', 'password_confirm' => 'gizli-sifre-123', 'accept_terms' => '1', 'consent_email' => '1']);
        $this->assertTrue($cs->allowed('email', 'ayse@test.local'));
        $this->assertFalse($cs->allowed('sms', '05321234567'), 'işaretlenmeyen kanal onaylı sayılmaz');
        $this->assertSame('uyelik', $db->value("SELECT source FROM consents WHERE channel = 'email'"));

        // e-bülten
        $this->request('POST', '/bulten', ['email' => 'bulten@test.local', 'consent' => '1']);
        $this->assertTrue($cs->allowed('email', 'bulten@test.local'));

        // abonelikten çıkış: GET yalnızca sorar, POST kapatır
        $token = $cs->unsubscribeToken('email', 'bulten@test.local');
        $page = $this->request('GET', '/ileti-iptal/' . $token);
        $this->assertContains('durdurmak istiyor musunuz', $page->body);
        $this->assertTrue($cs->allowed('email', 'bulten@test.local'));
        $this->request('POST', '/ileti-iptal/' . $token);
        $this->assertFalse($cs->allowed('email', 'bulten@test.local'));
        $this->assertContains('geçersiz', $this->request('GET', '/ileti-iptal/' . $token . 'x')->body);
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM consent_logs'), 'her değişiklik kayıt altında');

        // panel
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/ileti-izinleri')->status);
        $this->request('POST', '/yonetim/ileti-izinleri/iys', ['iys_code' => '123456', 'brand_code' => '654321', 'username' => 'api', 'password' => 'gizli', 'active' => '1']);
        $this->assertSame('1', $app->settings()->get('iys.active'));
        $this->assertSame('gizli', $app->settings()->secret('iys.password'));
        $this->assertContains('Bilgiler kayıtlı', $this->request('GET', '/yonetim/ileti-izinleri?dene=1')->body);
        $csv = $this->request('GET', '/yonetim/ileti-izinleri/disa-aktar');
        $this->assertContains('ayse@test.local;ONAY;uyelik', $csv->body);
        $this->assertContains('bulten@test.local;RET;iptal', $csv->body);
    }

    public function testGoogleAndPlainFeeds(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $brand = $db->insert('brands', ['name' => 'Roborock', 'slug' => 'roborock', 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $with = $catalog->save(['name' => 'Süpürgeci Roborock S7 Filtre & Fırça', 'price' => 250, 'compare_price' => 300, 'stock' => 5, 'brand_id' => $brand, 'barcode' => '8691234567890',
            'description' => '<p>HEPA filtre</p><ul><li>2 adet</li></ul>']);
        $without = $catalog->save(['name' => 'Fotoğrafsız ürün', 'price' => 100, 'stock' => 5]);
        $mid = $db->insert('media', ['path' => '2026/12/test.jpg', 'original_name' => 't.jpg', 'mime' => 'image/jpeg', 'size' => 1, 'width' => 800, 'height' => 800, 'alt' => '',
            'checksum' => 'x', 'source_url' => '', 'user_id' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $db->insert('product_images', ['product_id' => $with, 'media_id' => $mid, 'alt' => '', 'sort' => 0]);
        $g = $this->request('GET', '/feed/google.xml');
        $this->assertSame(200, $g->status);
        $xml = simplexml_load_string($g->body);
        $this->assertTrue($xml !== false, 'geçerli XML');
        $this->assertContains('Filtre &amp; Fırça', $g->body);
        $this->assertContains('<g:price>300.00 TRY</g:price>', $g->body);
        $this->assertContains('<g:sale_price>250.00 TRY</g:sale_price>', $g->body);
        $this->assertContains('<g:gtin>8691234567890</g:gtin>', $g->body);
        $this->assertContains('<g:brand>Roborock</g:brand>', $g->body);
        $this->assertContains('HEPA filtre 2 adet', $g->body);
        $this->assertNotContains('Fotoğrafsız', $g->body);
        $plain = $this->request('GET', '/feed/urunler.xml');
        $this->assertTrue(simplexml_load_string($plain->body) !== false);
        $this->assertContains('<old_price>300.00</old_price>', $plain->body);
        $this->assertContains('<shipping_price>50.00</shipping_price>', $plain->body);
        $this->loginAsAdmin();
        $this->assertContains('1 ürün feed', $this->request('GET', '/yonetim/feedler')->body);
        unset($without);
    }
}
