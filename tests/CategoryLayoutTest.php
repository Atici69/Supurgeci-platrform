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
        $this->assertSame('Diğer', $plan['Hava Temizleyici']);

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
}
