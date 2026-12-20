<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Storefront\ProductSeo;

final class ProductSeoTest extends TestCase
{
    public function testGeneratedTitleIncludesSiteBrandAndFitsLimit(): void
    {
        $title = ProductSeo::title([
            'name' => 'Roborock Q8 Max robot süpürge ana fırça seti',
            'brand_name' => 'Roborock',
            'model' => 'Q8 Max',
        ]);

        $this->assertContains('Süpürgeci', $title);
        $this->assertTrue(mb_strlen($title, 'UTF-8') <= 65, 'SEO başlığı 65 karakteri aşmamalı.');
    }

    public function testGeneratedDescriptionIncludesSiteBrandAndFitsLimit(): void
    {
        $description = ProductSeo::description([
            'name' => 'Ana fırça seti',
            'brand_name' => 'Roborock',
            'model' => 'S8',
            'short_description' => '<p>Roborock S8 ile uyumlu yedek parça.</p>',
        ]);

        $this->assertContains('Süpürgeci', $description);
        $this->assertNotContains('<p>', $description);
        $this->assertTrue(mb_strlen($description, 'UTF-8') <= 160, 'Meta açıklaması 160 karakteri aşmamalı.');
    }

    public function testLongManualTitleKeepsBrandInsideVisibleLimit(): void
    {
        $title = ProductSeo::brandTitle(str_repeat('Ürün açıklaması ', 8) . ' Süpürgeci');

        $this->assertContains('Süpürgeci', $title);
        $this->assertTrue(mb_strlen($title, 'UTF-8') <= 65, 'Uzun manuel başlık 65 karakteri aşmamalı.');
    }

    public function testLongManualDescriptionKeepsBrandInsideVisibleLimit(): void
    {
        $description = ProductSeo::brandDescription(str_repeat('Ürün açıklaması ', 14) . ' Süpürgeci');

        $this->assertContains('Süpürgeci', $description);
        $this->assertTrue(mb_strlen($description, 'UTF-8') <= 160, 'Uzun manuel açıklama 160 karakteri aşmamalı.');
    }

    public function testManualMetadataWithoutBrandGetsBrandSuffix(): void
    {
        $title = ProductSeo::brandTitle('Roborock S8 ana fırça');
        $description = ProductSeo::brandDescription('Roborock S8 ile uyumlu ana fırça seti.');

        $this->assertContains('Süpürgeci', $title);
        $this->assertContains('Süpürgeci', $description);
    }
}
