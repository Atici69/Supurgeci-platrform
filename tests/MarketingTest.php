<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Marketing\Deals;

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
        $app->settings()->set('marketing.auto_deals', '0');   // yalnızca elle girilen fırsat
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

    public function testDealRestartButtonAndAutoRotationKeepsSectionFull(): void
    {
        $app = $this->app2();
        $this->loginAsAdmin();
        $db = $app->db();
        $s = $app->settings();
        $catalog = $app->container->get('catalog');
        $deals = $app->container->get('deals');

        // ---- tekrar başlat (otomatik sıra kapalıyken)
        $s->set('marketing.auto_deals', '0');
        $pid = $catalog->save(['name' => 'Roborock S5 Max Teker Modülü', 'price' => 1000, 'cost' => 600, 'stock' => 20, 'sort' => 1]);
        $this->assertSame(null, $deals->save(['product_id' => $pid, 'deal_price' => 900, 'starts_at' => date('Y-m-d H:i', time() - 60), 'ends_at' => date('Y-m-d H:i', time() + 3540),
            'stock_limit' => 10, 'title' => 'Akşam Fırsatı']));
        $old = (int) $db->value("SELECT id FROM deals WHERE status = 'running'");
        $db->update('deals', ['starts_at' => date('Y-m-d H:i:s', time() - 3605), 'ends_at' => date('Y-m-d H:i:s', time() - 5)], ['id' => $old]);   // 1 saatlik fırsat bitti
        $deals->tick(true);
        $this->assertSame('ended', $db->value('SELECT status FROM deals WHERE id = ?', [$old]));
        $this->assertSame(1000.0, (float) $catalog->find($pid)['price']);
        $this->assertContains('Tekrar başlat', $this->request('GET', '/yonetim/firsatlar')->body);
        $db->update('products', ['price' => 1100], ['id' => $pid]);   // bu arada fiyat değişti: indirim oranı (%10) korunur
        $this->request('POST', '/yonetim/firsatlar/' . $old . '/tekrar');
        $new = $db->first("SELECT * FROM deals WHERE status = 'running'");
        $this->assertTrue($new !== null && (int) $new['id'] !== $old, 'yeni fırsat açıldı');
        $this->assertSame($old, (int) $new['parent_id']);
        $this->assertSame(990.0, (float) $new['deal_price']);
        $this->assertSame(10, (int) $new['stock_limit']);
        $this->assertSame('Akşam Fırsatı', $new['title']);
        $this->assertSame(3600, strtotime((string) $new['ends_at']) - strtotime((string) $new['starts_at']), 'aynı süre');
        $this->assertSame(990.0, (float) $catalog->find($pid)['price']);
        $this->assertContains('zaten', (string) $deals->restart((int) $new['id']));
        $deals->cancel((int) $new['id']);
        $this->assertSame(1100.0, (float) $catalog->find($pid)['price']);

        // ---- otomatik sıra: aynı anda 2 ürün, biri bitince sıradaki
        $cat = $db->insert('categories', ['name' => 'Sarf', 'slug' => 'sarf', 'parent_id' => 0, 'description' => '', 'active' => 1, 'sort' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $b = $catalog->save(['name' => 'Yan fırça', 'price' => 500, 'cost' => 300, 'stock' => 5, 'sort' => 2]);
        $c = $catalog->save(['name' => 'Alışı girilmemiş', 'price' => 200, 'cost' => 0, 'stock' => 5, 'sort' => 3]);
        $d = $catalog->save(['name' => 'Kârı dar', 'price' => 300, 'cost' => 290, 'stock' => 5, 'sort' => 4]);
        $e = $catalog->save(['name' => 'Stokta yok', 'price' => 400, 'cost' => 100, 'stock' => 0, 'track_stock' => 1, 'sort' => 5]);
        $f = $catalog->save(['name' => 'Pasif', 'price' => 400, 'cost' => 100, 'stock' => 5, 'active' => 0, 'sort' => 6]);
        $g = $catalog->save(['name' => 'Filtre', 'price' => 800, 'cost' => 400, 'stock' => 5, 'sort' => 7, 'category_id' => $cat, 'category_ids' => [$cat]]);
        $this->request('POST', '/yonetim/firsatlar/otomatik', ['enabled' => '1', 'parallel' => '2', 'minutes' => '60', 'min_pct' => '3', 'max_pct' => '5',
            'min_margin' => '10', 'stock' => '10', 'title' => 'Saatlik fırsat']);
        $this->assertSame('1', $s->get('marketing.auto_deals'));
        $deals->tick(true);
        $auto = $db->all("SELECT * FROM deals WHERE source = 'auto' AND status = 'running' ORDER BY product_id");
        $this->assertSame([$pid, $b], array_map(fn($r) => (int) $r['product_id'], $auto), 'sırayla ilk iki uygun ürün');
        foreach ($auto as $r) {
            $orig = (float) $r['original_price'];
            $pct = (1 - (float) $r['deal_price'] / $orig) * 100;
            $this->assertTrue($pct >= 3 && $pct <= 5.5, "indirim %3-5 ($pct)");
            $this->assertSame('0.90', number_format(fmod((float) $r['deal_price'], 1), 2), ',90 ile biter');
            $this->assertSame(3600, strtotime((string) $r['ends_at']) - strtotime((string) $r['starts_at']));
            $this->assertSame(10, (int) $r['stock_limit']);
        }
        $this->assertSame(2, substr_count($this->request('GET', '/')->body, 'deal-clock'), 'ana sayfa fırsat alanı dolu');
        $stats = $deals->autoStats();
        $this->assertSame(1, $stats['no_cost']);
        $this->assertSame(4, $stats['eligible'], 'A, B, D (kârı dar ama sırada) ve G');

        // biri bitince boşluk kalmaz: sıradaki (kârı dar olan atlanır) Filtre gelir
        $first = (int) $auto[0]['id'];
        $db->update('deals', ['ends_at' => date('Y-m-d H:i:s', time() - 5)], ['id' => $first]);
        $deals->tick(true);
        $this->assertSame('ended', $db->value('SELECT status FROM deals WHERE id = ?', [$first]));
        $this->assertSame(1100.0, (float) $catalog->find($pid)['price'], 'eski fiyat geri geldi');
        $running = array_map('intval', array_column($db->all("SELECT product_id FROM deals WHERE source = 'auto' AND status = 'running' ORDER BY product_id"), 'product_id'));
        $this->assertSame([$b, $g], $running);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM deals WHERE product_id IN (?, ?, ?, ?)', [$c, $d, $e, $f]), 'uygunsuz ürünler sıraya girmez');

        // fırsat stoğu bitince de sıradaki hemen gelir; liste bitince baştan döner (ilk ürün tekrar)
        $bDeal = $db->first("SELECT * FROM deals WHERE product_id = ? AND status = 'running'", [$b]);
        $deals->finish($bDeal, 'fırsat stoğu bitti');
        $deals->tick(true);
        $running = array_map('intval', array_column($db->all("SELECT product_id FROM deals WHERE source = 'auto' AND status = 'running' ORDER BY product_id"), 'product_id'));
        $this->assertSame([$pid, $g], $running, 'en uzun süredir fırsata girmeyen ürün');

        // varsayılan: aynı anda 10 ürün; 3 ve üstü fırsat ana sayfada sağa kayan şeritte (kopyası ekran okuyucudan gizli)
        $s->set('marketing.auto_deals_parallel', Deals::AUTO_DEFAULTS['marketing.auto_deals_parallel']);
        $this->assertSame('10', $deals->autoConfig()['parallel']);
        $this->assertSame('120', Deals::AUTO_DEFAULTS['marketing.auto_deals_minutes'], 'fırsatlar 2 saat sürer');
        $this->assertSame('1', Deals::AUTO_DEFAULTS['marketing.auto_deals_no_cost'], 'alış fiyatı girilmemiş ürünler varsayılan olarak sırada');
        $this->assertSame(10, $deals->showcaseLimit(2));
        $deals->tick(true);
        $this->assertSame(3, (int) $db->value("SELECT COUNT(*) FROM deals WHERE source = 'auto' AND status = 'running'"), 'uygun 3 ürünün hepsi yayında');
        $home = $this->request('GET', '/')->body;
        $this->assertContains('deal-marquee', $home);
        $this->assertSame(18, substr_count($home, 'deal-clock'), 'şerit geniş ekranda da kesintisiz dönsün diye iki eş yarı, her yarıda 9 kart');
        $this->assertSame(15, substr_count($home, 'aria-hidden="true" data-clone'), 'kopyalar ekran okuyucudan gizli');
        // 2027-01-01: kopyalar "inert" olunca tıklanmıyordu; şeritte görünen kartların çoğu kopya
        $this->assertNotContains(' inert', $home, 'şeritteki hiçbir kart tıklamaya kapalı olmamalı');
        $strip = substr($home, (int) strpos($home, 'data-deal-strip'));
        $strip = substr($strip, 0, (int) strpos($strip, '</section>'));
        $this->assertSame(15 * 3, substr_count($strip, 'tabindex="-1"'), 'kopyalardaki iki bağlantı ve düğme Tab sırasından çıkar');
        $this->assertContains('Tümünü gör', $home);
        $this->assertContains('data-deal-prev', $home);
        $this->assertContains('data-deal-next', $home);
        // Tümünü gör: yayındaki fırsat ürünleri, başka ürün yok
        $all = $this->request('GET', '/firsatlar');
        $this->assertSame(200, $all->status);
        $this->assertContains('Filtre', $all->body);
        $this->assertContains('Yan fırça', $all->body);
        $this->assertNotContains('Kârı dar', $all->body);

        // kategori dışarıda bırakma ve alışı girilmemiş ürünler
        $this->request('POST', '/yonetim/firsatlar/otomatik', ['enabled' => '1', 'parallel' => '2', 'minutes' => '60', 'min_pct' => '3', 'max_pct' => '5',
            'min_margin' => '10', 'stock' => '10', 'title' => 'Saatlik fırsat', 'exclude' => [$cat], 'no_cost' => '1']);
        $ids = array_map(fn($r) => (int) $r['id'], $deals->autoCandidates($deals->autoConfig()));
        $this->assertTrue(!in_array($g, $ids, true), "dışarıda bırakılan kategori");
        $this->assertTrue(in_array($c, $ids, true), "alışı girilmemiş ürün de sırada");

        // panel: liste parçası ve özet
        $page = $this->request('GET', '/yonetim/firsatlar')->body;
        $this->assertContains('Otomatik fırsat sırası', $page);
        $this->assertContains('Otomatik sıra', $page);
        $this->assertSame(0, strpos(ltrim($this->request('GET', '/yonetim/firsatlar?parca=liste')->body), '<table'));

        // kapatınca yeni otomatik fırsat açılmaz
        $this->request('POST', '/yonetim/firsatlar/otomatik', ['parallel' => '2', 'minutes' => '60', 'min_pct' => '3', 'max_pct' => '5', 'min_margin' => '10', 'stock' => '10']);
        foreach ($db->all("SELECT * FROM deals WHERE status = 'running'") as $r) {
            $deals->finish($r, 'süre doldu');
        }
        $deals->tick(true);
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM deals WHERE status IN ('running', 'scheduled')"));
    }

    public function testAutoDealPriceNeverBelowCostMargin(): void
    {
        $cfg = ['min_pct' => '3', 'max_pct' => '5', 'min_margin' => '10'];
        for ($i = 0; $i < 30; $i++) {
            $p = \Sp\Modules\Marketing\Deals::autoPrice(5179.90, 3000, $cfg);
            $this->assertTrue($p !== null && $p >= 5179.90 * 0.95 - 1 && $p <= 5179.90 * 0.97);
        }
        $this->assertSame(null, \Sp\Modules\Marketing\Deals::autoPrice(300, 290, $cfg));
        $cheap = \Sp\Modules\Marketing\Deals::autoPrice(20, 0, $cfg);
        $this->assertTrue($cheap !== null && $cheap >= 19.0 && $cheap < 20, 'ucuz üründe indirim %5i aşmaz');
    }

    public function testUpgradeMovesSavedHourlySettingsToTwoHours(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $s = $app->settings();
        // 11:48 güncellemesini kurmuş site: süre panelde 60 dk kaydedilmiş, bölüm başlığı eski
        $s->set('marketing.auto_deals_minutes', '60');
        $s->set('marketing.auto_deals_title', 'Saatlik fırsat');
        $db->query("UPDATE home_sections SET title = 'Saatlik fırsat' WHERE type = 'deal'");
        $other = $db->insert('home_sections', ['type' => 'deal', 'title' => 'Akşam kampanyası', 'config' => '{}', 'sort' => 99, 'active' => 0]);
        $m = require dirname(__DIR__) . '/modules/marketing/migrations/2026_12_23_130001_deal_section_title.php';
        $m['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame('120', (string) $db->value("SELECT v FROM settings WHERE k = 'marketing.auto_deals_minutes'"));
        $this->assertSame('2 Saatlik Fırsat', (string) $db->value("SELECT v FROM settings WHERE k = 'marketing.auto_deals_title'"));
        $this->assertSame('2 Saatlik Fırsat', (string) $db->value("SELECT title FROM home_sections WHERE type = 'deal' AND id <> ?", [$other]));
        $this->assertSame('Akşam kampanyası', (string) $db->value('SELECT title FROM home_sections WHERE id = ?', [$other]), 'elle verilen başlığa dokunulmaz');
        // elle 90 dk seçildiyse korunur
        $db->query("UPDATE settings SET v = '90' WHERE k = 'marketing.auto_deals_minutes'");
        $m['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame('90', (string) $db->value("SELECT v FROM settings WHERE k = 'marketing.auto_deals_minutes'"));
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
