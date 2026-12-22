<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

final class ProfitTest extends TestCase
{
    public function testOrderProfitCostSnapshotAndReport(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'profit']);
        $this->loginAsAdmin();
        $s = $app->settings();
        $s->set('profit.pay.iyzico.percent', '2');
        $s->set('profit.pay.iyzico.fixed', '0');
        $s->set('profit.shipping_cost', '40');
        $s->set('profit.shipping_cost.aras', '55');
        $s->set('profit.packaging_cost', '5');
        $db = $app->db();
        $catalog = $app->container->get('catalog');
        $p1 = $catalog->save(['name' => 'Fırça', 'price' => 600, 'cost' => 250, 'stock' => 10, 'vat_rate' => 20]);
        $p2 = $catalog->save(['name' => 'Filtre', 'price' => 120, 'stock' => 10, 'vat_rate' => 20]);   // maliyeti yok
        $now = date('Y-m-d H:i:s');
        $mk = function (string $num, string $status, string $carrier, float $total, array $items) use ($db, $now) {
            $id = $db->insert('orders', ['number' => $num, 'track_token' => bin2hex(random_bytes(20)), 'email' => 'x@test.local', 'customer_name' => 'X', 'status' => $status,
                'payment_status' => 'paid', 'payment_method' => 'iyzico', 'carrier' => $carrier, 'subtotal' => $total, 'shipping_total' => 0, 'grand_total' => $total,
                'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'paid_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($items as [$pid, $qty, $line, $cost]) {
                $db->insert('order_items', ['order_id' => $id, 'product_id' => $pid, 'variant_id' => 0, 'sku' => 'S' . $pid, 'name' => 'Ürün ' . $pid, 'variant_label' => '',
                    'unit_price' => $line / $qty, 'qty' => $qty, 'vat_rate' => 20, 'line_total' => $line, 'image' => '', 'unit_cost' => $cost]);
            }
            return $id;
        };
        // 600 TL (KDV dahil) → net 500; maliyet sipariş anında 200 (ürünün güncel maliyeti 250 olsa da); komisyon 12; kargo 55; paket 5 → kâr 228
        $mk('SPG1', 'shipped', 'aras', 600, [[$p1, 1, 600, 200]]);
        // maliyeti olmayan ürün: güncel maliyet de 0 → uyarı
        $mk('SPG2', 'delivered', '', 120, [[$p2, 1, 120, 0]]);
        $mk('SPG3', 'cancelled', '', 999, [[$p1, 1, 999, 200]]);    // iptal: hesaba girmez
        $r = $app->container->get('profit')->report(date('Y-m-01'), date('Y-m-d'));
        $this->assertSame(2, $r['totals']['orders']);
        $o1 = $r['orders'][0];
        $this->assertSame(500.0, $o1['net']);
        $this->assertSame(100.0, $o1['vat']);
        $this->assertSame(200.0, $o1['cost']);
        $this->assertSame(12.0, $o1['commission']);
        $this->assertSame(55.0, $o1['shipping_cost']);
        $this->assertSame(228.0, $o1['profit']);
        $this->assertSame(1, $r['totals']['missing_cost']);
        $this->assertSame(228.0, round($r['by']['product'][$p1]['profit'], 2));
        $page = $this->request('GET', '/yonetim/kar-zarar');
        $this->assertSame(200, $page->status, mb_substr(strip_tags($page->body), 0, 500));
        $this->assertContains('maliyeti girilmemiş', $page->body);
        foreach (['brand', 'category', 'order'] as $g) {
            $this->assertSame(200, $this->request('GET', '/yonetim/kar-zarar?gore=' . $g . '&donem=son-30')->status);
        }
        $csv = $this->request('GET', '/yonetim/kar-zarar/disari-aktar');
        $this->assertContains('"SPG1"', $csv->body);
        $this->assertContains('"228,00"', $csv->body);
        $this->assertNotContains('SPG3', $csv->body);
        $this->assertSame(200, $this->request('GET', '/yonetim')->status);
    }

    /** Panelde "2,99" / "45,50" gibi yazılan tutarlar doğru okunur; banka POS gibi diğer yöntemlerin komisyonu da hesaba girer. */
    public function testTurkishDecimalRatesAndOtherPaymentMethodCommission(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'profit']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new \Sp\Tests\Support\TestGateway();   // banka sanal POS yerine
            return $list;
        });
        $this->loginAsAdmin();
        $s = $app->settings();
        $s->set('profit.pay.iyzico.percent', '2,5');
        $s->set('profit.pay.iyzico.fixed', '0,50');
        $s->set('profit.pay.test.percent', '1,5');
        $s->set('profit.shipping_cost', '45,50');
        $s->set('profit.shipping_cost.aras', '');      // boş: genel tutar kullanılır
        $s->set('profit.packaging_cost', '');
        $rates = \Sp\Modules\Profit\Profit::rates($app);
        $this->assertSame(2.5, $rates['pay_percent_iyzico']);
        $this->assertSame(0.5, $rates['pay_fixed_iyzico']);
        $this->assertSame(1.5, $rates['pay_percent_test']);
        $this->assertSame(2.49, $rates['pay_percent_paytr']);   // boş: varsayılan
        $this->assertSame(45.5, $rates['shipping_cost']);
        $db = $app->db();
        $now = date('Y-m-d H:i:s');
        $pid = $app->container->get('catalog')->save(['name' => 'Fırça', 'price' => 1200, 'cost' => 400, 'stock' => 10, 'vat_rate' => 20]);
        $id = $db->insert('orders', ['number' => 'SPB1', 'track_token' => bin2hex(random_bytes(20)), 'email' => 'x@test.local', 'customer_name' => 'X', 'status' => 'shipped',
            'payment_status' => 'paid', 'payment_method' => 'test', 'carrier' => 'aras', 'subtotal' => 1200, 'shipping_total' => 0, 'grand_total' => 1200,
            'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'paid_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('order_items', ['order_id' => $id, 'product_id' => $pid, 'variant_id' => 0, 'sku' => 'S1', 'name' => 'Fırça', 'variant_label' => '',
            'unit_price' => 1200, 'qty' => 1, 'vat_rate' => 20, 'line_total' => 1200, 'image' => '', 'unit_cost' => 400]);
        $o = $app->container->get('profit')->report(date('Y-m-01'), date('Y-m-d'))['orders'][0];
        // net 1000 − maliyet 400 − komisyon 18 (1200 × %1,5) − kargo 45,50 → 536,50
        $this->assertSame(18.0, $o['commission']);
        $this->assertSame(45.5, $o['shipping_cost']);
        $this->assertSame(536.5, $o['profit']);
        $this->assertContains('Test kartı komisyonu', $this->request('GET', '/yonetim/ayarlar')->body);
    }
}
