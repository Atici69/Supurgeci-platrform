<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/FakeIntegrator.php';

use Sp\Modules\Invoice\InvoiceData;
use Sp\Tests\Support\FakeIntegrator;

final class InvoiceTest extends TestCase
{
    public function testInvoiceDataVatBreakdownMatchesOrderTotal(): void
    {
        $o = ['id' => 1, 'number' => 'SPG100001', 'customer_name' => 'Ayşe Kaya', 'email' => 'a@test.local', 'phone' => '05551112233', 'discount_total' => 50,
            'points_used' => 10, 'shipping_total' => 49.9, 'fee_total' => 0, 'grand_total' => 1189.8, 'currency' => 'TRY', 'payment_method' => 'iyzico',
            'payment_ref' => 'P1', 'paid_at' => '2026-12-20 10:00:00',
            'billing_address' => json_encode(['full_name' => 'Ayşe Kaya', 'invoice_type' => 'individual', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Moda Cad. 1']),
            'shipping_address' => '{}'];
        $items = [['name' => 'Yan fırça', 'variant_label' => '', 'sku' => 'A', 'qty' => 2, 'line_total' => 400.0, 'vat_rate' => 20],
            ['name' => 'Filtre', 'variant_label' => 'Beyaz', 'sku' => 'B', 'qty' => 1, 'line_total' => 799.9, 'vat_rate' => 20]];
        $d = InvoiceData::fromOrder($o, $items);
        $this->assertSame(1189.8, $d['grand_total'], 'fatura toplamı sipariş toplamına eşit');
        $this->assertSame(round($d['net_total'] + $d['vat_total'], 2), $d['grand_total']);
        $this->assertSame('e-arsiv', $d['kind']);
        $this->assertSame('11111111111', $d['buyer']['tax_number']);
        $this->assertSame('Filtre - Beyaz', $d['lines'][1]['name']);
        $this->assertSame('Kargo bedeli', $d['lines'][2]['name']);
        $this->assertSame(41.58, $d['lines'][2]['net']);
        $corp = InvoiceData::fromOrder(['billing_address' => json_encode(['invoice_type' => 'corporate', 'company' => 'Atıcı Ltd', 'tax_number' => '1234567890', 'tax_office' => 'Kadıköy'])] + $o, $items);
        $this->assertSame('corporate', $corp['buyer']['type']);
        $this->assertSame('1234567890', $corp['buyer']['tax_number']);
    }

    public function testAutoIssueOnPaymentCustomerDownloadAndManualUpload(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'invoice']);
        $app->events()->on('invoice.providers', fn(array $l) => array_merge($l, [new FakeIntegrator()]));
        $this->loginAsAdmin();
        foreach (['/yonetim/e-fatura'] as $p) {
            $r = $this->request('GET', $p);
            $this->assertSame(200, $r->status, mb_substr(strip_tags($r->body), 0, 500));
            $this->assertContains('Paraşüt', $r->body);
        }
        $this->request('POST', '/yonetim/e-fatura/entegrator/fakeinv', ['f_api_key' => 'X9']);
        $this->request('POST', '/yonetim/e-fatura/ayarlar', ['provider' => 'fakeinv', 'active' => '1', 'auto' => 'paid', 'notify' => '1', 'shipping_vat' => '20']);
        $db = $app->db();
        $now = $db->now();
        $id = $db->insert('orders', ['number' => 'SPG100777', 'track_token' => str_repeat('c', 40), 'email' => 'm@test.local', 'customer_name' => 'Mehmet',
            'status' => 'pending', 'payment_status' => 'unpaid', 'subtotal' => 300, 'grand_total' => 300, 'shipping_address' => '{"full_name":"Mehmet"}', 'billing_address' => '{}',
            'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $now, 'updated_at' => $now]);
        $db->insert('order_items', ['order_id' => $id, 'product_id' => 0, 'variant_id' => 0, 'sku' => 'S1', 'name' => 'Paspas', 'variant_label' => '',
            'unit_price' => 300, 'qty' => 1, 'vat_rate' => 20, 'line_total' => 300, 'image' => '']);
        $app->container->get('orders')->markPaid($id, 1, 'P');
        $app->queue()->work(5, 'invoice.issue');
        $inv = $app->container->get('invoices')->forOrder($id);
        $this->assertSame('SPG2026000000001', $inv['number']);
        $this->assertSame(300.0, FakeIntegrator::$last['grand_total']);
        $mail = end($app->mailer()->sent);
        $this->assertContains('Faturanız hazır', $mail['subject']);
        $this->assertContains('/siparis/' . str_repeat('c', 40) . '/fatura', $mail['html']);
        // müşteri gizli bağlantıyla indirir; yanlış bağlantı 404
        $pdf = $this->request('GET', '/siparis/' . str_repeat('c', 40) . '/fatura');
        $this->assertSame(200, $pdf->status);
        $this->assertSame('application/pdf', $pdf->headers['Content-Type']);
        $this->assertContains('% test X9', $pdf->body);
        $this->assertSame(404, $this->request('GET', '/siparis/' . str_repeat('d', 40) . '/fatura')->status);
        $this->assertContains('Faturayı indir', $this->request('GET', '/siparis/' . str_repeat('c', 40))->body);
        $this->assertContains('SPG2026000000001', $this->request('GET', '/yonetim/siparisler/' . $id)->body);
        $this->assertSame('Bu siparişin faturası zaten kesildi.', $app->container->get('invoices')->issue($id));

        // elle PDF yükleme: eski fatura iptal sayılır, PDF olmayan dosya reddedilir
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, 'not a pdf');
        $this->assertContains('PDF', (string) $app->container->get('invoices')->attach($id, $tmp, 'X'));
        file_put_contents($tmp, "%PDF-1.7\nelle");
        $this->assertSame(null, $app->container->get('invoices')->attach($id, $tmp, 'GIB2026'));
        $this->assertSame('GIB2026', $app->container->get('invoices')->forOrder($id)['number']);
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM invoices WHERE order_id = ? AND status = 'cancelled'", [$id]));
        @unlink($tmp);

        // teknik belgesi gelmemiş entegratör açık hata verir
        $app->settings()->set('invoice.provider', 'parasut');
        $db->query("UPDATE invoices SET status = 'cancelled'");
        $this->assertContains('teknik belgesi', (string) $app->container->get('invoices')->issue($id));
    }
}
