<?php
declare(strict_types=1);

namespace Sp\Tests;

/**
 * Panelde Türkçe yazılmış tutarlar ("3.000", "79,90", "1.250,50 TL") doğru okunmalı.
 * Hata: "3.000" 3 TL sayılıyordu, bu yüzden her siparişte kargo bedava çıkıyordu.
 */
final class FreeShippingThresholdTest extends TestCase
{
    public function testParseNumberUnderstandsTurkishFormats(): void
    {
        $this->assertSame(3000.0, parse_number('3.000'));
        $this->assertSame(3000.0, parse_number('3.000 TL'));
        $this->assertSame(1250.5, parse_number('1.250,50'));
        $this->assertSame(1250.5, parse_number('1,250.50'));
        $this->assertSame(79.9, parse_number('79,90'));
        $this->assertSame(79.9, parse_number('79.90'));
        $this->assertSame(1000000.0, parse_number('1.000.000'));
        $this->assertSame(750.0, parse_number('₺750'));
        $this->assertSame(null, parse_number(''));
        $this->assertSame(null, parse_number('abc'));
    }

    private function cartApp(): \Sp\Core\App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
    }

    public function testStoredThousandsLimitDoesNotMakeEveryOrderFree(): void
    {
        $app = $this->cartApp();
        // canlıdaki gibi: panelden "3.000" kaydedilmiş
        $app->settings()->set('store.free_shipping_limit', '3.000');
        $app->settings()->set('store.shipping_fee', '79,90');
        $id = $app->container->get('catalog')->save(['name' => 'Yan Fırça', 'price' => 500, 'stock' => 10, 'track_stock' => 1, 'active' => 1]);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $id, 'qty' => '1']);
        $t = $app->container->get('cart')->totals();
        $this->assertSame(3000.0, $t['free_limit']);
        $this->assertSame(79.9, $t['shipping'], '500 TL siparişte kargo ücreti alınmalı');
        $this->assertSame(2500.0, $t['free_left']);
        $this->assertSame(3000.0, $app->container->get('storefront')->freeShippingLimit());
        // 6 adet = 3.000 TL: eşiğe ulaşınca kargo bedava
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $id, 'qty' => '5']);
        $t = $app->container->get('cart')->totals();
        $this->assertSame(0.0, $t['shipping']);
    }

    public function testSettingsFormSavesTurkishAmountsAsPlainNumbers(): void
    {
        $app = $this->cartApp();
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/ayarlar', ['store__free_shipping_limit' => '3.000', 'store__shipping_fee' => '79,90 TL']);
        $this->assertSame('3000', setting('store.free_shipping_limit'));
        $this->assertSame('79.9', setting('store.shipping_fee'));
    }
}
