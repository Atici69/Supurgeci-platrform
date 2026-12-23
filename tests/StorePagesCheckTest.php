<?php
declare(strict_types=1);

namespace Sp\Tests;

/**
 * 2026-12-23 canlı site sayfa sayfa kontrolünde bulunan sorunlar.
 */
final class StorePagesCheckTest extends TestCase
{
    private function app(): \Sp\Core\App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
    }

    public function testWhatsappNumberGetsCountryCode(): void
    {
        // Canlıda numara 0 ile yazılmıştı: wa.me/05458959469 açılmıyor
        $this->assertSame('905458959469', whatsapp_number('05458959469'));
        $this->assertSame('905458959469', whatsapp_number('0545 895 94 69'));
        $this->assertSame('905458959469', whatsapp_number('5458959469'));
        $this->assertSame('905458959469', whatsapp_number('+90 545 895 94 69'));
        $this->assertSame('905458959469', whatsapp_number('00905458959469'));
        $this->assertSame('905458959469', whatsapp_number('905458959469'));
        $this->assertSame('', whatsapp_number(''));
        $this->assertSame('', whatsapp_number('123'));
    }

    public function testWhatsappLinksOnStoreUseInternationalNumber(): void
    {
        $app = $this->app();
        $app->settings()->set('site.whatsapp', '05458959469');
        $body = $this->request('GET', '/')->body;
        $this->assertContains('wa.me/905458959469', $body);
        $this->assertFalse(str_contains($body, 'wa.me/0545'), 'başında 0 olan wa.me bağlantısı kalmamalı');
    }

    public function testNoFeeMeansNoAddMoreBar(): void
    {
        $app = $this->app();
        // Canlıdaki durum: sınır 3.000, kargo ücreti girilmemiş → kargo ücretsiz ama çubuk "daha ekleyin" diyordu
        $app->settings()->set('store.free_shipping_limit', '3.000');
        $app->settings()->set('store.shipping_fee', '');
        $id = $app->container->get('catalog')->save(['name' => 'Rulo Fırça', 'price' => 671.90, 'stock' => 10, 'track_stock' => 1, 'active' => 1]);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $id, 'qty' => '1']);
        $t = $app->container->get('cart')->totals();
        $this->assertSame(0.0, $t['shipping']);
        $this->assertSame(0.0, $t['free_left']);
        $body = $this->request('GET', '/sepet')->body;
        $this->assertFalse(str_contains($body, 'daha ekleyin'), 'kargo zaten ücretsizken "daha ekleyin" yazmamalı');

        // Ücret girilince çubuk ve ücret birlikte görünür
        $app->settings()->set('store.shipping_fee', '79,90');
        $t = $app->container->get('cart')->totals();
        $this->assertSame(79.9, $t['shipping']);
        $this->assertSame(2328.1, $t['free_left']);
        $this->assertContains('daha ekleyin', $this->request('GET', '/sepet')->body);
    }

    public function testCartButtonIsNotStyledAsUnderlinedLink(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__) . '/themes/supurgeci/assets/css/store.css');
        // .summary a kuralı .btn-primary'yi eziyordu: "Siparişi tamamla" mavi üstüne mavi
        $this->assertContains('.summary a:not(.btn)', $css);
        $this->assertFalse(str_contains($css, '.terms a,.summary a{'), 'özet bağlantı kuralı düğmeleri kapsamamalı');
        $this->assertFalse((bool) preg_match('~(^|})\s*\.btn-block\{display:block;width:100%;text-align:left\}~', $css), 'banka POS kuralı tüm düğmelerin yazısını sola itmemeli');
        $this->assertContains('[hidden]{display:none!important}', $css);
    }

    public function testDashboardWarnsAboutMissingPaymentFeeAndEmptyLegalPages(): void
    {
        $app = $this->app();
        $app->settings()->set('store.free_shipping_limit', '3000');
        $app->settings()->set('store.shipping_fee', '');
        $w = (array) $app->events()->filter('admin.dashboard.warnings', []);
        $text = implode("\n", array_column($w, 'message'));
        $this->assertContains('Açık ödeme yöntemi yok', $text);
        $this->assertContains('Kargo ücreti girilmemiş', $text);
        $this->assertContains('Mesafeli Satış Sözleşmesi', $text);
    }

    public function testEmptyListingSaysSectionIsEmptyNotFilters(): void
    {
        $this->app();
        $body = $this->request('GET', '/kampanyalar')->body;
        $this->assertContains('Bu bölümde şu an satışta ürün yok', $body);
        $this->assertFalse(str_contains($body, 'pill-sale'), 'indirimli ürün yokken Kampanyalar düğmesi görünmemeli');
        $this->assertContains('için ürün bulamadık', $this->request('GET', '/ara?q=yokboyle')->body);
    }

    public function testContactPageShowsStoreContactsAndTokens(): void
    {
        $app = $this->app();
        $app->settings()->set('site.whatsapp', '05458959469');
        $app->settings()->set('site.email', 'info@example.com');
        $body = $this->request('GET', '/sayfa/iletisim')->body;
        $this->assertContains('info@example.com', $body);
        $this->assertContains('wa.me/905458959469', $body);
        $this->assertFalse(str_contains($body, 'içeriği hazırlanıyor'));

        $app->settings()->set('site.company', 'Örnek Ticaret Ltd. Şti.');
        $app->db()->update('pages', ['body' => '<p>Satıcı: {{unvan}}</p>'], ['slug' => 'mesafeli-satis-sozlesmesi']);
        $this->assertContains('Satıcı: Örnek Ticaret Ltd. Şti.', $this->request('GET', '/sayfa/mesafeli-satis-sozlesmesi')->body);
    }

    public function testBuybackPrivacyLinkPointsToExistingPage(): void
    {
        $tpl = (string) file_get_contents(dirname(__DIR__) . '/themes/supurgeci/buyback.php');
        $this->assertFalse(str_contains($tpl, "url('/sayfa/kvkk')"), '/sayfa/kvkk 404 veriyordu');
        $this->assertContains("url('/sayfa/gizlilik-ve-kvkk')", $tpl);
    }

    public function testGuestAccountRedirectIsNotAnError(): void
    {
        $this->app();
        $r = $this->request('GET', '/hesabim');
        $this->assertSame(302, $r->status);
        $body = $this->request('GET', '/hesabim/giris')->body;
        $this->assertContains('flash-info', $body);
    }

    public function testStickPartDescriptionsLoseRobotWording(): void
    {
        $live = '<p>Dyson V11 Absolute robot süpürge ile uyumlu yedek ana fırçadır.</p><h3>Nasıl Takılır?</h3>'
            . '<p>Robotu kapatın ve yumuşak bir zemine ters çevirin. Ana fırça kapağının mandallarına bastırıp kapağı açın.</p>'
            . '<a href="/kategori/robot-supurge-yedek-parcalari">Tüm parçalar</a>';
        $f = \Sp\Modules\Catalog\StickPartText::fix($live);
        $this->assertContains('Dyson V11 Absolute süpürge ile uyumlu', $f);
        $this->assertContains('Süpürgeyi kapatın ve şarjdan çıkarın.', $f);
        $this->assertContains('Parçanın takılı olduğu yuvayı açın.', $f);
        $this->assertContains('href="/kategori/robot-supurge-yedek-parcalari"', $f, 'bağlantı adresi değişmemeli');
        $this->assertSame('Süpürgenizin fırçası', \Sp\Modules\Catalog\StickPartText::fix('Robotunuzun fırçası'));
        $this->assertSame('Roborock S7 yan fırça', \Sp\Modules\Catalog\StickPartText::fix('Roborock S7 yan fırça'), 'Roborock kelimesine dokunmamalı');
    }

    public function testStickPartFixOnlyTouchesStickPartsCategory(): void
    {
        $app = $this->app();
        $db = $app->db();
        $now = $db->now();
        $mk = fn(string $name, string $slug, int $parent = 0) => $db->insert('categories', ['parent_id' => $parent, 'name' => $name, 'slug' => $slug,
            'description' => '', 'image_id' => 0, 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0,
            'created_at' => $now, 'updated_at' => $now]);
        $stick = (int) $db->value("SELECT id FROM categories WHERE slug = 'dikey-supurge-yedek-parcalari'") ?: $mk('Dikey Süpürge Yedek Parçaları', 'dikey-supurge-yedek-parcalari');
        $dyson = $mk('Dyson V11 Serisi', 'dyson-v11-serisi-test', $stick);
        $robot = (int) $db->value("SELECT id FROM categories WHERE slug = 'robot-supurge-yedek-parcalari'") ?: $mk('Robot Süpürge Yedek Parçaları', 'robot-supurge-yedek-parcalari');
        $app->container->get('catalog')->flush();
        $c = $app->container->get('catalog');
        $a = $c->save(['name' => 'Dyson V11 Rulo Fırça', 'price' => 671.9, 'category_id' => $dyson, 'category_ids' => [$dyson], 'active' => 1, 'stock' => 3,
            'description' => '<p>Dyson V11 robot süpürge ile uyumlu. Robotu kapatın ve yumuşak bir zemine ters çevirin.</p>']);
        $b = $c->save(['name' => 'Roborock S7 Yan Fırça', 'price' => 100, 'category_id' => $robot, 'category_ids' => [$robot], 'active' => 1, 'stock' => 3,
            'description' => '<p>Roborock S7 robot süpürge ile uyumlu. Robotu kapatın.</p>']);

        // Sayfada düzeltilmiş görünür (kayıt değişmeden de)
        $slug = (string) $db->value('SELECT slug FROM products WHERE id = ?', [$a]);
        $page = $this->request('GET', '/urun/' . $slug)->body;
        $this->assertContains('Dyson V11 süpürge ile uyumlu', $page);
        $this->assertContains('Süpürgeyi kapatın', $page);

        $n = \Sp\Modules\Catalog\StickPartText::fixStored($db);
        $this->assertSame(1, $n);
        $this->assertContains('Süpürgeyi kapatın ve şarjdan çıkarın.', (string) $db->value('SELECT description FROM products WHERE id = ?', [$a]));
        $this->assertContains('Robotu kapatın', (string) $db->value('SELECT description FROM products WHERE id = ?', [$b]), 'robot parçalarına dokunulmamalı');
        $this->assertSame(0, \Sp\Modules\Catalog\StickPartText::fixStored($db), 'ikinci kez çalışınca değişiklik yok');
    }
}
