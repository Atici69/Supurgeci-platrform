<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Catalog\CategoryLayout;

final class CategoryLayoutTest extends TestCase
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

    private function product(\Sp\Core\App $app, string $name, int $cat): int
    {
        return $app->container->get('catalog')->save(['name' => $name, 'price' => 100, 'category_id' => $cat, 'category_ids' => [$cat], 'active' => 1, 'stock' => 5, 'track_stock' => 1]);
    }

    private function parentSlug(\Sp\Core\App $app, int $id): string
    {
        return (string) $app->db()->value('SELECT p.slug FROM categories c JOIN categories p ON p.id = c.parent_id WHERE c.id = ?', [$id]);
    }

    public function testFiveRootsAndPartTypes(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $db = $app->db();
        $bySlug = fn(string $slug, string $name) => (int) $db->value('SELECT id FROM categories WHERE slug = ?', [$slug]) ?: $this->cat($app, $name);
        $robot = $bySlug('robot-supurgeler', 'Robot Süpürgeler');
        $dikey = $bySlug('dikey-supurgeler', 'Dikey Süpürgeler');
        $parts = $bySlug('robot-supurge-yedek-parcalari', 'Robot Süpürge Yedek Parçaları');
        $xiaomi = $this->cat($app, 'Xiaomi Robot Süpürge Yedek Parçaları', $parts);
        $bat = $this->cat($app, 'Robot Süpürge Bataryaları');
        $dyson = $this->cat($app, 'Dyson Süpürge Yedek Parçaları');
        $dysonV8 = $this->cat($app, 'Dyson V8 Serisi Süpürge Yedek Parçaları', $dyson);
        $islak = $this->cat($app, 'Islak Kuru Süpürgeler');
        $islakParts = $this->cat($app, 'Islak Kuru Süpürge Yedek Parçaları', $islak);
        $hava = $this->cat($app, 'Hava Temizleyici');
        $ikinci = $this->cat($app, 'İkinci El Robotlar');
        $servis = $this->cat($app, 'Süpürgeci Teknik Servis');

        $brush = $this->product($app, 'Xiaomi S12 Robot Süpürge Uyumlu Yan Fırça', $xiaomi);
        $set = $this->product($app, 'Xiaomi S12 Robot Süpürge Uyumlu Ana Fırça, Yan Fırça ve HEPA Filtre Seti', $xiaomi);
        $misc = $this->product($app, 'Xiaomi S12 Robot Süpürge Uyumlu Kapak', $xiaomi);
        $battery = $this->product($app, 'Xiaomi S12 Robot Süpürge Bataryası', $bat);
        $dysonFilter = $this->product($app, 'Dyson V8 Uyumlu HEPA Filtresi', $dysonV8);

        $layout = new CategoryLayout($app);
        $plan = array_column($layout->plan(), 'to', 'name');
        $this->assertSame('Dikey Süpürge Yedek Parçaları', $plan['Dyson Süpürge Yedek Parçaları']);
        $this->assertSame('Robot Süpürge Temizlik Malzemeleri', $plan['Hava Temizleyici']);

        $res = $layout->apply();
        $this->assertTrue($res['moved'] >= 6, 'taşınan: ' . $res['moved']);
        $roots = array_column($db->all('SELECT slug FROM categories WHERE parent_id = 0 ORDER BY sort'), 'slug');
        $this->assertSame(['robot-supurgeler', 'dikey-supurgeler', 'robot-supurge-yedek-parcalari', 'dikey-supurge-yedek-parcalari', 'diger-urunler'], $roots);
        $this->assertSame('robot-supurge-yedek-parcalari', $this->parentSlug($app, $bat));
        $this->assertSame('robot-supurge-yedek-parcalari', $this->parentSlug($app, $servis));
        $this->assertSame('robot-supurgeler', $this->parentSlug($app, $ikinci));
        $this->assertSame('dikey-supurge-yedek-parcalari', $this->parentSlug($app, $dyson));
        $this->assertSame('dikey-supurge-yedek-parcalari', $this->parentSlug($app, $islakParts));
        $this->assertSame('dikey-supurgeler', $this->parentSlug($app, $islak));
        $this->assertSame('diger-urunler', $this->parentSlug($app, $hava));
        $this->assertSame($robot, (int) $db->value("SELECT id FROM categories WHERE slug = 'robot-supurgeler'"));
        $this->assertSame($dikey, (int) $db->value("SELECT id FROM categories WHERE slug = 'dikey-supurgeler'"));

        $catOf = fn(int $pid, string $slug) => (int) $db->value('SELECT COUNT(*) FROM product_categories pc JOIN categories c ON c.id = pc.category_id WHERE pc.product_id = ? AND c.slug = ?', [$pid, $slug]);
        $this->assertSame(1, $catOf($brush, 'robot-supurge-fircalari'));
        $this->assertSame(1, $catOf($set, 'robot-supurge-yedek-parca-setleri'));
        $this->assertSame(1, $catOf($misc, 'robot-supurge-diger-parcalar'));
        $this->assertSame(1, $catOf($dysonFilter, 'dikey-supurge-filtreleri'));
        // batarya kendi kategorisinde kalır, ayrı "Bataryalar" açılmaz
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM categories WHERE name = 'Bataryalar' AND parent_id = ?", [$parts]));
        $this->assertSame($bat, (int) $db->value('SELECT category_id FROM products WHERE id = ?', [$battery]));
        // marka kategorisi korunur, ürün kökte iki kez sayılmaz
        $this->assertSame($xiaomi, (int) $db->value('SELECT category_id FROM products WHERE id = ?', [$brush]));
        $app->container->get('catalog')->flush();
        $this->assertSame(4, $app->container->get('catalog')->query(['category' => $parts], 1, 50)['total']);

        // tedarikçi güncellemesi bağlantıları sıfırlar; yeniden atama tekrar kurar, kopya oluşturmaz
        $app->container->get('catalog')->save(['category_ids' => [$xiaomi]], $brush);
        $this->assertSame(0, $catOf($brush, 'robot-supurge-fircalari'));
        $layout->assignTypes();
        $layout->assignTypes();
        $this->assertSame(1, $catOf($brush, 'robot-supurge-fircalari'));
        $again = (new CategoryLayout($app))->apply();
        $this->assertSame(0, $again['moved']);
        $this->assertSame(0, $again['created']);
    }

    public function testOffMenuRootStaysAndRootNameKept(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $db = $app->db();
        $yedekDiger = $this->cat($app, 'Yedek Diğer');
        $hava = $this->cat($app, 'Hava Temizleyici Filtreleri');
        $db->update('categories', ['in_menu' => 0], ['id' => $hava]);
        $app->container->get('catalog')->flush();
        $this->product($app, 'Xiaomi X20 Robot Süpürge Mop Bezi + Robot Süpürge Deterjanı', $yedekDiger);
        $this->product($app, 'Xiaomi Air Purifier 4 Uyumlu Hepa Filtre', $hava);

        $layout = new CategoryLayout($app);
        $this->assertFalse(array_key_exists('Hava Temizleyici Filtreleri', array_column($layout->plan(), 'to', 'name')));
        $layout->apply();
        $this->assertSame(0, (int) $db->value('SELECT parent_id FROM categories WHERE id = ?', [$hava]), 'menü dışı kök yerinde kalır');
        $this->assertSame('diger-urunler', $this->parentSlug($app, $yedekDiger));
        $this->assertSame('Robot Süpürge Temizlik Malzemeleri', (string) $db->value("SELECT name FROM categories WHERE slug = 'diger-urunler'"));

        $app->container->get('catalog')->flush();
        $store = $app->container->get('storefront');
        $slugs = array_column($store->displayRoots(), 'slug');
        // tek dolu alt kategorisi olsa da kök kendi adıyla görünür; menü dışı kök vitrinde yok
        $this->assertTrue(in_array('diger-urunler', $slugs, true), implode(',', $slugs));
        $this->assertFalse(in_array('yedek-diger', $slugs, true));
        $tiles = array_column($store->categoryTiles(), 'name');
        $this->assertFalse(in_array('Hava Temizleyici Filtreleri', $tiles, true), implode(',', $tiles));
    }

    public function testDemotedCategoriesComeLast(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $clean = $this->cat($app, 'Temizlik');
        $parts = $this->cat($app, 'Parçalar');
        $a = $this->product($app, 'Xiaomi Mop + Deterjan', $clean);
        $b = $this->product($app, 'Xiaomi Yan Fırça', $parts);
        $rows = $app->container->get('catalog')->query(['ids' => [$a, $b], 'demote_categories' => [$clean]], 1, 10)['rows'];
        $this->assertSame([$b, $a], array_map(fn($r) => (int) $r['id'], $rows));

        // tür sırası: fırça kategorisi önce, mop sonra
        $brushCat = $this->cat($app, 'Fırçalar Test');
        $mopCat = $this->cat($app, 'Mop Test');
        $mop = $this->product($app, 'Mop Bezi', $mopCat);
        $brush = $this->product($app, 'Yan Fırça', $brushCat);
        $rows = $app->container->get('catalog')->query(['ids' => [$mop, $brush], 'rank_categories' => [$brushCat, $mopCat], 'sort' => 'onerilen'], 1, 10)['rows'];
        $this->assertSame([$brush, $mop], array_map(fn($r) => (int) $r['id'], $rows));
        // fiyat sıralamasında tür sırası uygulanmaz
        $this->assertSame(2, count($app->container->get('catalog')->query(['ids' => [$mop, $brush], 'rank_categories' => [$brushCat], 'sort' => 'ucuz'], 1, 10)['rows']));

        $ref = new \ReflectionClass(CategoryLayout::class);
        $types = $ref->getConstant('ROBOT_TYPES');
        $this->assertSame('deterjan', CategoryLayout::typeOf('Xiaomi X20 Robot Süpürge Mop Bezi + Robot Süpürge Deterjanı - Lavanta', $types));
        $this->assertSame('set', CategoryLayout::typeOf('Xiaomi S12 Ana Fırça ve Filtre Seti', $types));
    }

    public function testShowcaseMixesWithoutCleaning(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $robot = $this->cat($app, 'Robot Süpürgeler');
        $parts = $this->cat($app, 'Robot Süpürge Yedek Parçaları');
        $xiaomi = $this->cat($app, 'Xiaomi Robot Süpürge Yedek Parçaları', $parts);
        $yedekDiger = $this->cat($app, 'Yedek Diğer');
        $r1 = $this->product($app, 'Roborock Q7 Robot Süpürge', $robot);
        $b1 = $this->product($app, 'Xiaomi S12 Uyumlu Yan Fırça', $xiaomi);
        $m1 = $this->product($app, 'Xiaomi S12 Uyumlu Mop Bezi', $xiaomi);
        $c1 = $this->product($app, 'Xiaomi X20 Mop Bezi + Deterjan', $yedekDiger);
        (new CategoryLayout($app))->apply();
        $app->container->get('catalog')->flush();
        // fotoğraf şartı: vitrin fotoğraflı ürün ister, testte hepsine sahte görsel bağla
        $now = $app->db()->now();
        foreach ([$r1, $b1, $m1, $c1] as $pid) {
            $mid = $app->db()->insert('media', ['path' => 'uploads/t' . $pid . '.jpg', 'original_name' => 't.jpg', 'mime' => 'image/jpeg', 'size' => 1, 'width' => 1, 'height' => 1, 'alt' => '', 'checksum' => 'c' . $pid, 'source_url' => '', 'user_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
            $app->db()->insert('product_images', ['product_id' => $pid, 'media_id' => $mid, 'alt' => '', 'sort' => 0]);
        }
        $ids = array_map(fn($r) => (int) $r['id'], $app->container->get('storefront')->products('yeni', 20));
        $this->assertTrue(in_array($r1, $ids, true), 'robot vitrinde');
        $this->assertTrue(in_array($b1, $ids, true), 'fırça vitrinde');
        $this->assertFalse(in_array($m1, $ids, true), 'mop bezi vitrinde olmamalı');
        $this->assertFalse(in_array($c1, $ids, true), 'temizlik seti vitrinde olmamalı');
        $this->assertSame($r1, $ids[0], 'ilk ürün robot');
    }
}
