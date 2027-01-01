<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\System\AdminSearch;

final class AdminSearchTest extends TestCase
{
    private function app(): \Sp\Core\App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
    }

    /** @return array<string, list<array<string, string>>> grup adı => sonuçlar */
    private function search(string $q): array
    {
        $r = $this->request('GET', '/yonetim/arama?bicim=json&q=' . rawurlencode($q));
        $this->assertSame(200, $r->status, $q);
        $out = [];
        foreach ((array) json_decode($r->body, true)['groups'] as $g) {
            $out[$g['group']] = $g['items'];
        }
        return $out;
    }

    public function testFoldIgnoresTurkishLettersAndCase(): void
    {
        $this->assertSame('supurge istanbul isik', AdminSearch::fold('SÜPÜRGE  İstanbul IŞIK'));
        $this->assertFalse(AdminSearch::matches(['robot', 'filtre'], 'Robot Süpürge Yan Fırça'));
        $this->assertTrue(AdminSearch::matches(['supurge', 'firca'], 'Süpürge yan FIRÇA'));
        $this->assertSame('%__p_r_e%', AdminSearch::likePattern('supurge'));
        $this->assertSame('%a!%b!_%', AdminSearch::likePattern('a%b_'));
    }

    public function testPagesSettingsProductsOrdersCustomersAreFound(): void
    {
        $app = $this->app();
        $this->loginAsAdmin();
        $cat = $app->container->get('catalog');
        $cat->save(['name' => 'Roborock S7 Yan Fırça', 'sku' => 'RB-YF-7', 'price' => 250, 'stock' => 4, 'active' => 1]);
        $cat->save(['name' => 'Dyson V11 Filtre', 'sku' => 'DY-F11', 'price' => 900, 'stock' => 0, 'active' => 1]);
        $db = $app->db();
        $oid = $db->insert('orders', ['number' => 'SPG48213', 'track_token' => str_repeat('c', 40), 'email' => 'ayse@test.local', 'customer_name' => 'Ayşe Çınar',
            'phone' => '0555 111 22 33', 'status' => 'processing', 'payment_status' => 'paid', 'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '',
            'customer_note' => '', 'admin_note' => '', 'grand_total' => 1250, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $cid = $app->container->get('customers')->register(['email' => 'sukru@test.local', 'password' => 'sifre-12345678', 'first_name' => 'Şükrü', 'last_name' => 'Öztürk']);

        // menü sayfası, Türkçe harf yazmadan
        $g = $this->search('musteri');
        $this->assertSame('Müşteriler', $g['Sayfalar'][0]['label']);
        $this->assertContains('/yonetim/musteriler', $g['Sayfalar'][0]['url']);

        // ayar kutusu: ayarlar sayfasındaki kutuya giden adres
        $g = $this->search('mersis');
        $this->assertSame('MERSİS no', $g['Ayarlar'][0]['label']);
        $this->assertContains('/yonetim/ayarlar#ayar-site__mersis', $g['Ayarlar'][0]['url']);
        $this->assertContains('Ayarlar › Mağaza', $g['Ayarlar'][0]['hint']);
        $g = $this->search('bakım');
        $this->assertContains('#ayar-site__maintenance', $g['Ayarlar'][0]['url']);

        // ürün: ad ya da stok kodu, büyük/küçük ve Türkçe harf fark etmez
        $g = $this->search('yan firca');
        $this->assertSame('Roborock S7 Yan Fırça', $g['Ürünler'][0]['label']);
        $this->assertContains('Stokta 4', $g['Ürünler'][0]['hint']);
        $g = $this->search('dy-f11');
        $this->assertSame('Dyson V11 Filtre', $g['Ürünler'][0]['label']);
        $this->assertContains('Stok yok', $g['Ürünler'][0]['hint']);

        // sipariş numarası ve müşteri adı
        $g = $this->search('spg48213');
        $this->assertContains('/yonetim/siparisler/' . $oid, $g['Siparişler'][0]['url']);
        $this->assertContains('Hazırlanıyor', $g['Siparişler'][0]['hint']);
        $g = $this->search('ayse cinar');
        $this->assertSame('SPG48213 · Ayşe Çınar', $g['Siparişler'][0]['label']);
        $g = $this->search('SUKRU');
        $this->assertSame('Şükrü Öztürk', $g['Müşteriler'][0]['label']);
        $this->assertContains('/yonetim/musteriler/' . $cid, $g['Müşteriler'][0]['url']);

        // tek harf aramaz, sonuç yoksa boş
        $this->assertSame([], $this->search('a'));
        $this->assertSame([], $this->search('zzqqxx'));
    }

    public function testResultsFollowPermissions(): void
    {
        $app = $this->app();
        $app->container->get('catalog')->save(['name' => 'Gizli Fırça', 'sku' => 'GF-1', 'price' => 10, 'stock' => 1, 'active' => 1]);
        $app->auth()->createUser('destek@test.local', 'destek-sifre-123', 'Destek', ['support']);
        $rid = (int) $app->db()->value("SELECT id FROM roles WHERE slug = 'support'");
        $app->db()->insert('role_permissions', ['role_id' => $rid, 'permission' => 'catalog.view']);
        $this->request('POST', '/yonetim/giris', ['email' => 'destek@test.local', 'password' => 'destek-sifre-123']);
        $this->assertFalse($app->auth()->can('system.settings'));
        $this->assertSame([], $this->search('mersis'), 'ayar yetkisi yoksa ayar çıkmaz');
        $g = $this->search('gizli firca');
        $this->assertSame('Gizli Fırça', $g['Ürünler'][0]['label']);
        $this->assertFalse(isset($this->search('musteri')['Sayfalar']), 'yetkisi olmayan menü sayfası çıkmaz');

        // girişsiz arama olmaz
        $this->request('POST', '/yonetim/cikis');
        $this->assertSame(302, $this->request('GET', '/yonetim/arama?q=mersis')->status);
    }

    public function testSearchBoxPageAndSettingAnchorsRender(): void
    {
        $this->app();
        $this->loginAsAdmin();
        $r = $this->request('GET', '/yonetim');
        $this->assertContains('class="adm-search"', $r->body);
        $this->assertContains('Ctrl K', $r->body);
        $r = $this->request('GET', '/yonetim/ayarlar');
        $this->assertContains('id="ayar-site__phone"', $r->body);
        $this->assertContains('id="ayar-site__maintenance"', $r->body);
        // Enter ile (ya da JavaScript kapalıyken) sonuç sayfası
        $r = $this->request('GET', '/yonetim/arama?q=siparis');
        $this->assertSame(200, $r->status);
        $this->assertContains('Siparişler', $r->body);
        $this->assertContains('href="http://test.local/yonetim/siparisler"', $r->body);
        $r = $this->request('GET', '/yonetim/arama?q=%3Cscript%3E');
        $this->assertNotContains('<script>', $r->body);
    }
}
