<?php
declare(strict_types=1);

namespace Sp\Tests;

final class StorefrontTest extends TestCase
{
    private function store(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront']);
        $c = $app->container->get('catalog');
        $cat = (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'robot-supurge'");
        $media = $app->container->get('media');
        $m = $media->storeFile($this->fakeImage()['tmp_name'], 'robot.png');
        $id = $c->save(['name' => 'Süpürgeci Test Robot S1', 'price' => 9999.9, 'compare_price' => 11999, 'category_id' => $cat, 'stock' => 5,
            'brand_id' => 0, 'featured' => 1, 'specs' => [['k' => 'Emiş', 'v' => '5000 Pa']], 'description' => '<p>Açıklama</p>',
            'options' => [['name' => 'Renk', 'values' => ['Siyah', 'Beyaz']]], 'variants' => [
                ['options' => ['Renk' => 'Siyah'], 'stock' => 2, 'price' => 0], ['options' => ['Renk' => 'Beyaz'], 'stock' => 0, 'price' => 10499]]]);
        $c->attachImage($id, (int) $m['id']);
        $c->save(['name' => 'İkinci El Robot X', 'price' => 3500, 'category_id' => $cat, 'stock' => 1, 'item_condition' => 'used']);
        $c->save(['name' => 'Tükenen Fırça', 'price' => 150, 'category_id' => $cat, 'stock' => 0]);
        return $app;
    }

    public function testHomeRendersSectionsWithoutSliders(): void
    {
        $this->store();
        $r = $this->request('GET', '/');
        $this->assertSame(200, $r->status, mb_substr(strip_tags($r->body), 0, 500));
        foreach (['Robotun için doğru parça', 'Uymazsa ücretsiz değişim', 'Robotunu sat', 'Süpürgeci Test Robot S1', 'Sık sorulan sorular', 'Kampanyaları kaçırma',
                     'application/ld+json', 'logo.svg', 'Robot Süpürgeler'] as $needle) {
            $this->assertContains($needle, $r->body);
        }
        $this->assertNotContains('Tükenen Fırça', $r->body, 'stoksuz ürün çok satan vitrininde gösterilmez');
    }

    public function testHomeTabsAreVariedAndSlidesWithoutLinkAreNotLinks(): void
    {
        $app = $this->store();
        $c = $app->container->get('catalog');
        $cat = (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'robot-supurge'");
        $brand = (int) $app->db()->insert('brands', ['name' => 'Yeedi', 'slug' => 'yeedi', 'logo_id' => 0, 'card_image_id' => 0, 'color' => '', 'description' => '',
            'active' => 1, 'featured' => 0, 'sort' => 0, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0,
            'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
        for ($i = 1; $i <= 15; $i++) {
            $c->save(['name' => 'Yeedi Mop Bezi + Deterjan - Koku ' . $i, 'price' => 600, 'category_id' => $cat, 'stock' => 1, 'brand_id' => $brand]);
        }
        for ($i = 1; $i <= 20; $i++) {
            $c->save(['name' => "Dreame Yedek Parça Model$i", 'price' => 200, 'category_id' => $cat, 'stock' => 20]);
        }
        $store = new \Sp\Modules\Storefront\Storefront($app);
        $best = $store->products('cok-satan', 10);
        $new = $store->products('yeni', 10);
        $yeedi = fn(array $rows) => count(array_filter($rows, fn($r) => str_starts_with((string) $r['name'], 'Yeedi')));
        $this->assertTrue($yeedi($best) <= 2 && $yeedi($new) <= 2, 'aynı ürünün seçenekleri vitrini doldurmaz: ' . implode(' | ', array_column($best, 'name')) . ' // ' . implode(' | ', array_column($new, 'name')));
        $this->assertTrue(count(array_intersect(array_column($best, 'id'), array_column($new, 'id'))) < 4, 'iki sekme aynı listeyi göstermez');

        $app->db()->insert('sliders', ['position' => 'hero', 'title' => 'Bağlantısız kampanya', 'subtitle' => '', 'button_text' => '', 'link' => '', 'media_id' => 0,
            'mobile_media_id' => 0, 'theme' => 'dark', 'show_text' => 1, 'active' => 1, 'sort' => 0, 'starts_at' => null, 'ends_at' => null,
            'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
        $r = $this->request('GET', '/');
        $this->assertSame(200, $r->status, mb_substr(strip_tags($r->body), 0, 300));
        $this->assertContains('Bağlantısız kampanya', $r->body);
        $this->assertNotContains('href="#"', $r->body, 'bağlantısız slider "#" adresine gitmez');
        $this->assertContains('<span class="sr-only">Favorilerim</span>', $r->body);
    }

    public function testReadySliderSetInstallsOnceWithMobileImages(): void
    {
        $app = $this->store();
        $this->loginAsAdmin();
        $r = $this->request('POST', '/yonetim/vitrin/slider/hazir-set');
        $this->assertSame(302, $r->status, mb_substr(strip_tags($r->body), 0, 300));
        $db = $app->db();
        $this->assertSame(4, (int) $db->value("SELECT COUNT(*) FROM sliders WHERE position = 'hero' AND active = 1"));
        $this->assertSame(2, (int) $db->value("SELECT COUNT(*) FROM sliders WHERE position = 'side'"));
        $this->assertSame(2, (int) $db->value("SELECT COUNT(*) FROM sliders WHERE position = 'campaign'"));
        $this->assertSame(4, (int) $db->value("SELECT COUNT(*) FROM sliders WHERE mobile_media_id > 0"), 'ana slider için telefon sürümleri hazır');
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM sliders WHERE link = '' OR show_text = 1"));
        $this->assertSame('/kampanyalar', $db->value("SELECT link FROM sliders WHERE title = 'Yılın en büyük süpürge kampanyası'"));
        // önceki sürüm hepsini ana slidera koymuştu: aynı düğme yerlerini düzeltir, çoğaltmaz
        $db->query("UPDATE sliders SET position = 'hero' WHERE id > 0");
        $db->update('sliders', ['link' => '/ozel'], ['title' => 'Yedek parçalar']);
        $this->request('POST', '/yonetim/vitrin/slider/hazir-set');
        $this->assertSame(8, (int) $db->value('SELECT COUNT(*) FROM sliders'), 'ikinci basışta tekrar eklenmez');
        $this->assertSame(2, (int) $db->value("SELECT COUNT(*) FROM sliders WHERE position = 'side'"));
        $this->assertSame('/ozel', $db->value("SELECT link FROM sliders WHERE title = 'Yedek parçalar'"), 'elle değiştirilen bağlantı korunur');
        $home = $this->request('GET', '/');
        $this->assertContains('has-mobile', $home->body);
        $this->assertContains('alt="Evinizdeki yeni güç"', $home->body);
        $this->assertContains('side-banners', $home->body);
        $this->assertContains('banner-row', $home->body);
    }

    public function testCategoryListingFiltersAndSort(): void
    {
        $this->store();
        $r = $this->request('GET', '/kategori/robot-supurgeler');
        $this->assertSame(200, $r->status);
        $this->assertContains('3 ürün', $r->body);
        $this->assertContains('Robot Süpürge', $r->body, 'alt kategori bağlantısı');
        $r = $this->request('GET', '/kategori/robot-supurgeler?kondisyon=used');
        $this->assertContains('1 ürün', $r->body);
        $this->assertContains('noindex', $r->body, 'filtreli sayfa dizine girmemeli');
        $r = $this->request('GET', '/kategori/robot-supurgeler?sirala=ucuz');
        $this->assertTrue(strpos($r->body, 'Tükenen Fırça') < strpos($r->body, 'İkinci El Robot X'));
        $this->assertSame(404, $this->request('GET', '/kategori/olmayan')->status);
    }

    public function testProductPageHasGalleryVariantsSchemaAndRelated(): void
    {
        $app = $this->store();
        $r = $this->request('GET', '/urun/supurgeci-test-robot-s1');
        $this->assertSame(200, $r->status, mb_substr(strip_tags($r->body), 0, 500));
        foreach (['"@type":"Product"', 'InStock', 'variant-data', 'Siyah', 'Beyaz', '5000 Pa', '%17 indirim', '9.999,90 TL', 'Benzer ürünler', 'rel="canonical"'] as $needle) {
            $this->assertContains($needle, $r->body);
        }
        $this->assertSame(1, (int) $app->db()->value("SELECT views FROM products WHERE slug = 'supurgeci-test-robot-s1'"));
        $this->assertSame(404, $this->request('GET', '/urun/yok')->status);
        $app->db()->query("UPDATE products SET active = 0 WHERE slug = 'supurgeci-test-robot-s1'");
        $this->assertSame(404, $this->request('GET', '/urun/supurgeci-test-robot-s1')->status, 'kapalı ürün görünmez');
    }

    public function testSearchSuggestSitemapRobotsPagesFaq(): void
    {
        $this->store();
        $r = $this->request('GET', '/ara?q=ikinci');
        $this->assertContains('İkinci El Robot X', $r->body);
        $j = json_decode($this->request('GET', '/ara/oneri?q=robot')->body, true);
        $this->assertSame(2, $j['total']);
        $sm = $this->request('GET', '/sitemap.xml');
        $this->assertContains('/urun/supurgeci-test-robot-s1', $sm->body);
        $this->assertContains('/kategori/robot-supurge', $sm->body);
        $this->assertContains('Disallow: /yonetim', $this->request('GET', '/robots.txt')->body);
        $this->assertContains('içeriği hazırlanıyor', $this->request('GET', '/sayfa/hakkimizda')->body);
        $this->assertContains('Robotum için doğru parçayı', $this->request('GET', '/sss')->body);
        foreach (['/urunler', '/kampanyalar', '/ikinci-el', '/markalar'] as $p) {
            $this->assertSame(200, $this->request('GET', $p)->status, $p);
        }
        $this->assertContains('Sayfa bulunamadı', $this->request('GET', '/yok-boyle')->body, 'tema hata sayfası');
    }

    public function testXssEscapedInSearch(): void
    {
        $this->store();
        $r = $this->request('GET', '/ara?q=' . rawurlencode('<script>alert(1)</script>'));
        $this->assertNotContains('<script>alert(1)</script>', $r->body);
        $this->assertContains('&lt;script&gt;', $r->body);
    }

    public function testAdminDesignAndPagesAndNewsletter(): void
    {
        $app = $this->store();
        $this->loginAsAdmin();
        foreach (['/yonetim/vitrin', '/yonetim/vitrin/slider/yeni', '/yonetim/sayfalar', '/yonetim/sayfalar/1', '/yonetim/sayfalar/sss', '/yonetim/ayarlar'] as $p) {
            $this->assertSame(200, $this->request('GET', $p)->status, $p);
        }
        // slider görselsiz eklenemez (sahte görsel yok)
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['title' => 'Kampanya', 'position' => 'hero', 'active' => '1']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM sliders'));
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['title' => 'Kampanya', 'position' => 'hero', 'active' => '1', 'show_text' => '1', 'link' => '/kampanyalar'], [], '',
            ['image' => $this->fakeImage(1600, 640)]);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM sliders'));
        $home = $this->request('GET', '/')->body;
        $this->assertContains('class="slider"', $home);
        $this->assertContains('slide-text', $home);
        // görselin kendi yazısı varsa: yazı üstte gösterilmez, başlık alt metin olur, slider 7:3 oranında
        $sid = (int) $app->db()->value('SELECT id FROM sliders');
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['id' => (string) $sid, 'title' => 'Yılın kampanyası', 'position' => 'hero', 'active' => '1', 'link' => '/kampanyalar']);
        $home = $this->request('GET', '/')->body;
        $this->assertContains('class="slider ratio has-mobile"', $home);
        $this->assertContains('is-image', $home);
        // mobil görsel yüklenmedi: masaüstü görselinden kare sürüm kendiliğinden hazırlandı
        $row = $app->db()->first('SELECT s.mobile_media_id, s.mobile_auto, m.width, m.height FROM sliders s JOIN media m ON m.id = s.mobile_media_id WHERE s.id = ?', [$sid]);
        $this->assertSame([1, 1080, 810], [(int) $row['mobile_auto'], (int) $row['width'], (int) $row['height']]);
        $this->assertContains('<source media="(max-width: 768px)"', $home);
        $autoId = (int) $row['mobile_media_id'];
        // masaüstü görseli değişince kendiliğinden hazırlanan mobil görsel yenilenir
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['id' => (string) $sid, 'title' => 'Yılın kampanyası', 'position' => 'hero', 'active' => '1'], [], '',
            ['image' => $this->fakeImage(1750, 750, 'yeni.png')]);
        $this->assertNotSame($autoId, (int) $app->db()->value('SELECT mobile_media_id FROM sliders WHERE id = ?', [$sid]));
        // elle yüklenen mobil görsel önceliklidir ve masaüstü değişince korunur
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['id' => (string) $sid, 'title' => 'Yılın kampanyası', 'position' => 'hero', 'active' => '1'], [], '',
            ['mobile_image' => $this->fakeImage(900, 900, 'mobil.png')]);
        $manual = (int) $app->db()->value('SELECT mobile_media_id FROM sliders WHERE id = ?', [$sid]);
        $this->assertSame(0, (int) $app->db()->value('SELECT mobile_auto FROM sliders WHERE id = ?', [$sid]));
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['id' => (string) $sid, 'title' => 'Yılın kampanyası', 'position' => 'hero', 'active' => '1'], [], '',
            ['image' => $this->fakeImage(1750, 750, 'baska.png')]);
        $this->assertSame($manual, (int) $app->db()->value('SELECT mobile_media_id FROM sliders WHERE id = ?', [$sid]));
        // "kendiliğinden hazırlansın" seçilirse yeniden üretilir
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['id' => (string) $sid, 'title' => 'Yılın kampanyası', 'position' => 'hero', 'active' => '1', 'mobile_reset' => '1']);
        $this->assertSame(1, (int) $app->db()->value('SELECT mobile_auto FROM sliders WHERE id = ?', [$sid]));
        $this->assertNotSame($manual, (int) $app->db()->value('SELECT mobile_media_id FROM sliders WHERE id = ?', [$sid]));
        // güncellemeden önce eklenmiş, mobil görseli olmayan slider: vitrin açılınca hazırlanır
        $app->db()->update('sliders', ['mobile_media_id' => 0, 'mobile_auto' => 0], ['id' => $sid]);
        $this->request('GET', '/yonetim/vitrin');
        $this->assertTrue((int) $app->db()->value('SELECT mobile_media_id FROM sliders WHERE id = ?', [$sid]) > 0, 'eksik mobil görsel tamamlanır');
        $home = $this->request('GET', '/')->body;
        $this->assertContains('alt="Yılın kampanyası"', $home);
        $this->assertFalse(str_contains($home, 'slide-text'), 'görsel yazılı slider üstüne metin basılmamalı');
        // başlıksız slider kaydedilmez
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['id' => (string) $sid, 'title' => '', 'position' => 'hero', 'active' => '1']);
        $this->assertSame('Yılın kampanyası', $app->db()->value('SELECT title FROM sliders WHERE id = ?', [$sid]));
        // dış bağlantı reddedilir
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['title' => 'Kötü', 'link' => 'https://kotu.site', 'position' => 'hero'], [], '', ['image' => $this->fakeImage(800, 300)]);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM sliders'));
        // sayfa düzenleme
        $this->request('POST', '/yonetim/sayfalar/kaydet', ['id' => '1', 'title' => 'Hakkımızda', 'slug' => 'hakkimizda', 'body' => '<p>Biz Süpürgeci\'yiz</p><script>x</script>', 'active' => '1', 'footer_group' => 'kurumsal']);
        $body = $this->request('GET', '/sayfa/hakkimizda')->body;
        $this->assertContains("Biz Süpürgeci'yiz", html_entity_decode($body, ENT_QUOTES));
        $this->assertNotContains('<script>x</script>', $body);
        // bülten
        $this->app->auth()->logout();
        $this->request('POST', '/bulten', ['email' => 'Musteri@Ornek.com', 'consent' => '1']);
        $this->request('POST', '/bulten', ['email' => 'musteri@ornek.com', 'consent' => '1']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM newsletter_subscribers'));
    }

    /** Dosyalar güncellenip veritabanı güncellemesi uygulanmadıysa Vitrin yine açılır, panel uyarır. */
    public function testSliderScreenWorksBeforeDatabaseUpdate(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront']);
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['title' => 'Kampanya', 'position' => 'hero', 'active' => '1'], [], '', ['image' => $this->fakeImage(1600, 640)]);
        // güncellemeden önceki durum: sütun ve migration kaydı yok
        $app->db()->query('ALTER TABLE sliders DROP COLUMN mobile_auto');
        $app->db()->query("DELETE FROM migrations WHERE name = '2026_12_20_240001_slider_mobile_auto'");
        $app->db()->query('UPDATE sliders SET mobile_media_id = 0 WHERE id > 0');
        $page = $this->request('GET', '/yonetim/vitrin');
        $this->assertSame(200, $page->status, 'Vitrin açılmalı');
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['title' => 'İkinci', 'position' => 'hero', 'active' => '1'], [], '', ['image' => $this->fakeImage(1500, 640)]);
        $this->assertSame(2, (int) $app->db()->value('SELECT COUNT(*) FROM sliders'), 'slider yine kaydedilir');
        $this->assertSame(200, $this->request('GET', '/')->status);
        $dash = $this->request('GET', '/yonetim')->body;
        $this->assertContains('Veritabanı güncellemesi bekliyor', $dash);
        // güncelleme uygulanınca özellik çalışır
        $this->request('POST', '/yonetim/moduller/guncelle');
        $this->request('GET', '/yonetim/vitrin');
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM sliders WHERE mobile_media_id = 0'), 'eksik mobil görseller tamamlandı');
        $this->assertNotContains('Veritabanı güncellemesi bekliyor', $this->request('GET', '/yonetim')->body);
    }

    /** Boş bırakılan isteğe bağlı dosya alanı (tarayıcı kod 4 gönderir) hata mesajı üretmez. */
    public function testEmptyOptionalFileFieldIsIgnored(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront']);
        $this->loginAsAdmin();
        $empty = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];
        $this->request('POST', '/yonetim/vitrin/slider/kaydet', ['title' => 'Kampanya', 'position' => 'hero', 'active' => '1'], [], '',
            ['image' => $this->fakeImage(1600, 640), 'mobile_image' => $empty]);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM sliders'));
        $page = $this->request('GET', '/yonetim/vitrin')->body;
        $this->assertContains('Slider kaydedildi', $page);
        $this->assertNotContains('Dosya yüklenemedi', $page);
        $this->assertSame([], \Sp\Modules\Media\MediaController::normalizeFiles($empty));
    }

    public function testMenuOrdersDevicesFirstAndSkipsSingleBranchRoots(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront']);
        $db = $app->db();
        $cat = fn(string $name, int $parent = 0) => $db->insert('categories', ['parent_id' => $parent, 'name' => $name, 'slug' => slugify($name),
            'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $ev = $cat('Ev Aletleri & Yaşam');
        $cam = $cat('Cam Silme Robotu', $cat('Süpürgeler', $ev));
        $parts = $cat('Dyson Süpürge Yedek Parçaları');
        $catalog = $app->container->get('catalog');
        foreach ([[$cam, 'Ecovacs Winbot Cam Silme Robotu'], [$parts, 'Dyson V8 Uyumlu Filtre'],
                  [(int) $db->value("SELECT id FROM categories WHERE slug = 'robot-supurgeler'"), 'Roborock S8 Robot Süpürge']] as [$cid, $name]) {
            $catalog->save(['name' => $name, 'price' => 100, 'stock' => 1, 'category_id' => $cid]);
        }
        $catalog->flush();
        $names = array_column($app->container->get('storefront')->menu(), 'name');
        $this->assertSame('Robot Süpürgeler', $names[0], json_encode($names, JSON_UNESCAPED_UNICODE));
        $this->assertTrue(in_array('Cam Silme Robotu', $names, true));
        $this->assertFalse(in_array('Ev Aletleri & Yaşam', $names, true), 'tek kollu boş dalın kökü yerine ürünlerin durduğu kategori');
        $this->assertTrue(array_search('Cam Silme Robotu', $names, true) < array_search('Dyson Süpürge Yedek Parçaları', $names, true), 'cihazlar parçalardan önce');
    }

    public function testMaintenanceMode(): void
    {
        $app = $this->store();
        $app->settings()->set('site.maintenance', '1');
        $r = $this->request('GET', '/');
        $this->assertSame(503, $r->status);
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/')->status, 'yönetici bakımda da görür');
    }
}
