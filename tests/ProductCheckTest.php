<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Catalog\CategoryAudit;
use Sp\Modules\Catalog\PriceAudit;

final class ProductCheckTest extends TestCase
{
    private function cat(\Sp\Core\App $app, string $name, int $parent = 0): int
    {
        $now = $app->db()->now();
        $id = $app->db()->insert('categories', ['parent_id' => $parent, 'name' => $name, 'slug' => $app->container->get('catalog')->uniqueSlug('categories', slugify($name, 'k')),
            'description' => '', 'image_id' => 0, 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0,
            'created_at' => $now, 'updated_at' => $now]);
        $app->container->get('catalog')->flush();
        return $id;
    }

    private function product(\Sp\Core\App $app, string $name, int $cat, float $price = 1000, string $barcode = ''): int
    {
        return $app->container->get('catalog')->save(['name' => $name, 'price' => $price, 'category_id' => $cat, 'barcode' => $barcode, 'active' => 1, 'stock' => 5, 'track_stock' => 1]);
    }

    public function testTypeDetection(): void
    {
        $this->assertSame('dikey', CategoryAudit::type('Süpürgeci DYSON V15s Detect Submarine Islak Kuru Şarjlı Dikey Süpürge'));
        $this->assertSame('islak', CategoryAudit::type('Süpürgeci DREAME T16 Heat Islak ve Kuru Süpürge'));
        $this->assertSame('dikey', CategoryAudit::type('Süpürgeci KOENIC Pratik Kablolu Dikey Süpürge KCVC 8015'));
        $this->assertSame('robot', CategoryAudit::type('ROBOROCK Qrevo L Pro İstasyonlu Robot Süpürge Beyaz'));
        $this->assertSame('part', CategoryAudit::type('Roborock S7 Robot Süpürge Uyumlu Yan Fırça'));
        $this->assertSame('batarya', CategoryAudit::type('Xiaomi S12 Robot Süpürge Bataryası'));
        $this->assertSame('el', CategoryAudit::type('Philips Şarjlı El Süpürgesi'));
        $this->assertSame(['XC7043/01'], PriceAudit::modelCodes('PHILIPS XC7043/01 Şarjlı Dikey Süpürge 7000Pa'));
        // canlıda yanlış robot sayılan aksesuar ve parçalar
        foreach (['Süpürgeci Robot Süpürge Çizik Önleyici Silikon Tampon', 'Süpürgeci Robot Süpürge Kapı Eşik Rampası 3cm - Gri',
            'Süpürgeci 360 Vacuum Mop Cleaner S9 Robot Süpürge Ana Fırça', 'Süpürgeci 360 Vacuum Mop Cleaner S9 Robot Süpürge Hepa Filtre',
            'Süpürgeci 360 Vacuum Mop Cleaner S9 Robot Süpürge Mop Bezi', 'Süpürgeci Dyson V8 Şarjlı Süpürge Motor Filtresi'] as $n) {
            $this->assertSame('part', CategoryAudit::type($n), $n);
        }
        $this->assertSame('robot', CategoryAudit::type('XIAOMI Robot Vacuum X20+ Robot Süpürge ve Paspas Lazer Sensörlü'));
        // canlıda Ev Aletleri'nde kalan cihazlar: adında aksesuar geçse de sonda cihaz adı var
        foreach (['Süpürgeci PHILIPS 7000 Serisi Aqua 25.2 V Kablosuz PowerCyclone 12 TriActive Başlık XC7053/01 Şarjlı Dikey Süpürge Siyah',
            'Süpürgeci SHARK PowerDetect Clean&Empty Auto-Empty Sistemli PetBaşlıklı Ekstra Batarya IP3257EUT Şarjlı Dikey Süpürge Gri',
            'Süpürgeci FAKIR Vion Flex Şarj İstasyonu ve Şarjlı Dikey Süpürge Bej',
            'Süpürgeci PİRANTECH ES-330 Pro Katlanabilir Boru Hepa Filtre Şarjlı Dikey Süpürge Beyaz',
            'Süpürgeci ARNICA SUPURGEC E-MAX ROSE SARJLI DIK SUPURGE Şarj Edilebilir Süpürge Rose/Siyah',
            'Süpürgeci MIELE Triflex HX3 Kedi ve Köpek Tüyleri İçin Şarjlı Dikey Süpürge'] as $n) {
            $this->assertSame('dikey', CategoryAudit::type($n), $n);
        }
        $this->assertSame('islak', CategoryAudit::type('Süpürgeci BOSCH BHF61BM Serie 6, OneFlow, Zemin Yıkama Makinesi'));
        $this->assertSame('islak', CategoryAudit::type('Süpürgeci SHARK HydroVac Pro Islak&Kuru Şarjlı Silme ve Süpürme Makinesi Koyu Gri'));
        $this->assertSame('dikey', CategoryAudit::type('Süpürgeci ELECTROLUX EP71B14WET Şarjlı Dikey Moplu Süpürge'));
        $this->assertSame('cam', CategoryAudit::type('Süpürgeci ECOVACS Winbot Mini Cam Silme Robotu'));
        $this->assertSame('dikey', CategoryAudit::type('DYSON V15 Detect Absolute Kablosuz Dikey Süpürge HEPA Filtreli'));
    }

    public function testBatteryGoesToBrandCategoryNotOtherModel(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $bat = $this->cat($app, 'Robot Süpürge Bataryaları');
        $dreame = $this->cat($app, 'Dreame Batarya', $bat);
        $l10s = $this->cat($app, 'Dreame Bot L10S Ultra Batarya', $dreame);
        $vestel = $this->cat($app, 'Vestel Batarya', $bat);
        $vbot = $this->cat($app, 'V-Bot Pro B Batarya', $vestel);
        $parts = $this->cat($app, 'Robot Süpürge Yedek Parçaları');
        $dreameParts = $this->cat($app, 'Dreame Robot Süpürge Yedek Parçaları', $parts);
        $fr = $this->product($app, 'Süpürgeci Dreame Bot D10S Robot Süpürge Uyumlu Batarya 5200 mAh - Muadil Ürün', $dreameParts);
        $fl = $this->product($app, 'Süpürgeci Dreame Bot L10S Ultra Robot Süpürge Uyumlu Batarya 5200 mAh', $dreameParts);
        $fv = $this->product($app, 'Süpürgeci V-Bot Pro B Robot Süpürge Uyumlu Batarya 5200 mAh - Muadil Ürün', $vestel);
        foreach (['Ana Fırça', 'Yan Fırça', 'Hepa Filtre', 'Mop Bezi', 'Toz Torbası', 'Tekerlek', 'Tampon', 'Sensör', 'Hazne', 'Kapak', 'Pedi', 'Conta'] as $part) {
            $this->product($app, 'Süpürgeci Dreame Bot D9 Robot Süpürge ' . $part, $dreameParts);
        }
        $to = [];
        foreach ((new CategoryAudit($app))->suggestions() as $s) {
            $to[$s['id']] = $s['to'];
        }
        $this->assertSame($dreame, $to[$fr] ?? 0, 'D10S bataryası L10S değil, Dreame Batarya');
        $this->assertSame($l10s, $to[$fl] ?? 0, 'L10S bataryası kendi modeline');
        $this->assertFalse(isset($to[$fv]), 'aynı marka dalı içinde taşınmaz');
    }

    public function testAppliancesMoveToOwnCategoriesAndEmptyBranchHides(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $db = $app->db();
        $ev = $this->cat($app, 'Ev Aletleri & Yaşam');
        $sup = $this->cat($app, 'Süpürgeler', $ev);
        $dik = $this->cat($app, 'Dikey Süpürge', $sup);
        $robotSrc = $this->cat($app, 'Robot Süpürge', $sup);
        $p1 = $this->product($app, 'Süpürgeci DYSON V15s Detect Submarine Islak Kuru Şarjlı Dikey Süpürge', $dik);
        $p2 = $this->product($app, 'Süpürgeci KOENIC Kablolu Dikey Süpürge KCVC 8015', $dik);
        $p3 = $this->product($app, 'Süpürgeci DREAME T16 Heat Islak ve Kuru Süpürge', $dik);
        $p4 = $this->product($app, 'Süpürgeci ROBOROCK Qrevo L Pro İstasyonlu Robot Süpürge', $robotSrc);
        $p5 = $this->product($app, 'Süpürgeci MOVA P50 Robot Süpürge Beyaz', $robotSrc);
        // zaten doğru yerde olan dokunulmaz
        $ok = $this->product($app, 'Roborock S8 Robot Süpürge', (int) $db->value("SELECT id FROM categories WHERE slug = 'robot-supurgeler'"));

        // menüde şu an tedarikçi dalı görünür (tek kollu kökün yerine dalın ilk çatallanan kategorisi: Süpürgeler)
        $menu = array_column($app->container->get('storefront')->menu(), 'name');
        $this->assertTrue(in_array('Süpürgeler', $menu, true), json_encode($menu, JSON_UNESCAPED_UNICODE));

        $audit = new CategoryAudit($app);
        $by = [];
        foreach ($audit->suggestions() as $s) {
            $by[$s['id']] = $db->value('SELECT slug FROM categories WHERE id = ?', [$s['to']]);
        }
        $this->assertSame('kablosuz-dikey-supurge', $by[$p1] ?? null, 'şarjlı dikey');
        $this->assertSame('dikey-supurgeler', $by[$p2] ?? null, 'kablolu dikey');
        $this->assertSame('islak-kuru-supurge', $by[$p3] ?? null, 'ıslak-kuru dikeylerin altında');
        $this->assertSame('istasyonlu-robot-supurge', $by[$p4] ?? null);
        $this->assertSame('robot-supurgeler', $by[$p5] ?? null);
        $this->assertFalse(isset($by[$ok]), 'doğru yerdeki ürün önerilmez');

        // panel sayfası ve "hepsini taşı"
        $this->loginAsAdmin();
        $r = $this->request('GET', '/yonetim/urun-kontrol');
        $this->assertSame(200, $r->status, mb_substr(strip_tags($r->body), 0, 300));
        $this->assertContains('Hepsini taşı (5)', $r->body);
        $r = $this->request('POST', '/yonetim/urun-kontrol/kategori', ['all' => '1']);
        $this->assertSame(302, $r->status);
        $this->assertSame(0, count((new CategoryAudit($app))->suggestions()), 'ikinci denetimde öneri kalmaz');
        $app->cache()->flush('catalog.');
        $menu = array_column($app->container->get('storefront')->menu(), 'name');
        $this->assertFalse(in_array('Ev Aletleri & Yaşam', $menu, true) || in_array('Süpürgeler', $menu, true), 'boşalan tedarikçi dalı menüden kalkar');
        $this->assertTrue((int) $db->value('SELECT COUNT(*) FROM categories WHERE id = ?', [$ev]) === 1, 'kategori silinmez');

        // ana sayfadaki iki büyük kart
        $big = $app->container->get('storefront')->bigCategories();
        $this->assertSame(['Robot Süpürgeler', 'Dikey Süpürgeler'], array_column($big, 'name'));
        $this->assertSame(3, $big[1]['product_count']);
        $tiles = array_column($app->container->get('storefront')->categoryTiles(), 'slug');
        $this->assertFalse(in_array('robot-supurgeler', $tiles, true), 'küçük kutularda tekrar etmez');
    }

    public function testPartsGoToTheirBrandAndRepeatedPathsAreRepaired(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog']);
        $db = $app->db();
        $root = $this->cat($app, 'Robot Süpürge Yedek Parçaları');
        $xi = $this->cat($app, 'Xiaomi Robot Süpürge Yedek Parçaları', $root);
        $rr = $this->cat($app, 'Roborock Robot Süpürge Yedek Parçaları', $root);
        $wrong = $this->product($app, 'Roborock S7 Robot Süpürge Uyumlu Yan Fırça', $xi);
        $right = $this->product($app, 'Xiaomi Mi Robot Vacuum Uyumlu Ana Fırça', $xi);
        // "Dyson > DC Serisi > DC28c > Dyson > DC Serisi": tekrar eden yol
        $d1 = $this->cat($app, 'Dyson Süpürge Yedek Parçaları');
        $d2 = $this->cat($app, 'Dyson DC Serisi Süpürge Yedek Parçaları', $d1);
        $d3 = $this->cat($app, 'Dyson DC28c Süpürge Yedek Parçaları', $d2);
        $d4 = $this->cat($app, 'Dyson Süpürge Yedek Parçaları', $d3);
        $d5 = $this->cat($app, 'Dyson DC Serisi Süpürge Yedek Parçaları', $d4);
        $filter = $this->product($app, 'Dyson DC28c Süpürge Uyumlu Ön Motor Filtresi', $d5);

        $audit = new CategoryAudit($app);
        $this->assertSame($d3, $audit->repeatedPathTarget($d5));
        $this->assertSame(0, $audit->repeatedPathTarget($d3));
        $by = array_column($audit->suggestions(), 'to', 'id');
        $this->assertSame($rr, $by[$wrong] ?? null, 'Roborock parçası Roborock kategorisine');
        $this->assertFalse(isset($by[$right]));
        $this->assertSame($d3, $by[$filter] ?? null);
        $this->assertSame(1, $audit->apply([$wrong]), 'yalnızca seçilen taşınır');
        $this->assertSame($rr, (int) $db->value('SELECT category_id FROM products WHERE id = ?', [$wrong]));
        $this->assertSame($d5, (int) $db->value('SELECT category_id FROM products WHERE id = ?', [$filter]));
    }

    public function testPriceAuditFindsExpensiveCopiesAndOutliers(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog']);
        $db = $app->db();
        $cat = (int) $db->value("SELECT id FROM categories WHERE slug = 'dikey-supurgeler'");
        $cheap = $this->product($app, 'PHILIPS XC7043/01 Şarjlı Dikey Süpürge', $cat, 7853.90, '8720389012345');
        $copy = $this->product($app, 'Süpürgeci PHILIPS XC7043/01 Şarjlı Dikey Süpürge Gri', $cat, 78532.90);
        $byBarcode = $this->product($app, 'Philips 7000 Serisi Dikey Süpürge', $cat, 9999.90, '8720389012345');
        foreach ([15000, 18000, 20000, 22000, 25000] as $i => $price) {
            $this->product($app, 'Marka' . $i . ' Model Şarjlı Dikey Süpürge', $cat, $price);
        }
        $huge = $this->product($app, 'XIAOMI G11 Şarjlı Dikey Süpürge Beyaz', $cat, 101428.90);

        $rep = (new PriceAudit($app))->report();
        $this->assertSame(1, count($rep['duplicates']));
        $this->assertSame($cheap, (int) $rep['duplicates'][0]['keep']['id'], 'en ucuz kalır');
        $drop = array_map('intval', array_column($rep['duplicates'][0]['drop'], 'id'));
        sort($drop);
        $this->assertSame([$copy, $byBarcode], $drop, 'model kodu ve barkodla eşleşenler');
        $this->assertSame([$huge], array_map('intval', array_column($rep['outliers'], 'id')));

        $this->loginAsAdmin();
        $r = $this->request('GET', '/yonetim/urun-kontrol?sekme=fiyat');
        $this->assertSame(200, $r->status, mb_substr(strip_tags($r->body), 0, 300));
        $this->assertContains('XIAOMI G11', $r->body);
        $r = $this->request('POST', '/yonetim/urun-kontrol/yayindan-kaldir', ['ids' => [(string) $copy, (string) $huge]]);
        $this->assertSame(302, $r->status);
        $this->assertSame(0, (int) $db->value('SELECT active FROM products WHERE id = ?', [$copy]));
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM products WHERE id = ?', [$huge]), 'silinmez, yalnızca yayından kalkar');
        $this->assertSame(1, (int) $db->value('SELECT active FROM products WHERE id = ?', [$cheap]));
    }

    public function testImporterDropsRepeatedCategorySegments(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'importer']);
        $imp = $app->container->get('importer');
        $this->assertSame(['Dyson Süpürge Yedek Parçaları', 'Dyson DC Serisi', 'Dyson DC28c'],
            $imp->categoryPath(['Dyson Süpürge Yedek Parçaları > Dyson DC Serisi > Dyson DC28c', 'Dyson Süpürge Yedek Parçaları', 'Dyson DC Serisi', 'Dyson DC28c']));
    }

    public function testBulkMoveDropsOldCategoryLinkAndMigrationCleansStaleLinks(): void
    {
        $this->app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $app = $this->app;
        $db = $app->db();
        $old = $this->cat($app, 'Ev Aletleri & Yaşam');
        $new = $this->cat($app, 'Kablosuz Dikey Süpürge');
        $catalog = $app->container->get('catalog');
        $p1 = $catalog->save(['name' => 'Süpürgeci SINBO SVC-8620 Şarjlı Dikey Süpürge', 'price' => 1000, 'category_id' => $old, 'category_ids' => [$old], 'active' => 1, 'stock' => 5]);
        $this->loginAsAdmin();
        $r = $this->request('POST', '/yonetim/urunler/toplu', ['action' => 'category', 'category_id' => $new, 'ids' => [$p1]]);
        $this->assertSame(302, $r->status);
        $this->assertSame($new, (int) $db->value('SELECT category_id FROM products WHERE id = ?', [$p1]));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_categories WHERE product_id = ? AND category_id = ?', [$p1, $old]), 'eski bağlantı kalktı');

        // daha önce taşınmış, eski bağlantısı kalmış aktarım ürünü
        $p2 = $catalog->save(['name' => 'Süpürgeci MIELE Triflex HX3 Şarjlı Dikey Süpürge', 'price' => 1000, 'category_id' => $new, 'category_ids' => [$old], 'active' => 1, 'stock' => 5]);
        $db->query('UPDATE products SET supplier_id = 3 WHERE id = ?', [$p2]);
        $migration = require dirname(__DIR__) . '/modules/catalog/migrations/2026_12_20_260001_drop_stale_category_links.php';
        $migration['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM product_categories WHERE product_id = ?', [$p2]), 'eski aktarım bağlantısı silindi');
    }

    public function testMarketPriceSetsMarginLocksAndUndoes(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront', 'importer']);
        $robots = $this->cat($app, 'Robot Süpürgeler');
        $parts = $this->cat($app, 'Robot Süpürge Yedek Parçaları');
        $a = $this->product($app, 'ROBOROCK S5 Max Robot Süpürge Beyaz', $robots, 50000);
        $b = $this->product($app, 'Philips XC7043/01 Şarjlı Dikey Süpürge', $parts, 20000);
        $c = $this->product($app, 'Roborock S5 Max Uyumlu Yan Fırça', $parts, 300);
        $mp = new \Sp\Modules\Catalog\MarketPrice($app);
        $ids = array_map(fn($d) => (int) $d['id'], $mp->devices());
        $this->assertTrue(in_array($a, $ids, true) && in_array($b, $ids, true), 'robot ve dikey listede');
        $this->assertFalse(in_array($c, $ids, true), 'parça listede değil');
        $this->assertSame([$a => 31499.1, $b => 8749.9], \Sp\Modules\Catalog\MarketPrice::parse("$a;31.499,10\n# not\n$b 8749,90 TL\nbozuk satır"));
        $this->assertSame(40948.9, \Sp\Modules\Catalog\MarketPrice::salePrice(31499.10, 30));

        $this->loginAsAdmin();
        $res = $this->request('POST', '/yonetim/urun-kontrol/piyasa', ['margin' => '30', 'lock' => '1', 'prices' => "$a;31.499,10\n$c;100"]);
        $this->assertSame(302, $res->status);
        $row = $app->db()->first('SELECT price, cost, price_locked FROM products WHERE id = ?', [$a]);
        $this->assertSame(40948.9, (float) $row['price']);
        $this->assertSame(31499.1, (float) $row['cost']);
        $this->assertSame(1, (int) $row['price_locked']);
        $this->assertSame(300.0, (float) $app->db()->value('SELECT price FROM products WHERE id = ?', [$c]), 'parça atlandı');
        $page = $this->request('GET', '/yonetim/urun-kontrol?sekme=piyasa');
        $this->assertSame(200, $page->status);
        $this->assertContains('ROBOROCK S5 Max Robot Süpürge Beyaz', $page->body);

        $this->request('POST', '/yonetim/urun-kontrol/piyasa/geri-al', []);
        $row = $app->db()->first('SELECT price, price_locked FROM products WHERE id = ?', [$a]);
        $this->assertSame(50000.0, (float) $row['price']);
        $this->assertSame(0, (int) $row['price_locked']);
    }

    public function testImageFetcherParsesLinesAndFindsGalleryImages(): void
    {
        $this->assertSame([12 => ['https://a.com/x'], 13 => ['https://b.com/y.jpg']],
            \Sp\Modules\Catalog\ImageFetcher::parse("12;https://a.com/x\nbozuk\n13 https://b.com/y.jpg\n14;http://guvensiz.com/z"));
        $this->assertSame('https://static.ticimax.cloud/36579/uploads/urunresimleri/buyuk/a.jpg',
            \Sp\Modules\Catalog\ImageFetcher::original('https://static.ticimax.cloud/cdn-cgi/image/width=176,quality=85,format=webp/36579/uploads/urunresimleri/buyuk/a.jpg'));
        $html = '<meta property="og:image" content="https://static.ticimax.cloud/cdn-cgi/image/width=-,quality=99/36579/uploads/urunresimleri/buyuk/a.jpg">'
            . '<img src="https://static.ticimax.cloud/cdn-cgi/image/width=176,quality=85,format=webp/36579/uploads/urunresimleri/buyuk/b.jpg">'
            . '<img src="https://static.ticimax.cloud/36579/uploads/editoruploads/logo.jpg">';
        $this->assertSame(['https://static.ticimax.cloud/36579/uploads/urunresimleri/buyuk/a.jpg', 'https://static.ticimax.cloud/36579/uploads/urunresimleri/buyuk/b.jpg'],
            \Sp\Modules\Catalog\ImageFetcher::imagesFromHtml($html, 'https://www.roborge.com/x'));
        $this->assertTrue(\Sp\Modules\Catalog\ImageFetcher::isImage('https://x.com/a/b.JPG'));
        $this->assertFalse(\Sp\Modules\Catalog\ImageFetcher::isImage('https://x.com/urun-sayfasi'));

        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront', 'importer']);
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/urunler/eksik-gorsel');
        $this->assertSame(200, $page->status);
        $r = $this->request('POST', '/yonetim/urunler/eksik-gorsel', ['lines' => 'boş']);
        $this->assertSame(302, $r->status);
    }
}
