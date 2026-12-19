<?php
declare(strict_types=1);

namespace Sp\Tests;

final class ExportTest extends TestCase
{
    public function testProductFieldsZonesQuoteTaxAndCustoms(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'export']);
        $this->loginAsAdmin();
        $app->settings()->set('import.rate.eur', '40');
        $this->assertSame(200, $this->request('GET', '/yonetim/ihracat')->status);
        $form = $this->request('GET', '/yonetim/urunler/yeni');
        $this->assertContains('Yurt dışı satış', $form->body);
        $catalog = $app->container->get('catalog');
        $pid = $catalog->save(['name' => 'Yan fırça', 'price' => 600, 'stock' => 5, 'vat_rate' => 20, 'weight' => 0.2, 'desi' => 1]);
        $ex = $app->container->get('export');
        $ex->saveProduct($pid, ['hs_code' => '8508.70.00.00.00', 'origin' => 'cn', 'net_weight' => '0,25', 'length' => '20', 'width' => '10', 'height' => '5',
            'battery' => 'none', 'exportable' => '1', 'name_en' => 'Side brush', 'description_en' => '<p>Fits <script>x</script>S7</p>']);
        $x = $ex->product($pid);
        $this->assertSame('CN', $x['origin']);
        $this->assertSame(0.25, (float) $x['net_weight']);
        $this->assertNotContains('<script>', $x['description_en']);

        // bölge ve tarife
        $this->request('POST', '/yonetim/ihracat/bolge', ['name' => 'AB', 'countries' => 'de, FR nl xx1', 'currency' => 'EUR', 'rates' => "0,5 kg; 14,90\n2 kg; 24,90\nbozuk",
            'carrier' => 'PTT', 'days_min' => '3', 'days_max' => '7', 'active' => '1']);
        $zone = $ex->zoneFor('de');
        $this->assertSame(['DE', 'FR', 'NL'], $zone['country_list']);
        // ağırlık: hacimsel 20×10×5/5000 = 0,2; gerçek 0,25×1,1 = 0,275 → 2 adet 0,55 kg → 2 kg kademesi
        $kg = $ex->weight([['product_id' => $pid, 'qty' => 2]]);
        $this->assertSame(0.55, $kg);
        $this->assertSame(24.9, $ex->quote('DE', $kg)['price']);
        $this->assertSame(null, $ex->quote('US', 1), 'tarifede olmayan ülke');
        $this->assertSame(null, $ex->quote('DE', 30), 'en yüksek kademeyi aşan ağırlık');

        // vergi kuralı
        $this->assertFalse($ex->taxRule('TR', 100)['vat_free']);
        $this->assertTrue($ex->taxRule('US', 100)['vat_free']);
        $this->assertContains('IOSS numarası yok', $ex->taxRule('DE', 100)['note']);
        $app->settings()->set('export.ioss', 'IM2760000000');
        $this->assertSame('IM2760000000', $ex->taxRule('FR', 100)['ioss']);
        $this->assertSame('', $ex->taxRule('FR', 300)['ioss'], '150 € üstü IOSS kapsamında değil');

        // fiyat: 600 TL KDV dahil → 500 net → 40 kur → 12,5 € → 12,99
        $this->assertSame(12.99, $ex->price(600, 20, 'EUR'));
        $this->assertSame(null, $ex->price(600, 20, 'USD'));

        // sipariş gümrük bilgisi
        $db = $app->db();
        $now = $db->now();
        $oid = $db->insert('orders', ['number' => 'SPG9', 'track_token' => str_repeat('e', 40), 'email' => 'x@test.local', 'status' => 'processing', 'grand_total' => 1200,
            'currency' => 'TRY', 'shipping_address' => json_encode(['full_name' => 'Hans', 'country' => 'DE']), 'billing_address' => '{}', 'payment_data' => '',
            'customer_note' => '', 'admin_note' => '', 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('order_items', ['order_id' => $oid, 'product_id' => $pid, 'variant_id' => 0, 'sku' => 'S', 'name' => 'Yan fırça', 'variant_label' => '',
            'unit_price' => 600, 'qty' => 2, 'vat_rate' => 20, 'line_total' => 1200, 'image' => '']);
        $this->assertContains('Yurt dışı gönderi (DE)', $this->request('GET', '/yonetim/siparisler/' . $oid)->body);
        $csv = $this->request('GET', '/yonetim/ihracat/gumruk/' . $oid);
        $this->assertContains('"8508.70.00.00.00";"CN";"2";"0,500"', $csv->body);
        $this->assertContains('Side brush', $csv->body);
        $this->assertSame(200, $this->request('GET', '/yonetim/ihracat/eksikler')->status);
    }
}
