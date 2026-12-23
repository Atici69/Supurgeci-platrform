<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Compat\Compat;

final class CompatTest extends TestCase
{
    private function compatApp(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'compat']);
        $this->loginAsAdmin();
        return $app;
    }

    private function product(\Sp\Core\App $app, string $name, string $category = 'firca-ve-filtre', string $brand = ''): int
    {
        $db = $app->db();
        $brandId = 0;
        if ($brand !== '') {
            $brandId = (int) $db->value('SELECT id FROM brands WHERE slug = ?', [slugify($brand)]) ?: $db->insert('brands', ['name' => $brand, 'slug' => slugify($brand),
                'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        return $app->container->get('catalog')->save(['name' => $name, 'price' => 199, 'stock' => 5, 'brand_id' => $brandId,
            'category_id' => (int) $db->value('SELECT id FROM categories WHERE slug = ?', [$category])]);
    }

    public function testInstallAddsHomeSectionsAndAdminPagesRender(): void
    {
        $app = $this->compatApp();
        $types = array_column($app->db()->all('SELECT type FROM home_sections ORDER BY sort, id'), 'type');
        $this->assertSame('partfinder', $types[array_search('hero', $types, true) + 1], 'parça bulucu slider\'ın hemen altında olmalı');
        $this->assertSame('partbrands', $types[array_search('categories', $types, true) + 1]);
        foreach (['/yonetim/parca-bulucu', '/yonetim/parca-bulucu/otomatik', '/yonetim/urunler/yeni', '/yonetim/vitrin'] as $p) {
            $r = $this->request('GET', $p);
            $this->assertSame(200, $r->status, $p . ' ' . mb_substr(strip_tags($r->body), 0, 300));
        }
        $this->assertContains('Uyumlu modeller', $this->request('GET', '/yonetim/urunler/yeni')->body);
        // model yokken ana sayfa bulucuyu göstermez ama açılır
        $home = $this->request('GET', '/');
        $this->assertSame(200, $home->status);
        $this->assertNotContains('data-finder', $home->body);
    }

    public function testBulkAddAutoMatchAndLongestModelWins(): void
    {
        $app = $this->compatApp();
        $s7 = $this->product($app, 'Süpürgeci Roborock S7 Yan Fırça');
        $maxv = $this->product($app, 'Süpürgeci Roborock S7 MaxV Ana Fırça');
        $other = $this->product($app, 'Süpürgeci Dreame S7 Filtre');      // marka farklı: Roborock S7 ile eşleşmemeli
        $byBrand = $this->product($app, 'Süpürgeci Q7 Max Paspas', 'paspas-ve-bez', 'Roborock');   // ürünün markası Roborock

        $this->request('POST', '/yonetim/parca-bulucu/toplu', ['lines' => "Roborock; S7; S7+\nRoborock\tS7 MaxV\tS7 Max V\nRoborock; Q7 Max\nRoborock; S7\nbozuk satır"]);
        $db = $app->db();
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM device_models'));
        $id = fn(string $n) => (int) $db->value('SELECT id FROM device_models WHERE name = ?', [$n]);
        $models = fn(int $pid) => array_column($app->container->get('compat')->modelsForProduct($pid), 'name');

        $this->assertSame(['S7'], $models($s7));
        $this->assertSame(['S7 MaxV'], $models($maxv), 'S7 MaxV ürünü kısa S7 modeline bağlanmamalı');
        $this->assertSame([], $models($other));
        $this->assertSame(['Q7 Max'], $models($byBrand));

        // yanlış otomatik eşleşme kaldırılınca tekrar eşleştirmede geri gelmez
        $this->request('POST', '/yonetim/parca-bulucu/' . $id('S7') . '/urun/' . $s7 . '/cikar');
        $this->assertSame([], $models($s7));
        $this->request('POST', '/yonetim/parca-bulucu/eslestir');
        $this->assertSame([], $models($s7));
        // elle tekrar eklenebilir
        $this->request('POST', '/yonetim/parca-bulucu/' . $id('S7') . '/urun-ekle', ['ids' => [(string) $s7]]);
        $this->assertSame(['S7'], $models($s7));

        // yeni ürün kaydedilince kendiliğinden eşleşir
        $new = $this->product($app, 'Süpürgeci Roborock S7+ Toz Torbası');
        $this->assertSame(['S7'], $models($new));
    }

    public function testProductFormKeepsNewAutoMatchesAndAppliesDiff(): void
    {
        $app = $this->compatApp();
        $c = $app->container->get('compat');
        $b = (int) $app->db()->insert('brands', ['name' => 'Roborock', 'slug' => 'roborock', 'description' => '', 'active' => 1, 'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
        $s7 = $c->saveModel(['brand_id' => $b, 'name' => 'S7', 'active' => 1]);
        $s8 = $c->saveModel(['brand_id' => $b, 'name' => 'S8', 'active' => 1]);
        // formdan yeni ürün: adı S7 içeriyor, formda yalnızca S8 seçili, formda gösterilen liste boş
        $this->request('POST', '/yonetim/urunler/yeni', ['name' => 'Roborock S7 Filtre', 'price' => '99', 'stock' => '3', 'active' => '1', 'track_stock' => '1',
            'compat_form' => '1', 'compat_shown' => '', 'compat_models' => [(string) $s8]]);
        $pid = (int) $app->db()->value("SELECT id FROM products WHERE name = 'Roborock S7 Filtre'");
        $this->assertTrue($pid > 0);
        $names = array_column($c->modelsForProduct($pid), 'name');
        sort($names);
        $this->assertSame(['S7', 'S8'], $names, 'adından bulunan S7 korunmalı, seçilen S8 eklenmeli');
        // düzenleme: gösterilen S7,S8; seçilen yalnız S8 → S7 kaldırılır
        $this->request('POST', "/yonetim/urunler/$pid", ['name' => 'Roborock S7 Filtre', 'price' => '99', 'stock' => '3', 'active' => '1', 'track_stock' => '1',
            'compat_form' => '1', 'compat_shown' => "$s7,$s8", 'compat_models' => [(string) $s8]]);
        $this->assertSame(['S8'], array_column($c->modelsForProduct($pid), 'name'));
    }

    public function testStorefrontFinderBrandCardsAndModelPages(): void
    {
        $app = $this->compatApp();
        $fit = $this->product($app, 'Süpürgeci Roborock S7 Yan Fırça');
        $this->product($app, 'Süpürgeci Roborock Genel Filtre', 'firca-ve-filtre', 'Roborock');   // modelsiz ama marka parçası
        $nofit = $this->product($app, 'Süpürgeci Kablosuz Süpürge', 'kablosuz-dikey-supurge');
        $this->request('POST', '/yonetim/parca-bulucu/toplu', ['lines' => "Roborock; S7\nRoborock; Q7 Max\nDreame; L10s Ultra"]);
        $this->request('POST', '/yonetim/cikis');

        $home = $this->request('GET', '/')->body;
        $this->assertContains('data-finder', $home);
        $this->assertContains('Robotunuza uygun parçayı bulun', $home);
        $this->assertContains('"roborock":[["q7-max","Q7 Max"],["s7","S7"]]', $home);
        $this->assertContains('brand-card', $home);

        $go = $this->request('GET', '/parca-bul?marka=roborock&model=s7');
        $this->assertSame(302, $go->status);
        $this->assertContains('/yedek-parca/roborock/s7', $go->headers['Location'] ?? '');
        $this->assertContains('/yedek-parca/roborock', $this->request('GET', '/parca-bul?marka=roborock')->headers['Location'] ?? '');
        $this->assertContains('/yedek-parca', $this->request('GET', '/parca-bul?marka=yok')->headers['Location'] ?? '');

        $model = $this->request('GET', '/yedek-parca/roborock/s7');
        $this->assertSame(200, $model->status);
        $this->assertContains('Roborock S7 uyumlu parçalar', $model->body);
        $this->assertContains('Süpürgeci Roborock S7 Yan Fırça', $model->body);
        $this->assertNotContains('Genel Filtre', $model->body);
        $this->assertContains('aria-current="page"', $model->body);

        $brand = $this->request('GET', '/yedek-parca/roborock')->body;
        $this->assertContains('Süpürgeci Roborock S7 Yan Fırça', $brand);
        $this->assertContains('Süpürgeci Roborock Genel Filtre', $brand);
        $this->assertNotContains('Kablosuz Süpürge', $brand);

        $empty = $this->request('GET', '/yedek-parca/dreame/l10s-ultra');
        $this->assertSame(200, $empty->status);
        $this->assertContains('Bu bölümde şu an satışta ürün yok', $empty->body);

        $cards = $this->request('GET', '/yedek-parca')->body;
        $this->assertContains('Roborock</span> Yedek Parçalar', $cards);
        $this->assertContains('Dreame</span> Yedek Parçalar', $cards);
        $this->assertSame(404, $this->request('GET', '/yedek-parca/roborock/yok')->status);

        $pp = $this->request('GET', '/urun/' . $app->db()->value('SELECT slug FROM products WHERE id = ?', [$fit]))->body;
        $this->assertContains('Uyumlu modeller', $pp);
        $this->assertContains('/yedek-parca/roborock/s7', $pp);
        $this->assertNotContains('Uyumlu modeller', $this->request('GET', '/urun/' . $app->db()->value('SELECT slug FROM products WHERE id = ?', [$nofit]))->body);
    }

    public function testNormalizeIsTurkishAware(): void
    {
        $this->assertSame(' ılık ışık s7 maxv ', Compat::normalize('ILIK IŞIK S7-MaxV'));
    }

    public function testSupplierPartTreesFillBrandPartsPage(): void
    {
        $app = $this->compatApp();
        $db = $app->db();
        $cat = fn(string $name, int $parent = 0) => $db->insert('categories', ['parent_id' => $parent, 'name' => $name, 'slug' => slugify($name),
            'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $root = $cat('Robot Süpürge Yedek Parçaları');
        $cat('Xiaomi Robot Süpürge Yedek Parçaları', $root);
        $this->product($app, 'Süpürgeci XIAOMI S20 Robot Süpürge', 'robot-supurgeler', 'XIAOMI');
        $this->product($app, 'Süpürgeci KARCHER RCV 3 Robot Süpürge', 'robot-supurgeler', 'KARCHER');
        $this->product($app, 'Süpürgeci KÄRCHER RCV 5 Robot Süpürge', 'robot-supurgeler', 'KÄRCHER');
        $this->product($app, 'Süpürgeci KÄRCHER RCV 2 Robot Süpürge', 'robot-supurgeler', 'KÄRCHER');
        // tedarikçi dosyasında marka sütunu mağaza adıyla dolu: marka adından ya da kategoriden bulunmalı
        $a = $this->product($app, "Süpürgeci Xiaomi X20 Plus Robot Süpürge Uyumlu 6'lı Yedek Parça Seti", 'robot-supurge-yedek-parcalari', 'Süpürgeci');
        $b = $this->product($app, 'Süpürgeci Mop Pro Uyumlu Yan Fırça', 'xiaomi-robot-supurge-yedek-parcalari', 'Süpürgeci');
        $c = $this->product($app, 'Süpürgeci Karcher RCV 3 Uyumlu Filtre', 'robot-supurge-yedek-parcalari', 'Süpürgeci');
        $compat = $app->container->get('compat');
        $brands = array_column($compat->brands(), 'parts_count', 'name');
        $this->assertSame(2, $brands['XIAOMI'] ?? null, json_encode($brands));
        $this->assertSame(1, $brands['KÄRCHER'] ?? null, 'aynı adlı iki markadan ürünü çok olan seçilir ' . json_encode($brands));
        $this->assertFalse(isset($brands['Süpürgeci']), 'mağazanın kendi adı marka kartı olmaz');
        $xiaomi = (int) $db->value("SELECT id FROM brands WHERE slug = 'xiaomi'");
        $ids = $compat->productIdsForBrand($xiaomi);
        sort($ids);
        $this->assertSame([$a, $b], $ids);
        $page = $this->request('GET', '/yedek-parca');
        $this->assertSame(200, $page->status);
        $this->assertContains('XIAOMI', $page->body);
        $this->assertContains('Uyumlu Yan Fırça', $this->request('GET', '/yedek-parca/xiaomi')->body);
        $this->assertNotContains('/marka/supurgeci"', $this->request('GET', '/markalar')->body);
        $this->assertNotSame(0, $c);
    }

    public function testBrandCardPhotosSkipCleaningSets(): void
    {
        $app = $this->compatApp();
        $db = $app->db();
        $root = $db->insert('categories', ['parent_id' => 0, 'name' => 'Robot Süpürge Yedek Parçaları', 'slug' => 'robot-supurge-yedek-parcalari',
            'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $db->insert('categories', ['parent_id' => $root, 'name' => 'Xiaomi Robot Süpürge Yedek Parçaları', 'slug' => 'xiaomi-robot-supurge-yedek-parcalari',
            'description' => '', 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $this->product($app, 'Süpürgeci XIAOMI S20 Robot Süpürge', 'robot-supurgeler', 'XIAOMI');
        $mop = $this->product($app, 'Süpürgeci Xiaomi X20 Mop Bezi + Robot Süpürge Deterjanı', 'xiaomi-robot-supurge-yedek-parcalari', 'Süpürgeci');
        $brush = $this->product($app, 'Süpürgeci Xiaomi X20 Uyumlu Yan Fırça', 'xiaomi-robot-supurge-yedek-parcalari', 'Süpürgeci');
        $now = $db->now();
        foreach ([$mop => 'mop.jpg', $brush => 'firca.jpg'] as $pid => $path) {
            $mid = $db->insert('media', ['path' => 'uploads/' . $path, 'original_name' => $path, 'mime' => 'image/jpeg', 'size' => 1, 'width' => 1, 'height' => 1,
                'alt' => '', 'checksum' => $path, 'source_url' => '', 'user_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
            $db->insert('product_images', ['product_id' => $pid, 'media_id' => $mid, 'alt' => '', 'sort' => 0]);
        }
        $xiaomi = (int) $db->value("SELECT id FROM brands WHERE slug = 'xiaomi'");
        $this->assertSame(['uploads/firca.jpg'], $app->container->get('compat')->cardPhotos($xiaomi));
    }
}
