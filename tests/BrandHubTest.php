<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Catalog\BrandHub;

final class BrandHubTest extends TestCase
{
    private function cat(\Sp\Core\App $app, string $name, int $parent = 0, string $slug = ''): int
    {
        if ($slug !== '' && ($id = (int) $app->db()->value('SELECT id FROM categories WHERE slug = ?', [$slug]))) {
            return $id;
        }
        $now = $app->db()->now();
        $id = $app->db()->insert('categories', ['parent_id' => $parent, 'name' => $name,
            'slug' => $slug !== '' ? $slug : $app->container->get('catalog')->uniqueSlug('categories', slugify($name, 'k')),
            'description' => '', 'image_id' => 0, 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0,
            'created_at' => $now, 'updated_at' => $now]);
        $app->container->get('catalog')->flush();
        return $id;
    }

    private function brand(\Sp\Core\App $app, string $name): int
    {
        $now = $app->db()->now();
        return $app->db()->insert('brands', ['name' => $name, 'slug' => slugify($name, 'm'), 'logo_id' => 0, 'card_image_id' => 0, 'color' => '', 'description' => '',
            'active' => 1, 'featured' => 0, 'sort' => 0, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function product(\Sp\Core\App $app, string $name, int $cat, int $brand): int
    {
        return $app->container->get('catalog')->save(['name' => $name, 'price' => 1000, 'category_id' => $cat, 'category_ids' => [$cat], 'brand_id' => $brand,
            'active' => 1, 'stock' => 5, 'track_stock' => 1]);
    }

    public function testFold(): void
    {
        $this->assertTrue(BrandHub::startsWithBrand('Eufy - Anker Robot Süpürge Yedek Parçaları', 'EUFY'));
        $this->assertTrue(BrandHub::startsWithBrand('Karcher Robot Süpürge Yedek Parçaları', 'KÄRCHER'));
        $this->assertTrue(BrandHub::startsWithBrand('Arçelik Robot Süpürge Yedek Parçaları', 'ARCELIK'));
        $this->assertFalse(BrandHub::startsWithBrand('Robot Süpürge Bataryaları', 'Roborock'));
        $this->assertFalse(BrandHub::startsWithBrand('Mova Robot Süpürge Yedek Parçaları', 'MO'));
    }

    public function testBrandPageShowsAllSectionsAndBrandCategoryRedirects(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $robot = $this->cat($app, 'Robot Süpürgeler', 0, 'robot-supurgeler');
        $dikey = $this->cat($app, 'Dikey Süpürgeler', 0, 'dikey-supurgeler');
        $parts = $this->cat($app, 'Robot Süpürge Yedek Parçaları', 0, 'robot-supurge-yedek-parcalari');
        $stickParts = $this->cat($app, 'Dikey Süpürge Yedek Parçaları', 0, 'dikey-supurge-yedek-parcalari');
        $app->db()->query('UPDATE categories SET parent_id = 0 WHERE id IN (?, ?, ?, ?)', [$robot, $dikey, $parts, $stickParts]);
        $app->container->get('catalog')->flush();
        $istasyonlu = $this->cat($app, 'İstasyonlu Robot Süpürge', $robot);
        $roboCat = $this->cat($app, 'Roborock', $robot);
        $kablosuz = $this->cat($app, 'Kablosuz Dikey Süpürge', $dikey);
        $roboParts = $this->cat($app, 'Roborock Robot Süpürge Yedek Parçaları', $parts);
        $roboS7 = $this->cat($app, 'Roborock S7 Serisi', $roboParts);
        $xiaomiParts = $this->cat($app, 'Xiaomi Robot Süpürge Yedek Parçaları', $parts);
        $dysonParts = $this->cat($app, 'Dyson Süpürge Yedek Parçaları', $stickParts);

        $rr = $this->brand($app, 'Roborock');
        $xi = $this->brand($app, 'XIAOMI');
        $dy = $this->brand($app, 'DYSON');
        $sup = $this->brand($app, 'Süpürgeci');

        $q8 = $this->product($app, 'Süpürgeci Roborock Q8 Max Robot Süpürge', $roboCat, $rr);
        $s8 = $this->product($app, 'Süpürgeci ROBOROCK S8 Pro Robot Süpürge', $istasyonlu, $rr);
        $f25 = $this->product($app, 'Süpürgeci ROBOROCK F25 Ace Combo Şarjlı Dikey Süpürge', $kablosuz, $rr);
        $brush = $this->product($app, 'Süpürgeci Roborock S7 Uyumlu Yan Fırça', $roboS7, $sup);
        $filter = $this->product($app, 'Süpürgeci Roborock Q8 Uyumlu Filtre', $roboParts, $sup);
        $xBrush = $this->product($app, 'Süpürgeci Xiaomi S10 Uyumlu Yan Fırça', $xiaomiParts, $sup);
        $g11 = $this->product($app, 'Süpürgeci XIAOMI G11 Şarjlı Dikey Süpürge', $kablosuz, $xi);
        $v8 = $this->product($app, 'Süpürgeci DYSON V8 Şarjlı Dikey Süpürge', $kablosuz, $dy);
        $v8f = $this->product($app, 'Süpürgeci Dyson V8 Uyumlu Filtre', $dysonParts, $sup);

        $hub = new BrandHub($app);
        $roborock = $app->db()->first('SELECT * FROM brands WHERE id = ?', [$rr]);
        $this->assertSame(['robot' => 2, 'dikey' => 1, 'parca' => 2], $hub->counts($roborock));
        $dyson = $app->db()->first('SELECT * FROM brands WHERE id = ?', [$dy]);
        $this->assertSame(['dikey' => 1, 'parca' => 1], $hub->counts($dyson));

        // marka sayfası: hepsi, başlıklar ve tek başlık
        $page = $this->request('GET', '/marka/roborock');
        $this->assertSame(200, $page->status);
        foreach (['Q8 Max Robot', 'S8 Pro Robot', 'F25 Ace Combo', 'S7 Uyumlu Yan Fırça', 'Q8 Uyumlu Filtre'] as $name) {
            $this->assertContains($name, $page->body);
        }
        $this->assertNotContains('Xiaomi S10 Uyumlu', $page->body);
        $this->assertContains('Robot Süpürge (2)', $page->body);
        $this->assertContains('Dikey Süpürge (1)', $page->body);
        $this->assertContains('Yedek Parça (2)', $page->body);
        $this->assertContains('Tümü (5)', $page->body);

        $only = $this->request('GET', '/marka/roborock?bolum=dikey');
        $this->assertSame(200, $only->status);
        $this->assertContains('F25 Ace Combo', $only->body);
        $this->assertNotContains('Q8 Max Robot', $only->body);
        $this->assertContains('Roborock Dikey Süpürgeleri', $only->body);

        $partsPage = $this->request('GET', '/marka/roborock?bolum=parca');
        $this->assertContains('S7 Uyumlu Yan Fırça', $partsPage->body);
        $this->assertNotContains('S8 Pro Robot', $partsPage->body);

        // Robot Süpürgeler › Roborock kategorisi marka sayfasına gider, kökte marka kısayolları var
        $cat = $this->request('GET', '/kategori/roborock');
        $this->assertSame(301, $cat->status);
        $this->assertContains('/marka/roborock', (string) ($cat->headers['Location'] ?? ''));
        $root = $this->request('GET', '/kategori/robot-supurgeler');
        $this->assertSame(200, $root->status);
        $this->assertContains('/marka/roborock?bolum=robot', $root->body);
        $stick = $this->request('GET', '/kategori/dikey-supurgeler');
        $this->assertContains('/marka/xiaomi?bolum=dikey', $stick->body);
        $this->assertNotContains('>Süpürgeci</a>', $stick->body);

        // yedek parça marka kategorisi normal çalışmaya devam eder
        $this->assertSame(200, $this->request('GET', '/kategori/' . $app->db()->value('SELECT slug FROM categories WHERE id = ?', [$roboParts]))->status);
        unset($q8, $s8, $f25, $brush, $filter, $xBrush, $g11, $v8, $v8f);
    }

    public function testMarketPriceAcceptsProductAddresses(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront', 'importer']);
        $robot = $this->cat($app, 'Robot Süpürgeler', 0, 'robot-supurgeler');
        $rr = $this->brand($app, 'Roborock');
        $a = $this->product($app, 'Süpürgeci ROBOROCK F25 Ace Combo Şarjlı Dikey Süpürge Siyah', $robot, $rr);
        $b = $this->product($app, 'Süpürgeci ROBOROCK S8 Plus Robot Süpürge Siyah', $robot, $rr);
        $slugA = (string) $app->db()->value('SELECT slug FROM products WHERE id = ?', [$a]);
        $slugB = (string) $app->db()->value('SELECT slug FROM products WHERE id = ?', [$b]);
        $mp = new \Sp\Modules\Catalog\MarketPrice($app);
        $res = $mp->resolve("url;piyasa\nhttps://www.supurgeci.com.tr/urun/$slugA;32999\n$slugB;35.000,00 TL\nyok-boyle-bir-urun;100\n$a;1");
        $this->assertSame([$a => 32999.0, $b => 35000.0], $res['prices']);
        $this->assertSame(['yok-boyle-bir-urun'], $res['unknown']);

        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/urun-kontrol/piyasa', ['margin' => '33', 'lock' => '1', 'prices' => "https://www.supurgeci.com.tr/urun/$slugA;32999"]);
        $row = $app->db()->first('SELECT price, cost, price_locked FROM products WHERE id = ?', [$a]);
        $this->assertSame(43888.9, (float) $row['price']);
        $this->assertSame(32999.0, (float) $row['cost']);
        $this->assertSame(1, (int) $row['price_locked']);
    }
}
