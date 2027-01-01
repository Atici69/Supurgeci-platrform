<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Catalog\ProductDescription as PD;

/**
 * Ürün açıklaması şablonu (2027-01-01). Örnek metinler canlı sitedeki ürünlerin açıklama biçimleridir:
 * robotlarda "br" kalıntılı düz yazı, dikeylerde tablo, parçalarda başlıklı HTML.
 */
final class ProductDescriptionTest extends TestCase
{
    private const STORE = ['free_limit' => 3000.0, 'dispatch' => '1-2 iş günü', 'exchange_days' => 14, 'return_url' => '/sayfa/iade-ve-degisim',
        'parts_url' => '/kategori/roborock-robot-supurge-yedek-parcalari', 'parts_label' => 'Roborock Robot Süpürge Yedek Parçaları: tüm parçaları gör'];

    private function app(): \Sp\Core\App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
    }

    private static function robot(): array
    {
        return ['name' => 'Süpürgeci ROBOROCK S8 Pro Akıllı Robot Süpürge Beyaz', 'brand_name' => 'Roborock', 'model' => '', 'sku' => '171236079',
            'short_description' => '', 'price' => 19316.9, 'warranty_months' => 24, 'item_condition' => 'new',
            'description' => 'S8 Pro Akıllı Robot Süpürge br br Temel Özellikler br Emiş Gücü: 10000 pa br Ses Seviyesi: 65 dB br Batarya: 5200 mAh br '
                . 'Batarya: 5200 mAh br Çalışma Süresi: 150dk br br Boyut : br br Ürün Ölçüleri: 392 x468x140mm br br br br',
            'specs' => [['k' => 'Ürün Tipi', 'v' => 'Akıllı Robot Süpürge'], ['k' => 'Maksimum emme gücü', 'v' => '10'], ['k' => 'Lazer navigasyon', 'v' => 'Evet']]];
    }

    private static function part(): array
    {
        return ['name' => "Süpürgeci Roborock Saros 20 Sonic Robot Süpürge Uyumlu 5'li Yedek Parça Seti", 'brand_name' => 'Süpürgeci', 'model' => '',
            'sku' => 'RB-YD-4356', 'short_description' => '', 'price' => 1147.9, 'warranty_months' => 24, 'item_condition' => 'new', 'specs' => [],
            'description' => '<p>Roborock Saros 20 Sonic robot süpürgenizi ilk günkü performansına döndüren 5 parçalık settir.</p>'
                . '<p><strong>Paket İçeriği:</strong> 1 adet ana fırça, 2 adet HEPA filtre, 2 adet yan fırça</p><p><strong>Uyumlu Model:</strong> Roborock Saros 20 Sonic</p>'
                . '<h3>Setteki Parçalar Ne İşe Yarar?</h3><ul><li><strong>Ana fırça:</strong> Kiri toz haznesine yönlendirir.</li><li><strong>Yan fırça:</strong> Köşeleri süpürür.</li></ul>'
                . '<h3>Nasıl Takılır?</h3><p>Robotu kapatın ve yumuşak bir zemine ters çevirin. Ana fırça kapağını açıp eski fırçayı çıkarın.</p>'
                . '<h3>Roborock Saros 20 Sonic için başka parça mı lazım?</h3><p><a href="/kategori/x">Tüm Roborock Saros 20 Sonic Yedek Parçalarını Gör →</a></p>'];
    }

    private static function sections(array $built): array
    {
        $out = [];
        foreach ($built['sections'] as $s) {
            $out[$s['id']] = $s;
        }
        return $out;
    }

    public function testRobotBrTokensBecomeFeaturesAndTable(): void
    {
        $this->app();
        $d = PD::build(self::robot(), 'robot-supurgeler', self::STORE);
        $s = self::sections($d);
        $this->assertSame(PD::ROBOT, $d['kind']);
        $this->assertFalse(isset($s['urun-hakkinda']), 'ürün adını tekrar eden satır tanıtım sayılmamalı');
        $this->assertSame(['Emiş Gücü: 10000 pa', 'Ses Seviyesi: 65 dB', 'Batarya: 5200 mAh', 'Çalışma Süresi: 150dk', 'Ürün Ölçüleri: 392 x468x140mm'],
            $s['one-cikanlar']['items'], 'tekrar eden ve boş değerli ("Boyut :") satırlar atılır');
        $keys = array_column($s['teknik-ozellikler']['items'], 'k');
        $this->assertSame(['Marka', 'Ürün Tipi', 'Maksimum emme gücü', 'Lazer navigasyon', 'Emiş Gücü'], array_slice($keys, 0, 5));
        $this->assertNotContains(' br ', json_encode($d, JSON_UNESCAPED_UNICODE));
        $this->assertFalse(isset($s['kutu-icerigi']), 'kutu içeriği verisi yoksa bölüm yok');
    }

    public function testDeviceHighlightsComeOnlyFromSpecsWithoutInventingUnits(): void
    {
        $this->app();
        $p = ['name' => 'Süpürgeci DYSON V8 Cyclone Şarjlı Dikey Süpürge', 'brand_name' => 'DYSON', 'price' => 16924.9, 'warranty_months' => 24, 'item_condition' => 'new',
            'description' => '<h3>Teknik Özellikler</h3><table><tr><th>Ürün Tipi</th><td>Şarjlı Dikey Süpürge</td></tr><tr><th>Özel Nitelikler</th><td>60 dakikaya varan çalışma süresi</td></tr></table>',
            'specs' => [['k' => 'Maksimum emme gücü', 'v' => '150'], ['k' => 'Toz haznesi', 'v' => '0.5 l'], ['k' => 'Evcil Hayvan Fırçası', 'v' => 'Hayır'],
                ['k' => 'Kutu İçeriği', 'v' => '3 Başlık, Şarj Cihazı ve Duvar Askı Aparatı'], ['k' => 'Üretici Garantisi', 'v' => '2 Yıl Resmi Distribütör Garantili'],
                ['k' => 'Ürün Tipi', 'v' => 'Şarjlı Dikey Süpürge']]];
        $s = self::sections(PD::build($p, 'dikey-supurgeler', self::STORE));
        $this->assertSame(['Toz haznesi: 0.5 l', 'Özel Nitelikler: 60 dakikaya varan çalışma süresi'], $s['one-cikanlar']['items'],
            '"150" birimsiz olduğu için, "Hayır" olan özellik hiç seçilmez');
        $this->assertSame(['3 Başlık', 'Şarj Cihazı', 'Duvar Askı Aparatı'], $s['kutu-icerigi']['items']);
        $this->assertSame('Kutu içeriği', $s['kutu-icerigi']['title']);
        $keys = array_column($s['teknik-ozellikler']['items'], 'k');
        $this->assertSame(1, count(array_keys($keys, 'Ürün Tipi')), 'açıklamadaki tabloyla aynı satır bir kez');
        $this->assertFalse(in_array('Kutu İçeriği', $keys, true));
        $this->assertContains('Üretici garantisi: 2 Yıl Resmi Distribütör Garantili', $s['garanti-kargo']['items'][0]['text']);
        $this->assertFalse(isset($s['diger-parcalar']), 'cihazlarda parça bağlantısı yok');
    }

    public function testPartSectionsFromHeadings(): void
    {
        $this->app();
        $d = PD::build(self::part(), 'robot-supurge-yedek-parcalari', self::STORE);
        $s = self::sections($d);
        $this->assertSame(PD::ROBOT_PART, $d['kind']);
        $this->assertContains('5 parçalık settir', $s['urun-hakkinda']['items'][0]);
        $this->assertSame(['1 adet ana fırça', '2 adet HEPA filtre', '2 adet yan fırça'], $s['kutu-icerigi']['items']);
        $this->assertSame('Paket içeriği', $s['kutu-icerigi']['title']);
        $this->assertSame(['Roborock Saros 20 Sonic'], $s['uyumlu-modeller']['items']);
        $this->assertSame('Setteki parçalar ne işe yarar?', $s['setteki-parcalar-ne-ise-yarar']['title']);
        $this->assertSame(['Robotu kapatın ve yumuşak bir zemine ters çevirin.', 'Ana fırça kapağını açıp eski fırçayı çıkarın.'], $s['nasil-takilir']['items']);
        $this->assertNotContains('başka parça mı lazım', json_encode($d, JSON_UNESCAPED_UNICODE), 'bağlantısı silinmiş "Tümünü gör" satırı atılır');
        $this->assertSame('/kategori/roborock-robot-supurge-yedek-parcalari', $s['diger-parcalar']['items'][0]['url']);
        $this->assertFalse(isset($s['teknik-ozellikler']), 'yalnızca marka satırı kalan tablo gösterilmez');
        $this->assertContains('robotunuza uymazsa', implode(' ', array_column($s['garanti-kargo']['items'], 'text')));
    }

    public function testStickPartKeepsRobotWordingFix(): void
    {
        $this->app();
        $p = ['name' => 'Süpürgeci Dyson V11 Absolute Uyumlu Ana Fırça Parça Kodu 970100-05', 'brand_name' => 'Süpürgeci', 'price' => 671.9, 'warranty_months' => 24,
            'item_condition' => 'new', 'specs' => [],
            'description' => '<p>Dyson V11 Absolute robot süpürge ile uyumlu yedek ana fırçadır.</p><h3>Nasıl Takılır?</h3><p>Robotu kapatın ve yumuşak bir zemine ters çevirin.</p>'];
        $d = PD::build($p, 'dikey-supurge-yedek-parcalari', ['parts_url' => '/kategori/dyson-v11-parcalari', 'parts_label' => 'Dyson V11 Parçaları: tüm parçaları gör'] + self::STORE);
        $all = json_encode($d, JSON_UNESCAPED_UNICODE);
        $this->assertSame(PD::DIKEY_PART, $d['kind']);
        $this->assertFalse((bool) preg_match('/robot/iu', $all), 'dikey parçada hiçbir yerde "robot" kalmamalı: ' . $all);
        $this->assertContains('Süpürgeyi kapatın ve şarjdan çıkarın.', $all);
        $this->assertContains('süpürgenize uymazsa', $all);
        $s = self::sections($d);
        $this->assertSame(['k' => 'Parça kodu', 'v' => '970100-05'], $s['teknik-ozellikler']['items'][1]);
    }

    public function testEmptyProductShowsOnlyServiceInfo(): void
    {
        $this->app();
        $d = PD::build(['name' => 'Süpürgeci Deneme Ürünü', 'price' => 100, 'warranty_months' => 0, 'item_condition' => 'new', 'specs' => [], 'description' => ''], '', self::STORE);
        $ids = array_column($d['sections'], 'id');
        $this->assertSame(['garanti-kargo'], $ids, 'verisi olmayan bölümler gizlenir, garanti yazısı da uydurulmaz');
        $this->assertNotContains('garanti', tr_lower(json_encode($d['sections'][0]['items'], JSON_UNESCAPED_UNICODE)));
    }

    public function testUsedProductSaysSoAndDoubleEncodedHtml(): void
    {
        $this->app();
        $p = ['name' => 'Süpürgeci Roborock S5 Max Robot Süpürge (İkinci El)', 'price' => 5000, 'warranty_months' => 3, 'item_condition' => 'used', 'specs' => [],
            'description' => '&lt;p&gt;Temiz kullanılmış, kutulu.&lt;/p&gt;&lt;p&gt;Kutu İçeriği: Robot, şarj istasyonu&lt;/p&gt;'];
        $s = self::sections(PD::build($p, 'robot-supurgeler', self::STORE));
        $this->assertSame(['Temiz kullanılmış, kutulu.'], $s['urun-hakkinda']['items']);
        $this->assertSame(['Robot', 'Şarj istasyonu'], $s['kutu-icerigi']['items']);
        $titles = array_column($s['garanti-kargo']['items'], 'title');
        $this->assertTrue(in_array('İkinci el', $titles, true), implode(',', $titles));
        $this->assertContains('3 ay garanti', $s['garanti-kargo']['items'][0]['text']);
    }

    public function testProductPageRendersTemplateAndCanBeTurnedOff(): void
    {
        $app = $this->app();
        $db = $app->db();
        $now = $db->now();
        $root = (int) $db->value("SELECT id FROM categories WHERE slug = 'robot-supurge-yedek-parcalari'") ?: $db->insert('categories', ['parent_id' => 0,
            'name' => 'Robot Süpürge Yedek Parçaları', 'slug' => 'robot-supurge-yedek-parcalari', 'description' => '', 'image_id' => 0, 'sort' => 0, 'active' => 1,
            'in_menu' => 1, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $app->container->get('catalog')->flush();
        $p = self::part();
        $id = $app->container->get('catalog')->save(['name' => $p['name'], 'price' => 1147.9, 'category_id' => $root, 'category_ids' => [$root], 'active' => 1,
            'stock' => 5, 'description' => $p['description']]);
        $slug = (string) $db->value('SELECT slug FROM products WHERE id = ?', [$id]);
        $stored = (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]);

        $body = $this->request('GET', '/urun/' . $slug)->body;
        $this->assertContains('class="pdx"', $body);
        $this->assertContains('<h3>Paket içeriği</h3>', $body);
        $this->assertContains('<ol class="pdx-steps">', $body);
        $this->assertContains('href="#pdx-nasil-takilir"', $body);
        $this->assertContains('Garanti, kargo ve iade', $body);
        $this->assertNotContains('data-tab="t-ship"', $body, 'kargo ve iade bilgisi şablonun içinde, ayrı sekme yok');
        $this->assertContains('Robot Süpürge Yedek Parçaları: tüm parçaları gör', $body);
        $this->assertSame($stored, (string) $db->value('SELECT description FROM products WHERE id = ?', [$id]), 'kayıtlı açıklama değişmez');

        $app->settings()->set('store.description_template', '0');
        $off = $this->request('GET', '/urun/' . $slug)->body;
        $this->assertNotContains('class="pdx"', $off);
        $this->assertContains('data-tab="t-ship"', $off);
    }

    /** 2027-01-01 (Rafımda'daki düzeltmenin aynısı): etiketleri silinmiş bitişik özellik metni tabloya ayrılır. */
    public function testGluedSpecTextIsSplitIntoTable(): void
    {
        $app = $this->app();
        $db = $app->db();
        $glued = 'Teknik ÖzelliklerÜrün TipiDikey SüpürgeMaksimum güç500Ses Seviyesi75Filtre tipiToz HazneliMaksimum toz haznesi hacmi1Ürün Genişlik0'
            . 'Şarj göstergesiHayırincl. HandstickHayırFrekans50 Hz / 60Renk (Üreticiye Göre)SiyahAğırlık3.0Kutu İçeriğiDikey Süpürge';
        $s = self::sections(PD::build(['name' => 'Süpürgeci FANTOM Hamarat P 1500 Elektrikli Dikey Süpürge Siyah', 'price' => 3325.9, 'warranty_months' => 24,
            'item_condition' => 'new', 'specs' => [], 'description' => $glued], 'dikey-supurgeler', self::STORE));
        $rows = array_map(fn($r) => $r['k'] . '=' . $r['v'], $s['teknik-ozellikler']['items']);
        foreach (['Ürün Tipi=Dikey Süpürge', 'Maksimum güç=500', 'Ses Seviyesi=75', 'Filtre tipi=Toz Hazneli', 'incl. Handstick=Hayır', 'Frekans=50 Hz / 60', 'Ağırlık=3.0'] as $row) {
            $this->assertTrue(in_array($row, $rows, true), $row . ' tabloda olmalı: ' . implode(' | ', $rows));
        }
        $this->assertSame(['Dikey Süpürge'], $s['kutu-icerigi']['items'], 'kutu içeriği kendi bölümünde');
        $this->assertFalse(isset($s['urun-hakkinda']), 'bitişik metin "Ürün hakkında" yazısı olarak kalmaz');
        $all = json_encode($s, JSON_UNESCAPED_UNICODE);
        $this->assertNotContains('ÖzelliklerÜrün', $all);
        $this->assertNotContains('Ürün Genişlik', $all, 'kaynakta 0 yazan (bilgi yok) değer gösterilmez');
        $this->assertNotContains('500 W', $all, 'birim uydurulmaz');

        // düz yazı bölünmez, yalnız boşluk ve noktalama düzelir (canlıdaki "tasarımı,Elde" ve "sağlar.;")
        $prose = '<p>iRobot Roomba ile evinizi temizleyin .Güçlü emiş sağlar,sessiz çalışır.LED ekranı vardır. Akıllı haritalama yapar.;</p>'
            . '<p>Kolay temizlenebilir turbo fırça tasarımı,Elde ve dik kullanım</p>';
        $s2 = self::sections(PD::build(['name' => 'Robot Süpürge', 'price' => 100, 'warranty_months' => 0, 'specs' => [], 'description' => $prose], 'robot-supurgeler', self::STORE));
        $this->assertSame(['iRobot Roomba ile evinizi temizleyin. Güçlü emiş sağlar, sessiz çalışır. LED ekranı vardır. Akıllı haritalama yapar.',
            'Kolay temizlenebilir turbo fırça tasarımı, Elde ve dik kullanım'], $s2['urun-hakkinda']['items']);

        // <dl> özellik listesi sayfada tabloya, kayıtta da tabloya döner (bitişik metnin kaynağı buydu)
        $cat = $app->container->get('catalog');
        $id3 = $cat->save(['name' => 'Dikey', 'price' => 100, 'stock' => 1, 'active' => 1,
            'description' => '<dl><dt>Ürün Tipi</dt><dd>Dikey Süpürge</dd><dt>Renk</dt><dd>Siyah</dd></dl>']);
        $stored = (string) $db->value('SELECT description FROM products WHERE id = ?', [$id3]);
        $this->assertContains('<table><tbody><tr><td>Ürün Tipi</td><td>Dikey Süpürge</td></tr>', $stored);
        $s3 = self::sections(PD::build(['name' => 'Dikey', 'price' => 100, 'specs' => [], 'description' => '<dl><dt>Renk</dt><dd>Siyah</dd><dt>Ağırlık</dt><dd>2 kg</dd></dl>'], '', self::STORE));
        $this->assertSame([['k' => 'Renk', 'v' => 'Siyah'], ['k' => 'Ağırlık', 'v' => '2 kg']], $s3['teknik-ozellikler']['items']);
    }

    /** Canlıdaki TORIMA FW-1000: değerlere yapışmış "br" ve tanıtım cümleleri Teknik özellikler tablosuna giriyordu. */
    public function testGluedBrAndMarketingLinesStayOutOfSpecTable(): void
    {
        $this->app();
        $d = '<ul><li>🌟 Torima FW-1000: Temizliğin Geleceği, Evinizin Yeni Kahramanı! 🚀</li><li>Çift Etkili Devrim: Artık önce süpür, sonra sil derdi yok! Aynı anda süpürür.</li></ul>'
            . '<p>Teknik Detaylar (Model: FW-1000)</p><p>Maksimum Çalışma Süresi: 30 dakikabr Çalışma Voltajı: 21.6 Vbr Pil: 2500 mAhbr Temiz Su Kapasitesi: 700 mlbr '
            . 'Ses Seviyesi: 80 dB (Normal bir elektrikli süpürgeye benzer ses seviyesindedir)</p>';
        $s = self::sections(PD::build(['name' => 'Süpürgeci TORIMA FW-1000 Islak Kuru Dikey Süpürge Beyaz', 'price' => 13591.9, 'warranty_months' => 24, 'item_condition' => 'new',
            'specs' => [['k' => 'Ürün Genişlik', 'v' => '0'], ['k' => 'Aralık', 'v' => '-']], 'description' => $d], 'dikey-supurgeler', self::STORE));
        $rows = array_map(fn($r) => $r['k'] . '=' . $r['v'], $s['teknik-ozellikler']['items']);
        $this->assertSame(['Maksimum Çalışma Süresi=30 dakika', 'Çalışma Voltajı=21.6 V', 'Pil=2500 mAh', 'Temiz Su Kapasitesi=700 ml',
            'Ses Seviyesi=80 dB (Normal bir elektrikli süpürgeye benzer ses seviyesindedir)'], $rows);
        $this->assertSame('🌟 Torima FW-1000: Temizliğin Geleceği, Evinizin Yeni Kahramanı! 🚀', $s['one-cikanlar']['items'][0], 'tanıtım satırı öne çıkanlarda kalır');
        $this->assertNotContains('Teknik Detaylar', json_encode($s, JSON_UNESCAPED_UNICODE));
    }

    public function testAdminReportCountsGluedDescriptions(): void
    {
        $app = $this->app();
        $cat = $app->container->get('catalog');
        $cat->save(['name' => 'FANTOM Hamarat P 1500', 'price' => 100, 'stock' => 1, 'active' => 1,
            'description' => 'Ürün TipiDikey SüpürgeMaksimum güç500Ses Seviyesi75Filtre tipiToz HazneliRenk (Üreticiye Göre)Siyah']);
        $cat->save(['name' => 'TORIMA FW-1000', 'price' => 100, 'stock' => 1, 'active' => 1, 'description' => '<p>Pil: 2500 mAhbr Temiz Su: 700 mlbr Kirli Su: 600 mlbr</p>']);
        $cat->save(['name' => 'Düz ürün', 'price' => 100, 'stock' => 1, 'active' => 1, 'description' => '<p>iRobot ile temizlik. LED ekranı vardır.</p>']);
        $this->loginAsAdmin();
        $admin = $this->request('GET', '/yonetim/urun-kontrol?sekme=aciklama')->body;
        $this->assertContains('Bitişik yazılmış açıklamalar', $admin);
        $this->assertContains('<strong>1</strong> üründe,', $admin);
        $this->assertContains('<strong>1</strong> üründe ayrıldı', $admin);
        $this->assertContains('FANTOM Hamarat P 1500', $admin);
        $this->assertContains('Ürün Tipi: Dikey Süpürge; Maksimum güç: 500', $admin);
        $this->assertNotContains('Düz ürün', $admin);
        $this->assertContains('Süpürge fiyatları', $this->request('GET', '/yonetim/urun-kontrol?sekme=fiyat')->body);
    }
}
