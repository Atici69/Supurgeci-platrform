<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Modules\Importer\Detector;
use Sp\Modules\Importer\Importer;
use Sp\Modules\Importer\Pricing;
use Sp\Modules\Importer\Reader\SiteSource;

final class ImporterTest extends TestCase
{
    private function app2(): App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'importer']);
        $this->loginAsAdmin();
        return $app;
    }

    private function imp(App $app): Importer
    {
        return $app->container->get('importer');
    }

    private function tmpFile(string $content, string $ext): string
    {
        $f = tempnam(sys_get_temp_dir(), 'imp') . '.' . $ext;
        file_put_contents($f, $content);
        return $f;
    }

    /** Dosyayı kaynak olarak ekler ve inceler. */
    private function source(App $app, string $type, string $content, array $options = [], string $ext = ''): int
    {
        $imp = $this->imp($app);
        $name = $imp->storeLocal($this->tmpFile($content, $ext ?: $type), $type);
        $id = $imp->saveSource(['name' => 'Test', 'type' => $type, 'file_path' => $name, 'options' => $options + Importer::DEFAULT_OPTIONS]);
        $imp->analyze($id);
        return $id;
    }

    private function replaceFile(App $app, int $id, string $content, string $type): void
    {
        $imp = $this->imp($app);
        $imp->saveSource(['file_path' => $imp->storeLocal($this->tmpFile($content, $type), $type)], $id);
    }

    private function googleFeed(array $items): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel><title>Feed</title>';
        foreach ($items as $i) {
            $x .= '<item><g:id>' . $i[0] . '</g:id><title>' . htmlspecialchars($i[1]) . '</title><description>Açıklama ' . $i[0] . '</description>'
                . '<g:price>' . $i[2] . ' TRY</g:price><g:availability>' . $i[3] . '</g:availability><g:brand>Roborock</g:brand>'
                . '<g:product_type>Robot Süpürge &gt; Yedek Parça &gt; Fırça</g:product_type><g:gtin>86900000000' . $i[0] . '</g:gtin>'
                . '<g:image_link>https://cdn.example.com/' . $i[0] . '.jpg</g:image_link><g:additional_image_link>https://cdn.example.com/' . $i[0] . '-2.jpg</g:additional_image_link></item>';
        }
        return $x . '</channel></rss>';
    }

    public function testDetectorAndPricingBasics(): void
    {
        $this->assertSame(1234.56, Detector::number('1.234,56'));
        $this->assertSame(1299.9, Detector::number('1.299,90 TL'));
        $this->assertSame(12500.0, Detector::number('12.500'));
        $this->assertSame(null, Detector::number('abc'));
        $map = Detector::mapping([['UrunKodu' => 'A1', 'UrunAdi' => 'Yan fırça seti', 'BayiFiyati' => '100,50', 'StokAdedi' => '5', 'Marka' => 'Roborock',
            'Resimler/Resim' => ['https://x.com/1.jpg', 'https://x.com/2.jpg'], 'Barkod' => '8690000000011', 'Kategori' => 'Yedek Parça']]);
        $this->assertSame('UrunKodu', $map['sku']);
        $this->assertSame('UrunAdi', $map['name']);
        $this->assertSame('BayiFiyati', $map['cost']);
        $this->assertSame('StokAdedi', $map['stock']);
        $this->assertSame(['Resimler/Resim'], $map['images']);
        $this->assertSame('Barkod', $map['barcode']);
        $this->assertSame('UrunKodu', $map['external_id'], 'ürün no yoksa stok kodu kimlik olur');
        // 100 USD KDV hariç alış, kur 35, %40 kâr, ,90 yuvarlama: 100*35*1.2*1.4 = 5880 → 5880,90
        $p = Pricing::calculate(100.0, null, null, 'USD', 20, ['prices_include_vat' => 0, 'rounding' => 'x90', 'default_percent' => 40], [], ['USD' => 35.0]);
        $this->assertSame(5880.9, $p['price']);
        $this->assertSame(3500.0, $p['cost']);
        $this->assertSame(null, Pricing::calculate(100.0, null, null, 'USD', 20, [], [], []), 'kur yoksa satışa açılmaz');
        // kural: Roborock markasında %25
        $p = Pricing::calculate(100.0, null, null, 'TRY', 20, ['prices_include_vat' => 1, 'rounding' => 'none', 'default_percent' => 40],
            [['brand' => 'roborock', 'percent' => 25, 'fixed' => 0]], [], [], 'Roborock');
        $this->assertSame(125.0, $p['price']);
    }

    public function testGoogleFeedImportUpdateAndMissingProducts(): void
    {
        $app = $this->app2();
        $imp = $this->imp($app);
        $db = $app->db();
        $feed = $this->googleFeed([['1001', 'Roborock S7 Yan Fırça', '200.00', 'in stock'], ['1002', 'Roborock S7 Filtre', '150,00', 'in stock'],
            ['1003', 'Roborock Paspas', '90', 'out of stock'], ['1004', 'Roborock Ana Fırça', '300', 'in stock']]);
        $id = $this->source($app, 'xml', $feed, ['default_percent' => 40, 'rounding' => 'x90', 'prices_include_vat' => 1]);
        $s = $imp->source($id);
        $this->assertSame('rss/channel/item', $s['item_path']);
        $this->assertSame('g:id', $s['mapping']['external_id']);
        $this->assertSame('title', $s['mapping']['name']);
        $this->assertSame('g:price', $s['mapping']['price']);
        $this->assertSame('g:availability', $s['mapping']['stock']);
        $this->assertSame(['g:additional_image_link', 'g:image_link'], $s['mapping']['images']);
        $this->assertSame(4, $s['detected']['count']);
        $this->assertSame('Süpürgeci Roborock S7 Yan Fırça', $s['detected']['preview'][0]['name']);
        $this->assertSame(280.9, $s['detected']['preview'][0]['price']);

        $run = $imp->runNow($id);
        $this->assertSame('done', $run['status'], (string) $run['message']);
        $this->assertSame(4, (int) $run["created"], json_encode([$run, $db->all("SELECT * FROM import_items")], JSON_UNESCAPED_UNICODE));
        $p = $db->first("SELECT * FROM products WHERE supplier_code = '1001'");
        $this->assertSame('Süpürgeci Roborock S7 Yan Fırça', $p['name']);
        $this->assertSame(280.9, (float) $p['price']);
        $this->assertSame(10, (int) $p['stock'], '"in stock" varsayılan 10 adet');
        $this->assertSame(0, (int) $db->value("SELECT stock FROM products WHERE supplier_code = '1003'"));
        $this->assertSame('869000000001001', $p['barcode']);
        $path = array_column($app->container->get('catalog')->categoryPath((int) $p['category_id']), 'name');
        $this->assertSame(['Robot Süpürge', 'Yedek Parça', 'Fırça'], $path);
        $this->assertSame('Roborock', $db->value('SELECT name FROM brands WHERE id = ?', [$p['brand_id']]));
        $this->assertSame(4, (int) $db->value("SELECT COUNT(*) FROM jobs WHERE type = 'importer.images'"), 'her ürünün görselleri kuyruğa alınır');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM categories WHERE name = 'Fırça'"));

        // İkinci çalıştırma: hiçbir şey değişmedi
        $this->replaceFile($app, $id, $feed, 'xml');
        $run = $imp->runNow($id);
        $this->assertSame(4, (int) $run['unchanged']);
        $this->assertSame(4, (int) $db->value('SELECT COUNT(*) FROM products'), 'tekrarlanan ürün oluşmaz');

        // Fiyat değişti, 1004 kaynaktan kalktı, yeni ürün geldi; fiyatı kilitli ürün korunur
        $db->update('products', ['price_locked' => 1, 'price' => 999], ['supplier_code' => '1002']);
        $this->replaceFile($app, $id, $this->googleFeed([['1001', 'Roborock S7 Yan Fırça', '250.00', 'in stock'], ['1002', 'Roborock S7 Filtre', '160', 'in stock'],
            ['1003', 'Roborock Paspas', '90', 'in stock'], ['1005', 'Roborock Su Tankı', '400', 'in stock']]), 'xml');
        $run = $imp->runNow($id);
        $this->assertSame(1, (int) $run['created']);
        $this->assertSame(3, (int) $run['updated']);
        $this->assertSame(1, (int) $run['deactivated']);
        $this->assertSame(350.9, (float) $db->value("SELECT price FROM products WHERE supplier_code = '1001'"));
        $this->assertSame(999.0, (float) $db->value("SELECT price FROM products WHERE supplier_code = '1002'"), 'kilitli fiyat değişmez');
        $this->assertSame(10, (int) $db->value("SELECT stock FROM products WHERE supplier_code = '1003'"));
        $this->assertSame(0, (int) $db->value("SELECT stock FROM products WHERE supplier_code = '1004'"), 'kaynakta olmayan stoksuz yapılır');

        // Bozuk/yarım dosya: tek ürün geldi, diğerleri kapatılmaz
        $this->replaceFile($app, $id, $this->googleFeed([['1001', 'Roborock S7 Yan Fırça', '250.00', 'in stock']]), 'xml');
        $run = $imp->runNow($id);
        $this->assertSame(0, (int) $run['deactivated']);
        $this->assertContains('kapatılmadı', (string) $run['message']);
        $this->assertSame(10, (int) $db->value("SELECT stock FROM products WHERE supplier_code = '1005'"));
    }

    public function testCustomTurkishXmlWithCurrencyCategoryMapAndSpecs(): void
    {
        $app = $this->app2();
        $imp = $this->imp($app);
        $db = $app->db();
        $app->settings()->set('import.rate.usd', '35');
        $catalog = $app->container->get('catalog');
        $partsId = (int) $db->value("SELECT id FROM categories WHERE slug = 'yedek-parca-ve-aksesuar'") ?: (int) $db->insert('categories', ['parent_id' => 0,
            'name' => 'Yedek Parça ve Aksesuar', 'slug' => 'yedek-parca-ve-aksesuar', 'description' => '', 'active' => 1, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        $catalog->flush();
        $xml = '<?xml version="1.0" encoding="UTF-8"?><Urunler>'
            . '<Urun><UrunKodu>RB-01</UrunKodu><UrunAdi>Dreame L10s Yan Fırça</UrunAdi><BayiFiyati>10,00</BayiFiyati><ParaBirimi>USD</ParaBirimi><KDV>20</KDV>'
            . '<Stok>7</Stok><Marka>Dreame</Marka><AnaKategori>Aksesuar</AnaKategori><AltKategori>Yedek Parça ve Aksesuar</AltKategori>'
            . '<Resimler><Resim>https://cdn.x.com/a.jpg</Resim><Resim>https://cdn.x.com/b.jpg</Resim></Resimler>'
            . '<Ozellikler><Ozellik Ad="Renk">Beyaz</Ozellik><Ozellik Ad="Paket">2 adet</Ozellik></Ozellikler></Urun>'
            . '<Urun><UrunKodu>RB-02</UrunKodu><UrunAdi>Dreame Şarj Ünitesi</UrunAdi><BayiFiyati>50</BayiFiyati><ParaBirimi>USD</ParaBirimi><KDV>20</KDV>'
            . '<Stok>0</Stok><Marka>Dreame</Marka><AnaKategori>Elektronik</AnaKategori><AltKategori>Şarj</AltKategori></Urun>'
            . '</Urunler>';
        $id = $this->source($app, 'xml', $xml, ['prices_include_vat' => 0, 'rounding' => 'x90', 'default_percent' => 40]);
        $s = $imp->source($id);
        $this->assertSame('Urunler/Urun', $s['item_path']);
        $this->assertSame('BayiFiyati', $s['mapping']['cost']);
        $this->assertSame('ParaBirimi', $s['mapping']['currency']);
        $this->assertSame(['AltKategori', 'AnaKategori'], $s['mapping']['category'] ?? null, json_encode($s['mapping']));
        // Kategori alanlarının sırası elle düzeltildi; "Elektronik > Şarj" aktarılmasın
        $map = $s['mapping'];
        $map['category'] = ['AnaKategori', 'AltKategori'];
        $imp->saveSource(['mapping' => $map, 'category_map' => ['Elektronik > Şarj' => -1]], $id);
        $run = $imp->runNow($id);
        $this->assertSame('done', $run['status'], (string) $run['message']);
        $this->assertSame(1, (int) $run['created']);
        $this->assertSame(1, (int) $run['skipped']);
        $p = $db->first("SELECT * FROM products WHERE supplier_code = 'RB-01'");
        // 10 USD × 35 × 1,20 KDV × 1,40 = 588 → 588,90
        $this->assertSame(588.9, (float) $p['price']);
        $this->assertSame(350.0, (float) $p['cost']);
        $this->assertSame(7, (int) $p['stock']);
        $this->assertSame('RB-01', $p['sku']);
        $this->assertSame($partsId, (int) $p['category_id'], 'sitede aynı adlı kategori varsa ona eşleşir');
        $specs = json_decode((string) $p['specs'], true);
        $this->assertSame([['k' => 'Renk', 'v' => 'Beyaz'], ['k' => 'Paket', 'v' => '2 adet']], $specs);
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM import_items WHERE status = 'skipped'"));

        // Kur bilinmiyorsa ürün hatalı sayılır, yanlış fiyatla açılmaz
        $app->settings()->set('import.rate.usd', '');
        $imp->saveSource(['category_map' => []], $id);
        $db->delete('import_links', ['source_id' => $id]);
        $db->query('DELETE FROM products');
        $run = $imp->runNow($id);
        $this->assertSame(2, (int) $run['errors']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM products'));
        $this->assertContains('kuru bilinmiyor', (string) $db->value("SELECT message FROM import_items WHERE status = 'error' ORDER BY id DESC LIMIT 1"));
    }

    public function testCsvWindows1254SemicolonAndVariants(): void
    {
        $app = $this->app2();
        $imp = $this->imp($app);
        $db = $app->db();
        $csv = "Ana Ürün Kodu;Stok Kodu;Ürün Adı;Satış Fiyatı;Stok Adedi;Marka;Kategori;Renk;Görsel\r\n"
            . "PAS-1;PAS-1-B;Mop Paspas Beyaz;1.199,90;3;Roborock;Paspas;Beyaz;https://cdn.x.com/p1.jpg\r\n"
            . "PAS-1;PAS-1-S;Mop Paspas Siyah;1.199,90;0;Roborock;Paspas;Siyah;https://cdn.x.com/p2.jpg\r\n"
            . "TEK-1;TEK-1;Toz Torbası 3'lü;249,90;12;Dreame;Torba;;https://cdn.x.com/t.jpg\r\n";
        $id = $this->source($app, 'csv', (string) iconv('UTF-8', 'Windows-1254', $csv), ['default_percent' => 0, 'rounding' => 'none', 'name_prefix' => '']);
        $s = $imp->source($id);
        $this->assertSame('Ana Ürün Kodu', $s['mapping']['group'] ?? null, json_encode($s['mapping'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(['Renk'], $s['mapping']['variant'] ?? null);
        $this->assertSame('Satış Fiyatı', $s['mapping']['price']);
        $this->assertSame('Ürün Adı', $s['mapping']['name'], 'Windows-1254 başlıklar doğru okunur');
        $run = $imp->runNow($id);
        $this->assertSame('done', $run['status'], (string) $run['message']);
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM products'), 'iki renk tek ürün olur');
        $pid = (int) $db->value("SELECT id FROM products WHERE supplier_code = 'PAS-1'");
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$pid]));
        $this->assertSame(3, (int) $db->value('SELECT stock FROM products WHERE id = ?', [$pid]), 'ürün stoğu varyantların toplamı');
        $this->assertSame(['Beyaz', 'Siyah'], json_decode((string) $db->value("SELECT option_values FROM product_options WHERE product_id = ? AND name = 'Renk'", [$pid]), true));
        $this->assertSame(1199.9, (float) $db->value('SELECT price FROM products WHERE id = ?', [$pid]));
        $this->assertSame('Toz Torbası 3\'lü', $db->value("SELECT name FROM products WHERE supplier_code = 'TEK-1'"));

        // ikinci çalıştırmada stok güncellenir
        $this->replaceFile($app, $id, (string) iconv('UTF-8', 'Windows-1254', str_replace('Siyah;1.199,90;0;', 'Siyah;1.199,90;4;', $csv)), 'csv');
        $imp->runNow($id);
        $this->assertSame(7, (int) $db->value('SELECT stock FROM products WHERE id = ?', [$pid]));
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$pid]));
    }

    public function testZeroOneStockMeansAvailableAndBrokenNamesAreFixed(): void
    {
        $app = $this->app2();
        $imp = $this->imp($app);
        $db = $app->db();
        $csv = "Kod;Ürün Adı;Fiyat;Stok;Marka;Kategori\n";
        for ($i = 1; $i <= 12; $i++) {
            $csv .= "K$i;Deterjan $i;100;" . ($i === 12 ? 0 : 1) . ";Hikıng;Hikıng Batarya\n";
        }
        $id = $this->source($app, 'csv', $csv, ['default_percent' => 0, 'rounding' => 'none', 'name_prefix' => '', 'in_stock_qty' => 10]);
        $run = $imp->runNow($id);
        $this->assertSame('done', $run['status'], (string) $run['message']);
        $this->assertSame(10, (int) $db->value("SELECT stock FROM products WHERE supplier_code = 'K1'"), 'kaynakta hep 0/1 varsa 1 "stokta var" demek');
        $this->assertSame(0, (int) $db->value("SELECT stock FROM products WHERE supplier_code = 'K12'"));
        $this->assertSame(1, (int) ($imp->source($id)['options']['stock_binary_detected'] ?? 0));
        $this->assertSame(['Hiking'], array_column($db->all('SELECT name FROM brands'), 'name'), 'bozuk ad düzeltilir');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM categories WHERE name = 'Hiking Batarya'"));

        // panelde düzeltilen marka adı sonraki aktarımda yeni marka açtırmaz
        $db->update('brands', ['name' => 'HIKING Pro'], ['name' => 'Hiking']);
        $db->update('brands', ['name' => 'Hiking'], ['name' => 'HIKING Pro']);
        $imp->runNow($id);
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM brands'));

        // gerçek adet yazan kaynakta 1 adet 1 kalır
        $csv2 = "Kod;Ürün Adı;Fiyat;Stok\nA1;Fırça;50;1\n";
        for ($i = 2; $i <= 12; $i++) {
            $csv2 .= "A$i;Filtre $i;50;" . ($i * 3) . "\n";
        }
        $id2 = $this->source($app, 'csv', $csv2, ['default_percent' => 0, 'rounding' => 'none', 'name_prefix' => '']);
        $imp->runNow($id2);
        $this->assertSame(1, (int) $db->value("SELECT stock FROM products WHERE supplier_code = 'A1'"));
        $this->assertSame('Hiking', Importer::cleanName('Hikıng'));
        // eski kayıtları onaran güncelleme
        $db->update('brands', ['name' => 'Hikıng'], ['name' => 'Hiking']);
        $mig = require dirname(__DIR__) . '/modules/importer/migrations/2026_12_20_250001_fix_imported_names.php';
        $mig['up'](new \Sp\Core\Database\Schema($db));
        $this->assertSame(['Hiking'], array_column($db->all('SELECT name FROM brands'), 'name'));
        $this->assertSame('hiking', (string) $db->value('SELECT slug FROM brands'), 'adres değişmez');
        $this->assertSame('Süpürge Fırçası', Importer::cleanName(' Süpürge   Fırçası '));
    }

    public function testXlsxImport(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            return;
        }
        $app = $this->app2();
        $imp = $this->imp($app);
        $rows = [['SKU', 'Product Name', 'Price', 'Qty', 'Brand', 'Category', 'Image URL'],
            ['X-1', 'Xiaomi Filtre', '99,90', '5', 'Xiaomi', 'Filtre', 'https://cdn.x.com/x1.jpg'],
            ['X-2', 'Xiaomi Fırça', '149.9', '0', 'Xiaomi', 'Fırça', '']];
        $id = $this->source($app, 'xlsx', $this->xlsx($rows), ['default_percent' => 10, 'rounding' => 'int']);
        $s = $imp->source($id);
        $this->assertSame('Product Name', $s['mapping']['name']);
        $this->assertSame('Qty', $s['mapping']['stock']);
        $run = $imp->runNow($id);
        $this->assertSame(2, (int) $run['created'], (string) $run['message']);
        $this->assertSame(110.0, (float) $app->db()->value("SELECT price FROM products WHERE sku = 'X-1'"));
        $this->assertSame('Süpürgeci Xiaomi Filtre', $app->db()->value("SELECT name FROM products WHERE sku = 'X-1'"));
    }

    public function testSiteExtractReadsJsonLdAndBreadcrumb(): void
    {
        $html = '<html><head><meta property="og:image" content="https://shop.x.com/og.jpg">'
            . '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Roborock Q7 Yan Fırça","sku":"RG-77","gtin13":"8691234567890",'
            . '"brand":{"@type":"Brand","name":"Roborock"},"image":["https://shop.x.com/1.jpg","https://shop.x.com/2.jpg"],"description":"Uyumlu yan fırça",'
            . '"offers":{"@type":"Offer","price":"349.90","priceCurrency":"TRY","availability":"https://schema.org/InStock"}}</script>'
            . '<script type="application/ld+json">{"@type":"BreadcrumbList","itemListElement":[{"position":1,"name":"Anasayfa"},{"position":2,"name":"Yedek Parça"},{"position":3,"name":"Fırça"}]}</script>'
            . '</head><body></body></html>';
        $item = SiteSource::extract($html, 'https://shop.x.com/urun/q7-yan-firca');
        $this->assertSame('Roborock Q7 Yan Fırça', $item['name']);
        $this->assertSame('RG-77', $item['sku']);
        $this->assertSame('349.90', $item['price']);
        $this->assertSame('Roborock', $item['brand']);
        $this->assertSame(['https://shop.x.com/1.jpg', 'https://shop.x.com/2.jpg'], array_slice((array) $item['images'], 0, 2));
        $map = Detector::mapping([$item]);
        $this->assertSame('name', $map['name']);
        $this->assertSame('price', $map['price']);
        $app = $this->app2();
        $imp = $this->imp($app);
        $this->assertSame(['Yedek Parça', 'Fırça'], $imp->categoryPath((array) $item['category']));
    }

    public function testAdminScreensAndRunFromPanel(): void
    {
        $app = $this->app2();
        $id = $this->source($app, 'xml', $this->googleFeed([['2001', 'Ecovacs Fırça', '100', 'in stock'], ['2002', 'Ecovacs Filtre', '80', 'in stock']]));
        foreach (['/yonetim/aktarim', '/yonetim/aktarim/' . $id] as $p) {
            $r = $this->request('GET', $p);
            $this->assertSame(200, $r->status, $p . ' ' . mb_substr(strip_tags($r->body), 0, 400));
        }
        $this->assertContains('Sitede böyle görünecek', $this->request('GET', '/yonetim/aktarim/' . $id)->body);
        // panelden marjı değiştir ve kaydet
        $s = $this->imp($app)->source($id);
        $post = ['name' => 'Ecovacs', 'supplier' => 'Test', 'url' => '', 'item_path' => '', 'schedule_minutes' => '360', 'active' => '1',
            'opt_default_percent' => '50', 'opt_default_fixed' => '0', 'opt_rounding' => 'int', 'opt_price_base' => 'auto', 'opt_currency' => 'TRY', 'opt_default_vat' => '20',
            'opt_prices_include_vat' => '1', 'opt_compare_mode' => 'none', 'opt_compare_percent' => '0', 'opt_name_prefix' => 'Süpürgeci', 'opt_item_condition' => 'new',
            'opt_base_category_id' => '0', 'opt_create_new' => '1', 'opt_new_active' => '1', 'opt_create_categories' => '1', 'opt_create_brands' => '1',
            'opt_update_price' => '1', 'opt_update_stock' => '1', 'opt_in_stock_qty' => '10', 'opt_min_stock' => '0', 'opt_missing' => 'stock0'];
        foreach ($s['mapping'] as $t => $v) {
            $post['map_' . $t] = $v;
        }
        $r = $this->request('POST', '/yonetim/aktarim/' . $id, $post);
        $this->assertSame(302, $r->status);
        $s = $this->imp($app)->source($id);
        $this->assertSame(50.0, (float) $s['options']['default_percent']);
        $this->assertSame(360, (int) $s['schedule_minutes']);
        $this->assertSame('title', $s['mapping']['name'], 'eşleştirme formdan korunur');
        $r = $this->request('POST', '/yonetim/aktarim/' . $id . '/calistir');
        $this->assertSame(302, $r->status);
        $runId = (int) $app->db()->value('SELECT id FROM import_runs WHERE source_id = ? ORDER BY id DESC LIMIT 1', [$id]);
        for ($i = 0; $i < 10; $i++) {
            $app->queue()->work(5, 'importer.run');
        }
        $run = $app->db()->first('SELECT * FROM import_runs WHERE id = ?', [$runId]);
        $this->assertSame('done', $run['status'], (string) $run['message']);
        $this->assertSame(150.0, (float) $app->db()->value("SELECT price FROM products WHERE supplier_code = '2001'"));
        $this->assertSame(200, $this->request('GET', '/yonetim/aktarim/calisma/' . $runId)->status);
        $this->assertSame('done', json_decode($this->request('GET', '/yonetim/aktarim/calisma/' . $runId . '/durum')->body, true)['data']['status']);
        $csv = $this->request('GET', '/yonetim/aktarim/disari-aktar');
        $this->assertContains('Süpürgeci Ecovacs Fırça', $csv->body);
        $this->assertContains('"150,00"', $csv->body);
    }

    /** @param list<list<string>> $rows */
    private function xlsx(array $rows): string
    {
        $f = tempnam(sys_get_temp_dir(), 'xl') . '.xlsx';
        $z = new \ZipArchive();
        $z->open($f, \ZipArchive::CREATE);
        $strings = [];
        $sheet = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $ri => $row) {
            $sheet .= '<row r="' . ($ri + 1) . '">';
            foreach ($row as $ci => $v) {
                $ref = chr(65 + $ci) . ($ri + 1);
                if ($v === '') {
                    continue;
                }
                $strings[] = $v;
                $sheet .= '<c r="' . $ref . '" t="s"><v>' . (count($strings) - 1) . '</v></c>';
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';
        $sst = '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . implode('', array_map(fn($s) => '<si><t>' . htmlspecialchars($s) . '</t></si>', $strings)) . '</sst>';
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sayfa1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $z->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $z->addFromString('xl/sharedStrings.xml', $sst);
        $z->close();
        $c = (string) file_get_contents($f);
        @unlink($f);
        return $c;
    }
}
