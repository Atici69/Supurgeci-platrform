<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Modules\Buyback\Buyback;

final class BuybackTest extends TestCase
{
    private function app2(): App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'buyback']);
    }

    private function bb(App $app): Buyback
    {
        return $app->container->get('buyback');
    }

    private function s7(App $app, float $price = 35000): int
    {
        $db = $app->db();
        $bid = (int) $db->value("SELECT id FROM bb_brands WHERE slug = 'roborock'");
        $mid = (int) $db->value("SELECT id FROM bb_models WHERE brand_id = ? AND name = 'S7'", [$bid]);
        $this->assertTrue($mid > 0, 'başlangıç listesinde Roborock S7 olmalı');
        $db->update('bb_models', ['new_price' => $price, 'price_source' => 'test', 'price_date' => date('Y-m-d')], ['id' => $mid]);
        return $mid;
    }

    private function post(array $extra = []): array
    {
        return $extra + ['condition' => 'good', 'options' => ['box', 'invoice'], 'name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.local', 'phone' => '0532 000 00 00',
            'city' => 'İstanbul', 'accept_kvkk' => '1'];
    }

    public function testSeedAndEstimate(): void
    {
        $app = $this->app2();
        $this->assertTrue((int) $app->db()->value('SELECT COUNT(*) FROM bb_models') > 100, 'geniş başlangıç listesi');
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM bb_models WHERE new_price > 0'), 'tahmini fiyat uydurulmaz');
        $this->assertSame(0, $this->bb($app)->seed(), 'ikinci kez eklenmez');
        // Yakup'un kuralı: iyi %40, orta %35, kötü %30; aralık üst sınırın 5 puan altından başlar
        $e = $this->bb($app)->estimate(35000, 'good', []);
        $this->assertSame(12250.0, $e['min']);
        $this->assertSame(14000.0, $e['max']);
        $this->assertSame(40.0, $e['percent']);
        $f = $this->bb($app)->estimate(10000, 'fair', []);
        $this->assertSame([3000.0, 3500.0], [$f['min'], $f['max']]);
        $k = $this->bb($app)->estimate(10000, 'poor', []);
        $this->assertSame([2500.0, 3000.0], [$k['min'], $k['max']]);
        $this->assertSame(null, $this->bb($app)->estimate(0, 'good', []), 'sıfır fiyatı yoksa aralık yok');
        $this->assertSame(40.0, $this->bb($app)->estimate(35000, 'good', ['box', 'invoice'], (int) date('Y') - 6)['percent'], 'eski artı seçenekler ve yaş etkisiz');
        // her eksiklik 2 puan düşürür: iki eksiklik 40 → 36
        $d = $this->bb($app)->estimate(35000, 'good', ['no_box', 'water_tank']);
        $this->assertSame(36.0, $d['percent']);
        $this->assertSame([10750.0, 12500.0], [$d['min'], $d['max']]);
        $this->assertSame(8, count(array_filter($this->bb($app)->policy()['options'], fn($o) => !empty($o['quick']))), '8 eksiklik sorusu');
        $this->assertSame(null, $this->bb($app)->estimate(35000, 'very_good', []), 'eski durum artık yok');
        $this->assertSame('Çok iyi', $this->bb($app)->conditionLabel('very_good'), 'eski talepte ad görünür');
        // panelden oran değişir
        $app->settings()->set('buyback.policy', json_encode(['conditions' => ['good' => ['percent' => 30]], 'range_percent' => 5]));
        $e = $this->bb($app)->estimate(35000, 'good', ['box', 'invoice']);
        $this->assertSame(30.0, $e['percent']);
    }

    public function testFormSubmitAndTracking(): void
    {
        $app = $this->app2();
        $mid = $this->s7($app);
        $form = $this->request('GET', '/robotunu-sat');
        $this->assertSame(200, $form->status);
        $this->assertContains('Roborock', $form->body);
        $this->assertContains('bağlayıcı değildir', $form->body);
        $this->assertContains('Robotumu göndermek istiyorum', $form->body);
        $this->assertContains('Su haznesi kırık ya da yok', $form->body);
        $this->assertNotContains('Çok iyi', $form->body, 'formda üç durum var');
        $r = $this->request('POST', '/robotunu-sat', $this->post(['model_id' => (string) $mid]));
        $this->assertSame(302, $r->status);
        $req = $app->db()->first('SELECT * FROM bb_requests ORDER BY id DESC LIMIT 1');
        $this->assertSame(12250.0, (float) $req['offer_min']);
        $this->assertSame(14000.0, (float) $req['offer_max']);
        $this->assertContains('/robotunu-sat/talep/' . $req['token'], (string) ($r->headers['Location'] ?? ''));
        $page = $this->request('GET', '/robotunu-sat/talep/' . $req['token']);
        $this->assertContains('Tahmini teklif', $page->body);
        $this->assertContains('bağlayıcı değildir', $page->body);
        $mails = $app->mailer()->sent;
        $this->assertTrue((bool) array_filter($mails, fn($m) => $m['to'] === 'ayse@ornek.local' && str_contains($m['html'], 'bağlayıcı değildir')), 'müşteri e-postasında tahmini olduğu yazar');
        $this->assertSame(404, $this->request('GET', '/robotunu-sat/talep/' . str_repeat('a', 32))->status);
        // listede olmayan model: talep alınır, aralık hesaplanmaz
        $this->request('POST', '/robotunu-sat', $this->post(['model_id' => '', 'brand_text' => 'Bilinmeyen Marka', 'model_text' => 'X1']));
        $req2 = $app->db()->first('SELECT * FROM bb_requests ORDER BY id DESC LIMIT 1');
        $this->assertSame('Bilinmeyen Marka', $req2['brand_text']);
        $this->assertSame(0.0, (float) $req2['offer_max']);
        // eksik alan
        $this->request('POST', '/robotunu-sat', $this->post(['model_id' => (string) $mid, 'accept_kvkk' => '']));
        $this->assertSame(2, (int) $app->db()->value('SELECT COUNT(*) FROM bb_requests'));
    }

    public function testUploadsAreCheckedAndResized(): void
    {
        $app = $this->app2();
        $mid = $this->s7($app);
        $app->settings()->set('buyback.limits', json_encode(['max_photos' => 2, 'photo_mb' => 5, 'photo_px' => 800, 'max_videos' => 1, 'video_mb' => 1]));
        $img = $this->fakeImage(2400, 1800, 'robot.png');
        $this->request('POST', '/robotunu-sat', $this->post(['model_id' => (string) $mid]), [], '', ['photos' => ['name' => [$img['name']], 'type' => ['image/png'],
            'tmp_name' => [$img['tmp_name']], 'error' => [0], 'size' => [$img['size']]]]);
        $req = $app->db()->first('SELECT * FROM bb_requests ORDER BY id DESC LIMIT 1');
        $files = $this->bb($app)->files((int) $req['id']);
        $this->assertSame(1, count($files));
        $f = $this->bb($app)->filePath((int) $files[0]['id']);
        [$w, $h, $type] = getimagesize($f['abs']);
        $this->assertSame(800, $w, 'uzun kenar 800 piksele küçültülür');
        $this->assertSame(IMAGETYPE_JPEG, $type);
        $this->assertFalse(str_contains($f['abs'], '/public/'), 'web klasörüne konmaz');
        // çok fazla fotoğraf
        $a = $this->fakeImage(100, 100, 'a.png');
        $b = $this->fakeImage(100, 100, 'b.png');
        $c = $this->fakeImage(100, 100, 'c.png');
        $three = ['name' => ['a.png', 'b.png', 'c.png'], 'type' => ['image/png', 'image/png', 'image/png'], 'tmp_name' => [$a['tmp_name'], $b['tmp_name'], $c['tmp_name']],
            'error' => [0, 0, 0], 'size' => [$a['size'], $b['size'], $c['size']]];
        $res = $this->bb($app)->checkFiles(['photos' => $three]);
        $this->assertContains('En fazla 2 fotoğraf', (string) $res['error']);
        // fotoğraf diye gönderilen metin dosyası
        $fake = sys_get_temp_dir() . '/bb-sahte-' . bin2hex(random_bytes(4)) . '.jpg';
        file_put_contents($fake, '<?php echo 1;');
        $res = $this->bb($app)->checkFiles(['photos' => ['name' => 'sahte.jpg', 'type' => 'image/jpeg', 'tmp_name' => $fake, 'error' => 0, 'size' => filesize($fake)]]);
        $this->assertContains('JPG, PNG', (string) $res['error']);
        // sınırı aşan video
        $res = $this->bb($app)->checkFiles(['videos' => ['name' => 'v.mp4', 'type' => 'video/mp4', 'tmp_name' => $fake, 'error' => 0, 'size' => 2 * 1024 * 1024]]);
        $this->assertContains('en fazla 1 MB', (string) $res['error']);
        $res = $this->bb($app)->checkFiles(['videos' => ['name' => 'v.mp4', 'type' => 'video/mp4', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]]);
        $this->assertContains('en fazla 1 MB', (string) $res['error'], 'sunucu sınırına takılan dosya da anlaşılır mesaj verir');
    }

    public function testAdminFlowAndImport(): void
    {
        $app = $this->app2();
        $mid = $this->s7($app);
        $this->request('POST', '/robotunu-sat', $this->post(['model_id' => (string) $mid]));
        $req = $app->db()->first('SELECT * FROM bb_requests ORDER BY id DESC LIMIT 1');
        $this->assertSame(302, $this->request('GET', '/yonetim/robotunu-sat')->status, 'girişsiz panel kapalı');
        $this->loginAsAdmin();
        $list = $this->request('GET', '/yonetim/robotunu-sat');
        $this->assertSame(200, $list->status);
        $this->assertContains('Roborock S7', $list->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/robotunu-sat/talep/' . $req['id'])->status);
        $this->assertSame(200, $this->request('GET', '/yonetim/robotunu-sat/modeller')->status);
        $this->assertSame(200, $this->request('GET', '/yonetim/robotunu-sat/ayarlar')->status);
        // net teklif ve müşteri kabulü
        $this->request('POST', '/yonetim/robotunu-sat/talep/' . $req['id'], ['status' => 'offered', 'offer_min' => '13.000', 'offer_max' => '15.000', 'final_price' => '', 'admin_note' => '', 'notify' => '1']);
        $this->assertSame('offered', $app->db()->value('SELECT status FROM bb_requests WHERE id = ?', [$req['id']]));
        $this->request('POST', '/robotunu-sat/talep/' . $req['token'], ['answer' => 'accept']);
        $this->assertSame('accepted', $app->db()->value('SELECT status FROM bb_requests WHERE id = ?', [$req['id']]));
        $this->request('POST', '/yonetim/robotunu-sat/talep/' . $req['id'], ['status' => 'inspected', 'offer_min' => '13.000', 'offer_max' => '15.000', 'final_price' => '14.250', 'admin_note' => 'temiz', 'notify' => '1']);
        $this->assertSame(14250.0, (float) $app->db()->value('SELECT final_price FROM bb_requests WHERE id = ?', [$req['id']]));
        $this->assertContains('14.250', $this->request('GET', '/robotunu-sat/talep/' . $req['token'])->body);
        // CSV ile fiyat aktarımı: yeni marka, yeni model ve var olan modelin fiyatı
        $csv = sys_get_temp_dir() . '/bb-modeller-' . bin2hex(random_bytes(4)) . '.csv';
        file_put_contents($csv, "\xEF\xBB\xBFMarka;Model;Sıfır fiyatı;Çıkış yılı;Kaynak;Tarih\nRoborock;S7;36.500;2021;Marka mağazası;15.12.2026\nYeni Marka;Z9;12.000;2025;Mağaza;\n;eksik;;;;\n");
        $rows = \Sp\Modules\Buyback\AdminController::readSheet($csv, 'csv');
        $res = $this->bb($app)->importRows($rows);
        $this->assertSame(1, $res['added']);
        $this->assertSame(1, $res['updated']);
        $this->assertSame(1, count($res['errors']));
        $m = $app->db()->first('SELECT * FROM bb_models WHERE id = ?', [$mid]);
        $this->assertSame(36500.0, (float) $m['new_price']);
        $this->assertSame('2026-12-15', (string) $m['price_date']);
        $this->assertSame(2021, (int) $m['release_year']);
        $export = $this->request('GET', '/yonetim/robotunu-sat/modeller/disari-aktar');
        $this->assertContains('"Roborock";"S7";"36500"', $export->body);
        // politika kaydı
        $this->request('POST', '/yonetim/robotunu-sat/ayarlar', ['cond_good' => '32', 'range_percent' => '6', 'lim_max_photos' => '4', 'lim_video_mb' => '40']);
        $this->assertSame(32.0, (float) $this->bb($app)->policy()['conditions']['good']['percent']);
        $this->assertSame(4, $this->bb($app)->limits()['max_photos']);
        $this->assertSame(40, $this->bb($app)->limits()['video_mb']);
    }

    public function testSavedPolicyMovesToNewRule(): void
    {
        $app = $this->app2();
        $app->settings()->set('buyback.policy', json_encode(['conditions' => ['very_good' => ['percent' => 38], 'good' => ['percent' => 34], 'fair' => ['percent' => 27], 'poor' => ['percent' => 15]],
            'options' => ['box' => ['points' => 3]], 'range_percent' => 7, 'age_points_per_year' => 2, 'round_to' => 250]));
        $mig = require SP_ROOT . '/modules/buyback/migrations/2026_12_21_210001_simple_pricing.php';
        $mig['up'](new \Sp\Core\Database\Schema($app->db()));
        $p = json_decode((string) $app->db()->value("SELECT v FROM settings WHERE k = 'buyback.policy'"), true);
        $this->assertSame(40, $p['conditions']['good']['percent']);
        $this->assertSame(35, $p['conditions']['fair']['percent']);
        $this->assertSame(30, $p['conditions']['poor']['percent']);
        $this->assertSame(0, $p['options']['box']['points']);
        $this->assertSame(5, $p['range_percent']);
        $this->assertSame(250, $p['round_to'], 'diğer ayarlar korunur');
        $mig2 = require SP_ROOT . '/modules/buyback/migrations/2026_12_21_220001_quick_options.php';
        $mig2['up'](new \Sp\Core\Database\Schema($app->db()));
        $p = json_decode((string) $app->db()->value("SELECT v FROM settings WHERE k = 'buyback.policy'"), true);
        $this->assertSame(-2, $p['options']['water_tank']['points']);
        $this->assertSame(0, $p['options']['box']['points']);
        $app->settings()->set('buyback.policy', json_encode($p));
        $this->assertSame(38.0, $this->bb($app)->estimate(10000, 'good', ['damaged'])['percent'], 'kayıtlı ayarla da eksiklik düşer');
    }

    public function testMarketPricesFillOnlyEmptyModels(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $bid = (int) $db->value("SELECT id FROM bb_brands WHERE name = 'Roborock'");
        $db->update('bb_models', ['new_price' => 30000], ['brand_id' => $bid, 'name' => 'Q8 Max']);   // elle girilmiş fiyat
        $mig = require SP_ROOT . '/modules/buyback/migrations/2026_12_21_220002_market_prices.php';
        $mig['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame(30000.0, (float) $db->value("SELECT new_price FROM bb_models WHERE brand_id = ? AND name = 'Q8 Max'", [$bid]), 'elle girilen fiyat korunur');
        $this->assertSame(22252.44, (float) $db->value("SELECT new_price FROM bb_models WHERE brand_id = ? AND name = 'Q7 Max'", [$bid]));
        $this->assertSame(0.0, (float) $db->value("SELECT new_price FROM bb_models WHERE brand_id = ? AND name = 'S7'", [$bid]), 'eski model boş kalır');
        $this->assertTrue((int) $db->value('SELECT COUNT(*) FROM bb_models WHERE new_price > 0') >= 35);
    }
}
