<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Compat\Assistant;

final class AssistantTest extends TestCase
{
    private function shop(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'compat']);
        $db = $app->db();
        foreach (['Roborock', 'Dreame', 'Xiaomi', 'Süpürgeci'] as $b) {
            $db->insert('brands', ['name' => $b, 'slug' => slugify($b), 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        return $app;
    }

    private function part(\Sp\Core\App $app, string $name, int $stock = 5): int
    {
        $db = $app->db();
        return $app->container->get('catalog')->save(['name' => $name, 'price' => 170.9, 'stock' => $stock,
            'brand_id' => (int) $db->value('SELECT id FROM brands WHERE slug = ?', ['supurgeci']),
            'category_id' => (int) $db->value('SELECT id FROM categories WHERE slug = ?', ['firca-ve-filtre'])]);
    }

    /** @return array<string, mixed> */
    private function ask(string $q, string $extra = ''): array
    {
        $r = $this->request('GET', '/parca-asistani/sor?q=' . rawurlencode($q) . $extra, [], ['HTTP_ACCEPT' => 'application/json']);
        $this->assertSame(200, $r->status, mb_substr($r->body, 0, 300));
        return json_decode($r->body, true);
    }

    public function testModelsFromSupplierNames(): void
    {
        $cases = [
            ['Süpürgeci Roborock S7 Robot Süpürge Uyumlu Yan Fırça', 'Roborock', ['S7']],
            ['Süpürgeci Roborock S7 MaxV Robot Süpürge Uyumlu 2\'li Ana Fırça', 'Roborock', ['S7 MaxV']],
            ['Süpürgeci Roborock Saros 20 Sonic Robot Süpürge Uyumlu Yan Fırça', 'Roborock', ['Saros 20 Sonic']],
            ['Süpürgeci Roborock S7 5200mAh Uyumlu Robot Süpürge Pili Makaron', 'Roborock', ['S7']],
            ['Süpürgeci Xiaomi Mop 2 Pro 7000mAh Uyumlu Robot Süpürge Pili', 'Xiaomi', []],   // "Mop" durak kelimesi: güvenli taraf, yanlış model üretmez
            ['Süpürgeci Dreame L10s Ultra / L10s Pro Uyumlu Hepa Filtre', 'Dreame', ['L10s Ultra', 'L10s Pro']],
            ['Süpürgeci Dreame D9 Uyumlu Ana Fırça', 'Dreame', ['D9']],
            ['Süpürgeci Robogil Stella Robot Süpürge', 'Roborock', []],
            ['Süpürgeci Xiaomi X10+ (B101GL) Robot Süpürge Uyumlu 1\'li Yan Fırça- Yedek Parça', 'XIAOMI', ['X10+']],
            ['Süpürgeci Xiaomi Vacuum Cleaner 1S (SDJQR03RR) Robot Süpürge Uyumlu 2\'li Yan Fırça Seti', 'XIAOMI', ['Vacuum Cleaner 1S']],
            ['Süpürgeci Dyson V6 Cord-Free Süpürge Uyumlu Ana Fırça (Parça Kodu 966871-01)', 'DYSON', ['V6 Cord-Free']],
            ['Süpürgeci Ecovacs Deebot X2 Combo Robot Süpürge Uyumlu Ana Fırça', 'ECOVACS', ['Deebot X2 Combo']],
            ['Süpürgeci Roborock S7 Robor Süpürge Uyumlu Yan Fırça', 'Roborock', ['S7']],   // tedarikçi yazım hatası
            ['Süpürgeci Eufy RoboVac 11S Robot Süpürge Uyumlu Yan Fırça', 'EUFY', ['RoboVac 11S']],
        ];
        foreach ($cases as [$name, $brand, $want]) {
            $this->assertSame($want, Assistant::modelsFromName($name, $brand), $name);
        }
        $this->assertSame('x2 combo', Assistant::modelKey('Deebot X2 Combo'));
        $this->assertSame('1s', Assistant::modelKey('Vacuum Cleaner 1S'));
        $this->assertSame('x20 plus', Assistant::modelKey('X20+'));
    }

    public function testSeriesPrefixesPlusSignAndVariantChoice(): void
    {
        $app = $this->shop();
        $db = $app->db();
        foreach (['Ecovacs', 'Dyson'] as $b) {
            $db->insert('brands', ['name' => strtoupper($b), 'slug' => slugify($b), 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        $x20side = $this->part($app, 'Süpürgeci Xiaomi X20+ Robot Süpürge Uyumlu 1\'li Yan Fırça- Yedek Parça');
        $x20main = $this->part($app, 'Süpürgeci Xiaomi X20 Plus Robot Süpürge Uyumlu Ana Fırça');
        $this->part($app, 'Süpürgeci Xiaomi X20 Pro Robot Süpürge Uyumlu Ana Fırça');
        $t9a = $this->part($app, 'Süpürgeci Ecovacs Deebot T9 Robot Süpürge Uyumlu Yan Fırça');
        $t9b = $this->part($app, 'Süpürgeci Ecovacs T9 Robot Süpürge Uyumlu Ana Fırça');
        $this->part($app, 'Süpürgeci Dyson V6 Slim Uyumlu Ön Filtre - (Parça Kodu 965661-01)');
        $this->part($app, 'Süpürgeci Dyson V6 Animal Süpürge Uyumlu Ön Filtre - (Parça Kodu 965661-01)');

        // "X20+" ve "X20 Plus" aynı model
        $ids = array_column($this->ask('xiaomi x20+')['products'], 'id');
        sort($ids);
        $this->assertSame([$x20side, $x20main], $ids);
        $this->assertSame([$x20main], array_column($this->ask('Xiaomi X20 plus ana fırça')['products'], 'id'));
        // "Deebot T9" ile "T9" aynı model, "deebot" markayı da bulur
        $ids = array_column($this->ask('deebot t9')['products'], 'id');
        sort($ids);
        $this->assertSame([$t9a, $t9b], $ids);
        // "Dyson V6" tek model değil: hangisi olduğu sorulur
        $a = $this->ask('dyson v6 filtre');
        $this->assertSame([], $a['products']);
        $labels = array_column($a['chips'], 'label');
        sort($labels);
        $this->assertSame(['Dyson V6 Animal', 'Dyson V6 Slim'], $labels);
        $this->assertSame('Dyson V6 Slim filtre', array_values(array_filter($a['chips'], fn($c) => $c['label'] === 'Dyson V6 Slim'))[0]['q']);
    }

    public function testFindsPartsForModelAndPartType(): void
    {
        $app = $this->shop();
        $s7side = $this->part($app, 'Süpürgeci Roborock S7 Robot Süpürge Uyumlu Yan Fırça');
        $s7main = $this->part($app, 'Süpürgeci Roborock S7 Robot Süpürge Uyumlu Ana Fırça');
        $s7filter = $this->part($app, 'Süpürgeci Roborock S7 Robot Süpürge Uyumlu Hepa Filtre');
        $maxvSide = $this->part($app, 'Süpürgeci Roborock S7 MaxV Robot Süpürge Uyumlu Yan Fırça');
        $s70 = $this->part($app, 'Süpürgeci Roborock S70 Robot Süpürge Uyumlu Yan Fırça');
        $dreame = $this->part($app, 'Süpürgeci Dreame S7 Uyumlu Yan Fırça');

        // kesme işaretli ek, soru kelimeleri ve parça türü
        $a = $this->ask("Roborock S7'me hangi yan fırça uyar?");
        $this->assertSame([$s7side], array_column($a['products'], 'id'), 'yalnızca Roborock S7 yan fırçası; S7 MaxV, S70 ve Dreame S7 değil');
        $this->assertContains('Roborock S7', $a['text']);
        $labels = array_column($a['chips'], 'label');
        $this->assertTrue(in_array('Ana fırça', $labels, true) && in_array('Filtre', $labels, true), 'diğer parça türleri seçenek olarak: ' . implode(', ', $labels));
        $this->assertTrue(in_array('Roborock S7 MaxV mi?', $labels, true), 'benzer model önerisi');
        $this->assertSame(['b' => (int) $app->db()->value("SELECT id FROM brands WHERE slug = 'roborock'"), 'm' => 's7'], $a['ctx']);

        // "fırça" sorusu yan ve ana fırçayı getirir, filtreyi getirmez
        $ids = array_column($this->ask('roborock s7 fırça')['products'], 'id');
        sort($ids);
        $this->assertSame([$s7side, $s7main], $ids);

        // boşluksuz yazım ve ek: "s7maxv'ye"
        $this->assertSame([$maxvSide], array_column($this->ask("Roborock s7maxv'ye yan fırça")['products'], 'id'));

        // devam sorusu: yalnızca parça türü, önceki model bağlamıyla
        $b = (int) $app->db()->value("SELECT id FROM brands WHERE slug = 'roborock'");
        $this->assertSame([$s7filter], array_column($this->ask('filtre de var mı', '&b=' . $b . '&m=s7')['products'], 'id'));

        // aynı model adı iki markada: marka sorulur
        $c = $this->ask('S7 yan fırça');
        $this->assertSame([], $c['products']);
        $this->assertSame(['Dreame S7', 'Roborock S7'], (function ($x) { sort($x); return $x; })(array_column($c['chips'], 'label')));

        // yalnızca marka: modeller listelenir
        $d = $this->ask('Dreame');
        $this->assertSame([], $d['products']);
        $this->assertSame(['Dreame S7'], array_column($d['chips'], 'label'));

        // anlaşılmayan soru: marka önerileri, ürün yok
        $e = $this->ask('merhaba');
        $this->assertSame([], $e['products']);
        $this->assertContains('markasını ve modelini', $e['text']);
        unset($s70, $dreame);
    }

    public function testPartTypeMissingFallsBackToOtherPartsAndOutOfStockLast(): void
    {
        $app = $this->shop();
        $side = $this->part($app, 'Süpürgeci Dreame D9 Uyumlu Yan Fırça', 0);
        $filter = $this->part($app, 'Süpürgeci Dreame D9 Uyumlu Hepa Filtre');
        $a = $this->ask('dreame d9 toz torbası');
        $this->assertContains('bulamadım', $a['text']);
        $this->assertSame([$filter, $side], array_column($a['products'], 'id'), 'stokta olan önce');
        $this->assertFalse($a['products'][1]['in_stock']);
    }

    public function testWidgetPageListAndSettings(): void
    {
        $app = $this->shop();
        $p = $this->part($app, 'Süpürgeci Roborock Q7 Max Robot Süpürge Uyumlu Yan Fırça');
        for ($i = 1; $i <= 7; $i++) {
            $this->part($app, "Süpürgeci Roborock Q7 Max Robot Süpürge Uyumlu Mop Bezi $i");
        }
        $home = $this->request('GET', '/');
        $this->assertSame(200, $home->status);
        $this->assertContains('data-pa', $home->body);
        $this->assertContains('modules/compat/assets/assistant.js', $home->body);

        // JavaScript'siz sayfa: cevap sunucuda
        $page = $this->request('GET', '/parca-asistani?q=' . rawurlencode('Roborock Q7 Max yan fırça'));
        $this->assertSame(200, $page->status);
        $this->assertContains('Roborock Q7 Max ile uyumlu 1 yan fırça buldum', $page->body);
        $this->assertContains('name="product_id" value="' . $p . '"', $page->body);
        $this->assertContains('noindex', $page->body);
        $this->assertSame(1, substr_count($page->body, 'data-pa '), 'sayfada ikinci (yüzen) kutu olmamalı');

        // 6'dan fazla sonuç: Tümünü gör listesi
        $a = $this->ask('Roborock Q7 Max');
        $this->assertSame(6, count($a['products']));
        $this->assertContains('Tümünü gör (8)', $a['more']['label']);
        $list = $this->request('GET', parse_url($a['more']['url'], PHP_URL_PATH) . '?' . parse_url($a['more']['url'], PHP_URL_QUERY));
        $this->assertSame(200, $list->status);
        $this->assertContains('Roborock Q7 Max uyumlu parçalar', $list->body);
        $this->assertSame(404, $this->request('GET', '/parca-asistani/liste?b=999&m=yok')->status);

        // sepete ekle (JSON) sohbetten çalışır
        $r = $this->request('POST', '/sepet/ekle', ['product_id' => $p], ['HTTP_ACCEPT' => 'application/json']);
        $this->assertSame(200, $r->status, $r->body);

        // kapatılınca düğme ve sayfa yok
        $app->settings()->set('compat.assistant', '0');
        $this->assertNotContains('data-pa', $this->request('GET', '/')->body);
        $this->assertSame(404, $this->request('GET', '/parca-asistani')->status);
    }

    public function testAdminImportsModelsFromNames(): void
    {
        $app = $this->shop();
        $this->loginAsAdmin();
        $a = $this->part($app, 'Süpürgeci Roborock S8 Robot Süpürge Uyumlu Yan Fırça');
        $b = $this->part($app, 'Süpürgeci Roborock S8 Robot Süpürge Uyumlu Ana Fırça');
        $this->part($app, 'Süpürgeci Roborock S5 Robot Süpürge Uyumlu Yan Fırça');   // tek ürün: model olarak eklenmez
        $this->assertContains('Modelleri ürün adlarından oluştur', $this->request('GET', '/yonetim/parca-bulucu')->body);
        $r = $this->request('POST', '/yonetim/parca-bulucu/modelleri-al');
        $this->assertSame(302, $r->status);
        $db = $app->db();
        $this->assertSame(['S8'], array_column($db->all('SELECT name FROM device_models'), 'name'));
        $mid = (int) $db->value("SELECT id FROM device_models WHERE name = 'S8'");
        $linked = array_map('intval', array_column($db->all('SELECT product_id FROM product_models WHERE model_id = ? AND rejected = 0 ORDER BY product_id', [$mid]), 'product_id'));
        $this->assertSame([$a, $b], $linked);
        // ikinci çalıştırma bir şey eklemez
        $this->request('POST', '/yonetim/parca-bulucu/modelleri-al');
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM device_models'));
        // artık asistan parça bulucunun model sayfasına götürebilir ve ana sayfadaki seçici dolar
        $this->assertContains('data-finder', $this->request('GET', '/')->body);
    }

    public function testAiFallbackIsOffByDefaultAndOnlyExtracts(): void
    {
        $app = $this->shop();
        $this->part($app, 'Süpürgeci Roborock S7 Robot Süpürge Uyumlu Yan Fırça');
        // kapalıyken yapay zeka çağrılmaz (anahtar olsa bile)
        $this->assertSame('0', setting('compat.assistant_ai', '0'));
        $a = $this->ask('roborok es yedi yan fırça');
        $this->assertSame([], $a['products']);
    }
}
