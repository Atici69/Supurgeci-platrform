<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Storefront\Seo;

final class SeoTest extends TestCase
{
    public function testAutoTitleDescriptionAndKeywords(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $app->container->get('settings')->set('site.name', 'Süpürgeci');
        $robot = ['name' => 'ROBOROCK Qrevo L Pro İstasyonlu Robot Süpürge Beyaz', 'brand_name' => 'Roborock', 'price' => 40948.9, 'stock' => 3, 'track_stock' => 1, 'item_condition' => 'new'];
        $t = Seo::productTitle($robot);
        $this->assertTrue(str_ends_with($t, ' | Süpürgeci'), $t);
        $this->assertTrue(mb_strlen($t) <= Seo::TITLE_MAX, $t);
        $this->assertFalse(str_contains($t, 'Roborock ROBOROCK'), 'marka iki kez yazılmaz');
        $d = Seo::productDescription($robot);
        $this->assertContains("Süpürgeci'de 40.948,90 TL", $d);
        $this->assertContains('Stokta', $d);

        $part = ['name' => 'Süpürgeci Roborock S7 Robot Süpürge Uyumlu Yan Fırça', 'brand_name' => 'Süpürgeci', 'price' => 251.9, 'stock' => 0, 'track_stock' => 1];
        $this->assertSame('Roborock S7 Robot Süpürge Uyumlu Yan Fırça | Süpürgeci', Seo::productTitle($part));
        $this->assertContains('Uymazsa ücretsiz değişim', Seo::productDescription($part));
        $kw = Seo::productKeywords($part, 'Roborock Robot Süpürge Yedek Parçaları');
        $this->assertTrue(in_array('Roborock S7 yedek parça', $kw, true), implode(' / ', $kw));
        $this->assertTrue(in_array('Süpürgeci', $kw, true));

        $this->assertSame('Elle yazılmış', Seo::productTitle($part + ['seo_title' => 'Elle yazılmış']));
        $long = ['name' => str_repeat('Çok uzun ürün adı ', 12), 'price' => 10];
        $this->assertTrue(mb_strlen(Seo::productTitle($long)) <= Seo::TITLE_MAX);
        $this->assertTrue(mb_strlen(Seo::productDescription($long)) <= Seo::DESC_MAX + 20);

        $this->assertSame('Robot Süpürgeler Modelleri ve Fiyatları | Süpürgeci', Seo::listingTitle('Robot Süpürgeler'));
        $this->assertContains('120 ürün', Seo::listingDescription('Robot Süpürgeler', 120));
    }

    public function testProductPageHasAutoMetaAndRichSchema(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'shop', 'storefront']);
        $app->container->get('settings')->set('site.name', 'Süpürgeci');
        $id = $app->container->get('catalog')->save(['name' => 'Süpürgeci Dreame F9 Robot Süpürge Uyumlu Ana Fırça', 'price' => 300, 'active' => 1, 'stock' => 5, 'track_stock' => 1]);
        $slug = (string) $app->db()->value('SELECT slug FROM products WHERE id = ?', [$id]);
        $r = $this->request('GET', '/urun/' . $slug);
        $this->assertSame(200, $r->status);
        $this->assertContains('<title>Dreame F9 Robot Süpürge Uyumlu Ana Fırça | Süpürgeci</title>', $r->body);
        $this->assertContains('<meta name="keywords"', $r->body);
        $this->assertContains('"hasMerchantReturnPolicy"', $r->body);
        $this->assertContains('"seller"', $r->body);
    }
}
