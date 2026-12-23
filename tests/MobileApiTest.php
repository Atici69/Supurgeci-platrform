<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Http\Client;

final class MobileApiTest extends TestCase
{
    private function mobileApp(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'marketing', 'compat', 'paytr', 'bankpos', 'mobileapi']);
        $s = $app->settings();
        $s->set('store.free_shipping_limit', '1000');
        $s->set('store.shipping_fee', '50');
        $s->set('marketing.auto_deals', '0');   // otomatik fırsat sırası ürün fiyatlarını değiştirmesin
        $s->set('pay.bank.akbank.active', '1');
        $s->set('pay.bank.akbank.client_id', '100200300');
        $s->setSecret('pay.bank.akbank.store_key', 'KEY');
        return $app;
    }

    /** @return array{0: int, 1: array} */
    private function api(string $method, string $path, array $json = [], string $token = '', string $cart = ''): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($token !== '') {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        if ($cart !== '') {
            $server['HTTP_X_CART_TOKEN'] = $cart;
        }
        $res = $this->request($method, '/api/app/v1' . $path, [], $server, $method === 'GET' ? '' : (string) json_encode($json));
        $this->assertFalse(isset($res->headers['Set-Cookie']), 'API çerez yazmaz');
        return [$res->status, (array) json_decode($res->body, true)];
    }

    public function testCatalogHomeAndFinder(): void
    {
        $app = $this->mobileApp();
        $cat = $app->container->get('catalog');
        $brand = $app->db()->insert('brands', ['name' => 'Roborock', 'slug' => 'roborock', 'active' => 1, 'featured' => 1, 'created_at' => $app->db()->now(), 'updated_at' => $app->db()->now()]);
        $p1 = $cat->save(['name' => 'Süpürgeci Roborock S7 Ana Fırça', 'price' => 450, 'compare_price' => 600, 'stock' => 5, 'track_stock' => 1, 'active' => 1, 'brand_id' => $brand]);
        $cat->save(['name' => 'Süpürgeci Filtre', 'price' => 120, 'stock' => 0, 'track_stock' => 1, 'active' => 1]);
        $cat->save(['name' => 'Gizli ürün', 'price' => 10, 'stock' => 3, 'active' => 0]);

        [$st, $cfg] = $this->api('GET', '/config');
        $this->assertSame(200, $st);
        $this->assertSame(1000.0, $cfg['data']['free_shipping_limit']);

        [, $home] = $this->api('GET', '/home');
        $this->assertSame('cok-satan', $home['data']['sections'][0]['key']);
        $firsat = array_values(array_filter($home['data']['sections'], fn($s) => $s['key'] === 'firsat'))[0];
        $this->assertSame([$p1], array_column($firsat['products'], 'id'));
        $this->assertSame(25, $firsat['products'][0]['discount_percent']);

        [, $list] = $this->api('GET', '/products?q=roborock&sort=ucuz');
        $this->assertSame(1, $list['meta']['total']);
        [, $all] = $this->api('GET', '/products');
        $this->assertSame(2, $all['meta']['total'], 'pasif ürün listelenmez');
        [$st404] = $this->api('GET', '/products/' . ($p1 + 2));
        $this->assertSame(404, $st404);
        [, $detail] = $this->api('GET', '/products/' . $p1);
        $this->assertSame('Roborock', $detail['data']['brand']);
        $this->assertFalse($detail['data']['is_favorite']);
        [, $bySlug] = $this->api('GET', '/products/slug/' . $app->db()->value('SELECT slug FROM products WHERE id = ?', [$p1]));
        $this->assertSame($p1, $bySlug['data']['id']);
        $this->assertSame('http://test.local/urun/', substr($bySlug['data']['url'], 0, 23));
        [, $byBrand] = $this->api('GET', '/products?brand_slug=roborock');
        $this->assertSame([$p1], array_column($byBrand['data'], 'id'));

        // parça bulucu: marka > model > uyumlu ürünler
        $compat = $app->container->get('compat');
        $model = $compat->saveModel(['brand_id' => $brand, 'name' => 'S7', 'active' => 1]);
        $compat->addProducts($model, [$p1]);
        [, $fb] = $this->api('GET', '/finder/brands');
        $this->assertSame(['Roborock'], array_column($fb['data'], 'name'));
        [, $fm] = $this->api('GET', '/finder/brands/' . $brand . '/models');
        $this->assertSame(['S7'], array_column($fm['data'], 'name'));
        [, $fp] = $this->api('GET', '/finder/models/' . $model . '/products');
        $this->assertSame([$p1], array_column($fp['data'], 'id'));
    }

    public function testGuestCartRegisterMergeCheckoutAndOrders(): void
    {
        $app = $this->mobileApp();
        $pid = $app->container->get('catalog')->save(['name' => 'Yan Fırça Seti', 'price' => 300, 'stock' => 10, 'track_stock' => 1, 'active' => 1]);

        // misafir sepeti: anahtar ilk eklemede döner
        [$st, $c] = $this->api('POST', '/cart/items', ['product_id' => $pid, 'qty' => 2]);
        $this->assertSame(200, $st);
        $cart = $c['data']['cart_token'];
        $this->assertSame(40, strlen($cart));
        $this->assertSame(650.0, $c['data']['totals']['grand_total'], '600 + 50 kargo');
        [, $c] = $this->api('POST', '/cart/items/' . $c['data']['items'][0]['id'], ['qty' => 4], '', $cart);
        $this->assertSame(1200.0, $c['data']['totals']['grand_total'], 'kargo ücretsiz eşiği');
        [$bad] = $this->api('POST', '/cart/items', ['product_id' => $pid, 'qty' => 50], '', $cart);
        $this->assertSame(422, $bad, 'stoktan fazla eklenemez');

        // kayıt: misafir sepeti hesaba bağlanır
        [$st, $reg] = $this->api('POST', '/auth/register', ['email' => 'Mobil@Test.local', 'password' => 'kisa', 'first_name' => 'Can', 'last_name' => 'Er', 'accept_terms' => true], '', $cart);
        $this->assertSame(422, $st);
        [$st, $reg] = $this->api('POST', '/auth/register', ['email' => 'mobil@test.local', 'password' => 'guclu-sifre-1', 'first_name' => 'Can', 'last_name' => 'Er',
            'accept_terms' => true, 'device' => 'Pixel 8'], '', $cart);
        $this->assertSame(201, $st);
        $token = $reg['data']['token'];
        $this->assertTrue(str_starts_with($token, 'spa_'));
        $this->assertSame(hash('sha256', $token), $app->db()->value('SELECT token_hash FROM mobile_tokens'), 'yalnızca özet saklanır');
        [, $me] = $this->api('GET', '/me', [], $token);
        $this->assertSame('mobil@test.local', $me['data']['email']);
        [$st401] = $this->api('GET', '/me', [], 'spa_' . str_repeat('a', 64));
        $this->assertSame(401, $st401);
        [, $c] = $this->api('GET', '/cart', [], $token);
        $this->assertSame(4, $c['data']['totals']['count'], 'sepet hesaba taşındı');

        // başka bir kullanıcı bu üyenin sepet anahtarıyla sepete erişemez
        [, $other] = $this->api('GET', '/cart', [], '', $c['data']['cart_token']);
        $this->assertSame(0, $other['data']['totals']['count']);

        // favori
        [, $f] = $this->api('POST', '/me/favorites/' . $pid, [], $token);
        $this->assertTrue($f['data']['is_favorite']);
        [, $favs] = $this->api('GET', '/me/favorites', [], $token);
        $this->assertSame([$pid], array_column($favs['data'], 'id'));

        // sipariş: sözleşme onayı zorunlu
        $ship = ['full_name' => 'Can Er', 'phone' => '0532 000 11 22', 'city' => 'Ankara', 'district' => 'Çankaya', 'address' => 'Kızılay Mah. No 1 Daire 2'];
        [$st, $e] = $this->api('POST', '/checkout', ['ship' => $ship, 'payment' => 'bank_akbank'], $token);
        $this->assertSame(422, $st);
        $this->assertContains('mesafeli satış', $e['error']);
        [, $opts] = $this->api('GET', '/checkout', [], $token);
        $this->assertSame(['bank_akbank'], array_column($opts['data']['payment_methods'], 'code'));
        [$st, $o] = $this->api('POST', '/checkout', ['ship' => $ship, 'payment' => 'bank_akbank', 'accept_terms' => true, 'save_address' => true], $token);
        $this->assertSame(201, $st);
        $this->assertSame(1200.0, $o['data']['grand_total']);
        $this->assertContains('/siparis/' . $o['data']['track_token'] . '/ode', (string) $o['data']['pay_url']);
        $pay = $this->request('GET', parse_url($o['data']['pay_url'], PHP_URL_PATH));
        $this->assertContains('bank-pay-form', $pay->body, 'ödeme sitenin güvenli sayfasında');

        [, $orders] = $this->api('GET', '/me/orders', [], $token);
        $this->assertSame($o['data']['number'], $orders['data'][0]['number']);
        [, $one] = $this->api('GET', '/me/orders/' . $o['data']['number'], [], $token);
        $this->assertSame('Ödeme bekleniyor', $one['data']['status_label']);
        $this->assertSame(4, $one['data']['items'][0]['qty']);
        $this->assertFalse(isset($one['data']['track_token']), 'iç alanlar dönmez');
        [, $addr] = $this->api('GET', '/me/addresses', [], $token);
        $this->assertSame('Çankaya', $addr['data'][0]['district']);

        // başkasının siparişi görülemez
        [, $reg2] = $this->api('POST', '/auth/register', ['email' => 'baska@test.local', 'password' => 'guclu-sifre-2', 'first_name' => 'Ece', 'last_name' => 'Su', 'accept_terms' => true]);
        [$st404] = $this->api('GET', '/me/orders/' . $o['data']['number'], [], $reg2['data']['token']);
        $this->assertSame(404, $st404);

        // çıkış: anahtar geçersizleşir
        $this->api('POST', '/auth/logout', [], $token);
        [$st] = $this->api('GET', '/me', [], $token);
        $this->assertSame(401, $st);
        [$st, $login] = $this->api('POST', '/auth/login', ['email' => 'mobil@test.local', 'password' => 'yanlis']);
        $this->assertSame(401, $st);
        [$st, $login] = $this->api('POST', '/auth/login', ['email' => 'mobil@test.local', 'password' => 'guclu-sifre-1']);
        $this->assertSame(200, $st);
    }

    public function testPushNotificationOnShipment(): void
    {
        $app = $this->mobileApp();
        $sent = [];
        $app->container->instance('http', new Client(function (string $m, string $u, array $h, string $b) use (&$sent) {
            $sent[] = ['url' => $u, 'body' => json_decode($b, true)];
            return ['status' => 200, 'body' => json_encode(['data' => [['status' => 'ok']]])];
        }));
        $app->settings()->set('mobile.push_enabled', '1');
        [, $reg] = $this->api('POST', '/auth/register', ['email' => 'push@test.local', 'password' => 'guclu-sifre-3', 'first_name' => 'Ali', 'last_name' => 'Gel', 'accept_terms' => true]);
        $token = $reg['data']['token'];
        [$st] = $this->api('POST', '/me/devices', ['push_token' => 'sahte'], $token);
        $this->assertSame(422, $st);
        [$st] = $this->api('POST', '/me/devices', ['push_token' => 'ExponentPushToken[abcDEF1234567890]', 'platform' => 'android'], $token);
        $this->assertSame(200, $st);
        $pid = $app->container->get('catalog')->save(['name' => 'Filtre', 'price' => 1500, 'stock' => 3, 'track_stock' => 1, 'active' => 1]);
        [, $c] = $this->api('POST', '/cart/items', ['product_id' => $pid], $token);
        [, $o] = $this->api('POST', '/checkout', ['payment' => 'bank_akbank', 'accept_terms' => true,
            'ship' => ['full_name' => 'Ali Gel', 'phone' => '0532 000 11 33', 'city' => 'Bursa', 'district' => 'Nilüfer', 'address' => 'Özlüce Mah. No 4 Daire 1']], $token);
        $orders = $app->container->get('orders');
        $id = (int) $orders->findByNumber($o['data']['number'])['id'];
        $orders->markPaid($id, 1, 'test');
        $orders->setStatus($id, 'shipped', '', true, 1, ['carrier' => 'aras', 'tracking_number' => '123']);
        $app->queue()->work(10);
        $titles = array_map(fn($x) => $x['body'][0]['title'] ?? '', array_filter($sent, fn($x) => str_contains($x['url'], 'exp.host')));
        $this->assertContains('Siparişiniz kargoda', implode('|', $titles));
        $this->assertSame('ExponentPushToken[abcDEF1234567890]', array_values(array_filter($sent, fn($x) => str_contains($x['url'], 'exp.host')))[0]['body'][0]['to']);
    }
}
