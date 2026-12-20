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

        // menüde şu an Ev Aletleri görünür
        $menu = array_column($app->container->get('storefront')->menu(), 'name');
        $this->assertTrue(in_array('Ev Aletleri & Yaşam', $menu, true));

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
        $this->assertFalse(in_array('Ev Aletleri & Yaşam', $menu, true), 'boşalan tedarikçi dalı menüden kalkar');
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
}
