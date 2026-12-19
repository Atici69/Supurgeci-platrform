<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Catalog\Catalog;

final class CatalogTest extends TestCase
{
    private function catalogApp(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog']);
        $this->loginAsAdmin();
        return $app;
    }

    public function testInstallSeedsCategoriesAndAdminPagesRender(): void
    {
        $app = $this->catalogApp();
        $this->assertTrue((int) $app->db()->value('SELECT COUNT(*) FROM categories') >= 10);
        foreach (['/yonetim/urunler', '/yonetim/urunler/yeni', '/yonetim/urunler/eksik-gorsel', '/yonetim/kategoriler', '/yonetim/kategoriler/yeni',
                     '/yonetim/kategoriler/1', '/yonetim/markalar', '/yonetim/markalar/yeni', '/yonetim/medya', '/yonetim'] as $p) {
            $r = $this->request('GET', $p);
            $this->assertSame(200, $r->status, $p . ' ' . mb_substr(strip_tags($r->body), 0, 300));
        }
        $this->assertContains('Görseli eksik ürün', $this->request('GET', '/yonetim')->body);
    }

    public function testCreateProductWithImageSpecsAndVariants(): void
    {
        $app = $this->catalogApp();
        $cat = (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'robot-supurge'");
        $r = $this->request('POST', '/yonetim/urunler/yeni', [
            'name' => 'Süpürgeci Robot X10 <b>Pro</b>', 'price' => '12.499,90', 'compare_price' => '14.999,00', 'category_id' => (string) $cat,
            'new_brand' => 'Roborock', 'stock' => '7', 'track_stock' => '1', 'active' => '1', 'item_condition' => 'new',
            'description' => '<p onclick="kotu()">Güçlü emiş</p><script>alert(1)</script>',
            'specs' => [['k' => 'Emiş gücü', 'v' => '4000 Pa'], ['k' => '', 'v' => 'boş']],
            'options' => [['name' => 'Renk', 'values' => 'Siyah, Beyaz'], ['name' => 'Paket', 'values' => 'Standart, Plus']],
            'generate_variants' => '1',
        ], [], '', ['images' => $this->fakeImage()]);
        $this->assertSame(302, $r->status);
        $p = $app->container->get('catalog')->findBySlug('supurgeci-robot-x10-b-pro-b');
        $this->assertTrue($p !== null, 'ürün slug ile bulunmalı');
        $this->assertSame(12499.9, (float) $p['price']);
        $this->assertSame('<p>Güçlü emiş</p>', $p['description'], 'açıklama temizlenmeli');
        $this->assertSame([['k' => 'Emiş gücü', 'v' => '4000 Pa']], $p['specs']);
        $this->assertSame(4, count($p['variants']), '2x2 varyant');
        $this->assertSame(1, count($p['images']));
        $this->assertSame('Roborock', $p['brand_name']);
        $this->assertSame(17, Catalog::discountPercent($p), 'indirim yüzdesi: 1 - 12499,9 / 14999 ≈ %17');
        // görsel dosyası ve WebP küçük sürümü oluştu
        $media = $app->container->get('media');
        $this->assertContains('-thumb.webp', $media->url($p['images'][0]['path'], 'thumb'));
    }

    public function testValidationAndDuplicateSku(): void
    {
        $app = $this->catalogApp();
        $app->container->get('catalog')->save(['name' => 'A', 'sku' => 'AYNI', 'price' => 10]);
        $r = $this->request('POST', '/yonetim/urunler/yeni', ['name' => 'B', 'sku' => 'AYNI', 'price' => '5']);
        $this->assertSame(302, $r->status);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM products'));
        $this->request('POST', '/yonetim/urunler/yeni', ['name' => 'C', 'price' => '100', 'compare_price' => '90']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM products'), 'eski fiyat satıştan düşük olamaz');
    }

    public function testQueryFiltersAndCategoryDescendants(): void
    {
        $app = $this->catalogApp();
        $c = $app->container->get('catalog');
        $parent = (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'robot-supurgeler'");
        $child = (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'robot-supurge'");
        $c->save(['name' => 'Robot A', 'price' => 5000, 'category_id' => $child, 'stock' => 3]);
        $c->save(['name' => 'Robot B ikinci el', 'price' => 2500, 'category_id' => $child, 'stock' => 0, 'item_condition' => 'used']);
        $c->save(['name' => 'Airfryer', 'price' => 3000, 'category_id' => (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'airfryer'"), 'stock' => 1]);
        $c->save(['name' => 'Kapalı ürün', 'price' => 1, 'active' => 0]);
        $this->assertSame(2, $c->query(['category' => $parent])['total'], 'üst kategori alt kategorinin ürünlerini içermeli');
        $this->assertSame(1, $c->query(['category' => $parent, 'in_stock' => true])['total']);
        $this->assertSame(1, $c->query(['condition' => 'used'])['total']);
        $this->assertSame(2, $c->query(['min' => 2800])['total']);
        $this->assertSame(1, $c->query(['q' => 'robot ikinci'])['total']);
        $this->assertSame(0, $c->query(['q' => "x' OR 1=1 --"])['total']);
        $this->assertSame(3, $c->query([])['total'], 'kapalı ürün vitrinde sayılmaz');
        $this->assertSame('Robot B ikinci el', $c->query(['sort' => 'ucuz'])['rows'][0]['name']);
        $this->assertSame(['Robot Süpürgeler', 'Robot Süpürge'], array_column($c->categoryPath($child), 'name'));
    }

    public function testBulkPriceRespectsLockAndPermission(): void
    {
        $app = $this->catalogApp();
        $c = $app->container->get('catalog');
        $a = $c->save(['name' => 'A', 'price' => 100]);
        $b = $c->save(['name' => 'B', 'price' => 200, 'price_locked' => 1]);
        $this->request('POST', '/yonetim/urunler/toplu', ['ids' => [$a, $b], 'action' => 'price', 'percent' => '10']);
        $this->assertSame(110.0, (float) $app->db()->value('SELECT price FROM products WHERE id = ?', [$a]));
        $this->assertSame(200.0, (float) $app->db()->value('SELECT price FROM products WHERE id = ?', [$b]), 'kilitli fiyat değişmemeli');
        $this->request('POST', '/yonetim/urunler/toplu', ['ids' => [$a], 'action' => 'deactivate']);
        $this->assertSame(0, (int) $app->db()->value('SELECT active FROM products WHERE id = ?', [$a]));
    }

    public function testDeleteCreatesRedirectAndSlugChangeRedirects(): void
    {
        $app = $this->catalogApp();
        $c = $app->container->get('catalog');
        $id = $c->save(['name' => 'Eski Ad', 'price' => 10]);
        $this->request('POST', "/yonetim/urunler/$id", ['name' => 'Eski Ad', 'slug' => 'yeni-ad', 'price' => '10', 'active' => '1']);
        $this->assertSame('/urun/yeni-ad', $app->db()->value("SELECT target FROM redirects WHERE source = '/urun/eski-ad'"));
        $this->request('POST', "/yonetim/urunler/$id/sil");
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM products'));
        $this->assertSame('/urunler', $app->db()->value("SELECT target FROM redirects WHERE source = '/urun/yeni-ad'"));
    }

    public function testCategoryDeleteBlockedWhenUsed(): void
    {
        $app = $this->catalogApp();
        $cat = (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'airfryer'");
        $app->container->get('catalog')->save(['name' => 'Fritöz', 'price' => 10, 'category_id' => $cat]);
        $this->request('POST', "/yonetim/kategoriler/$cat/sil");
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM categories WHERE id = ?', [$cat]));
        $parent = (int) $app->db()->value("SELECT id FROM categories WHERE slug = 'robot-supurgeler'");
        $this->request('POST', "/yonetim/kategoriler/$parent/sil");
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM categories WHERE id = ?', [$parent]), 'alt kategorisi olan silinmemeli');
    }

    public function testMediaRejectsNonImages(): void
    {
        $app = $this->catalogApp();
        $path = sys_get_temp_dir() . '/sp-fake-' . bin2hex(random_bytes(3)) . '.png';
        file_put_contents($path, "<?php echo 'kotu'; ?>");
        $this->assertThrows(fn() => $app->container->get('media')->storeFile($path, 'kotu.png'));
        @unlink($path);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM media'));
        // aynı görsel iki kez yüklenirse tek kayıt
        $img = $this->fakeImage(400, 300);
        $m1 = $app->container->get('media')->storeFile($img['tmp_name'], 'a.png');
        $m2 = $app->container->get('media')->storeFile($img['tmp_name'], 'b.png');
        $this->assertSame($m1['id'], $m2['id']);
        $this->assertSame(400, (int) $m1['width']);
    }

    public function testApiAuthScopesAndCrud(): void
    {
        $app = $this->catalogApp();
        $api = $app->container->get('api.auth');
        $read = $api->create('okuma', ['catalog:read'])['token'];
        $write = $api->create('yazma', ['catalog:write'], 1000)['token'];
        $h = fn(string $t) => ['HTTP_AUTHORIZATION' => 'Bearer ' . $t, 'CONTENT_TYPE' => 'application/json'];

        $this->assertSame(401, $this->request('GET', '/api/v1/products')->status);
        $this->assertSame(401, $this->request('GET', '/api/v1/products', [], ['HTTP_AUTHORIZATION' => 'Bearer sp_' . str_repeat('0', 48)])->status);

        $r = $this->request('POST', '/api/v1/products', [], $h($read), json_encode(['name' => 'X', 'price' => 10]));
        $this->assertSame(403, $r->status, 'okuma anahtarı yazamamalı');

        $r = $this->request('POST', '/api/v1/products', [], $h($write), json_encode(['name' => 'API Robot', 'price' => 999.5, 'sku' => 'API-1', 'stock' => 4]));
        $this->assertSame(201, $r->status, $r->body);
        $id = json_decode($r->body, true)['data']['id'];

        $r = $this->request('PATCH', '/api/v1/products/by-sku/API-1/stock', [], $h($write), json_encode(['delta' => -1]));
        $this->assertSame(3, json_decode($r->body, true)['data']['stock']);
        $r = $this->request('PATCH', "/api/v1/products/$id/stock", [], $h($write), json_encode(['stock' => 10]));
        $this->assertSame(10, json_decode($r->body, true)['data']['stock']);

        $r = $this->request('GET', '/api/v1/products?q=robot', [], $h($write));
        $this->assertSame(200, $r->status, 'yazma anahtarı okuyabilmeli');
        $body = json_decode($r->body, true);
        $this->assertSame(1, $body['meta']['total']);
        $this->assertSame('API Robot', $body['data'][0]['name']);
        $this->assertSame('1000', $r->headers['X-RateLimit-Limit']);

        $r = $this->request('POST', '/api/v1/products', [], $h($write), json_encode(['name' => 'Y', 'sku' => 'API-1', 'price' => 'abc']));
        $this->assertSame(422, $r->status);
        $this->assertSame(404, $this->request('GET', '/api/v1/products/999', [], $h($read))->status);
        $this->assertSame(200, $this->request('GET', '/api/v1/categories', [], $h($read))->status);
    }

    public function testApiRateLimit(): void
    {
        $app = $this->catalogApp();
        $t = $app->container->get('api.auth')->create('sinirli', ['catalog:read'], 10)['token'];
        $app->db()->update('api_keys', ['rate_limit' => 3], ['token_prefix' => substr($t, 0, 10)]);
        $codes = [];
        for ($i = 0; $i < 5; $i++) {
            $codes[] = $this->request('GET', '/api/v1/brands', [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $t])->status;
        }
        $this->assertSame([200, 200, 200, 429, 429], $codes);
    }

    public function testWebhookQueuedOnProductEvent(): void
    {
        $app = $this->catalogApp();
        $app->db()->insert('webhooks', ['url' => 'https://example.com/hook', 'events' => 'product.created product.stock_changed', 'secret' => 's', 'active' => 1, 'created_at' => $app->db()->now()]);
        $id = $app->container->get('catalog')->save(['name' => 'Hook', 'price' => 1, 'stock' => 2]);
        $app->container->get('catalog')->adjustStock($id, -1);
        $jobs = $app->db()->all("SELECT payload FROM jobs WHERE type = 'webhook.deliver'");
        $this->assertSame(2, count($jobs));
        $this->assertSame('product.stock_changed', json_decode($jobs[1]['payload'], true)['event']);
        $this->assertSame(1, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$id]));
    }

    public function testCombinations(): void
    {
        $c = Catalog::combinations([['name' => 'Renk', 'values' => ['S', 'B']], ['name' => 'Paket', 'values' => ['1', '2', '3']]]);
        $this->assertSame(6, count($c));
        $this->assertSame(['Renk' => 'S', 'Paket' => '1'], $c[0]);
    }

    public function testWatermarkOnlyOnStorefrontCopies(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'marketing']);
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/urunler/yeni', ['name' => 'Filigran Deneme Fırçası', 'price' => '199', 'stock' => '5', 'active' => '1', 'item_condition' => 'new'],
            [], '', ['images' => $this->fakeImage(1200, 1200)]);
        $p = $app->container->get('catalog')->findBySlug('filigran-deneme-fircasi');
        $path = (string) $p['images'][0]['path'];
        $media = $app->container->get('media');
        $plain = $media->url($path, 'large');
        $this->assertFalse(str_contains($this->request('GET', '/urun/' . $p['slug'])->body, '-wm'), 'filigran kapalıyken kopya yok');
        $r = $this->request('POST', '/yonetim/medya/filigran', ['enabled' => '1', 'position' => 'bottom-center', 'width_percent' => '30', 'opacity' => '40', 'margin_percent' => '4']);
        $this->assertSame(302, $r->status);
        $app2 = $app->container->get('media');
        $this->assertTrue((bool) $app2->watermark()?->active('large'), 'ayar kaydedildi: ' . json_encode($app2->watermark()?->config()) . ' tema=' . $app->view()->theme() . ' ' . setting('media.watermark'));
        $page = $this->request('GET', '/urun/' . $p['slug'])->body;
        $this->assertTrue((bool) preg_match('~/storage/uploads/([^"]+-large-wm[0-9a-f]{6}\.webp)~', $page, $m), 'ürün sayfasında filigranlı kopya');
                $this->assertTrue(is_file($media->absPath($m[1])), 'dosya: ' . $media->absPath($m[1]));
        $plainFile = $media->absPath($media->variantPath($path, 'large'));
        $this->assertTrue(is_file($plainFile), 'filigransız küçük sürüm duruyor');
        $this->assertNotSame(hash_file('sha256', $plainFile), hash_file('sha256', $media->absPath($m[1])));
        $this->assertTrue(is_file($media->absPath($path)), 'orijinal duruyor');
        // feed ve normal adres filigransız
        $feed = $this->request('GET', '/feed/google.xml')->body;
        $this->assertContains(basename($plain), $feed);
        $this->assertFalse(str_contains($feed, '-wm'), 'feed\'e filigransız görsel gider');
        $this->assertSame(200, $this->request('GET', '/yonetim/medya/filigran')->status);
        $this->assertSame(200, $this->request('GET', '/yonetim/medya/filigran/onizleme')->status);
        // kapatınca kopyalar silinir
        $this->request('POST', '/yonetim/medya/filigran', ['position' => 'bottom-center', 'width_percent' => '30', 'opacity' => '40', 'margin_percent' => '4']);
        $this->assertFalse(is_file($media->absPath($m[1])), 'kapatınca eski kopyalar silinir');
        $this->assertFalse(str_contains($this->request('GET', '/urun/' . $p['slug'])->body, '-wm'));
    }
}
