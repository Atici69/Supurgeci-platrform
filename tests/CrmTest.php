<?php
declare(strict_types=1);

namespace Sp\Tests;

final class CrmTest extends TestCase
{
    private function app2(): \Sp\Core\App
    {
        return $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'marketing', 'crm']);
    }

    private function customer(\Sp\Core\App $app, string $email, string $phone = ''): int
    {
        $id = $app->container->get('customers')->register(['first_name' => 'Ad', 'last_name' => 'Soyad', 'email' => $email, 'password' => 'gizli-sifre-123', 'phone' => $phone]);
        $this->assertTrue(is_int($id), (string) $id);
        return $id;
    }

    private function order(\Sp\Core\App $app, int $cid, float $total, int $daysAgo, string $status = 'delivered'): int
    {
        $db = $app->db();
        $at = date('Y-m-d H:i:s', time() - $daysAgo * 86400);
        return $db->insert('orders', ['number' => 'SPG' . random_int(10000, 99999), 'track_token' => bin2hex(random_bytes(20)), 'customer_id' => $cid, 'email' => 'x@test.local', 'status' => $status,
            'grand_total' => $total, 'shipping_address' => '{}', 'billing_address' => '{}', 'payment_data' => '', 'customer_note' => '', 'admin_note' => '', 'created_at' => $at, 'updated_at' => $at]);
    }

    public function testSegmentsAndConsentGatedCampaign(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $new = $this->customer($app, 'yeni@test.local');
        $loyal = $this->customer($app, 'sadik@test.local');
        $lost = $this->customer($app, 'kayip@test.local');
        $never = $this->customer($app, 'hic@test.local');
        $this->order($app, $new, 500, 5);
        foreach ([10, 40, 70] as $d) {
            $this->order($app, $loyal, 5000, $d);
        }
        $this->order($app, $lost, 300, 200);
        $this->order($app, $never, 300, 3, 'cancelled');
        $seg = $app->container->get('crm.segments');
        $this->assertSame([$new], $seg->ids('new'));
        $this->assertSame([$loyal], $seg->ids('loyal'), 'loyal ' . json_encode($db->all('SELECT customer_id, status, created_at FROM orders')));
        $this->assertSame([$loyal], $seg->ids('top'));
        $this->assertSame([$lost], $seg->ids('lost'));
        $this->assertSame([$never], $seg->ids('never'), 'iptal edilen sipariş sayılmaz');

        // izin: yalnızca iki müşteri e-posta onayı vermiş
        $cs = $app->container->get('consents');
        $cs->record('email', 'yeni@test.local', true, 'uyelik');
        $cs->record('email', 'sadik@test.local', true, 'uyelik');
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/musteri-segmentleri?s=loyal')->status);
        $this->assertContains('sadik@test.local', $this->request('GET', '/yonetim/musteri-segmentleri/loyal/disa-aktar')->body);
        $this->request('POST', '/yonetim/toplu-ileti', ['name' => 'Kış', 'channel' => 'email', 'segment' => 'all', 'subject' => 'Kış fırsatı', 'body' => '<p>Merhaba {ad}, filtrelerde %15</p>']);
        $cid = (int) $db->value('SELECT id FROM crm_campaigns');
        $this->assertContains('<b>2</b> kişiye gidecek', $this->request('GET', '/yonetim/toplu-ileti?id=' . $cid)->body);
        $this->request('POST', '/yonetim/toplu-ileti/' . $cid . '/gonder');
        $this->assertSame('draft', $db->value('SELECT status FROM crm_campaigns'), 'onay kutusu olmadan gönderilmez');
        $before = count($app->mailer()->sent);
        $this->request('POST', '/yonetim/toplu-ileti/' . $cid . '/gonder', ['confirm' => '1']);
        $cs->record('email', 'sadik@test.local', false, 'iptal');   // gönderim sırasında izin geri alınırsa gitmez
        $app->queue()->work(10, 'crm.send');
        $c = $db->first('SELECT * FROM crm_campaigns');
        $this->assertSame('sent', $c['status']);
        $this->assertSame(1, (int) $c['sent']);
        $this->assertSame(1, count($app->mailer()->sent) - $before);
        $mail = end($app->mailer()->sent);
        $this->assertSame('yeni@test.local', $mail['to']);
        $this->assertContains('Merhaba Ad', $mail['html']);
        $this->assertContains('/ileti-iptal/', $mail['html']);

        // SMS firması bağlı değilken kampanya bekler
        $this->request('POST', '/yonetim/toplu-ileti', ['name' => 'SMS', 'channel' => 'sms', 'segment' => 'all', 'body' => 'Supurgeci: filtrelerde %15']);
        $sid = (int) $db->value("SELECT id FROM crm_campaigns WHERE channel = 'sms'");
        $this->request('POST', '/yonetim/toplu-ileti/' . $sid . '/gonder', ['confirm' => '1']);
        $this->assertSame('waiting_provider', $db->value('SELECT status FROM crm_campaigns WHERE id = ?', [$sid]));
    }

    public function testCourierFlowAndCustomFields(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $this->loginAsAdmin();
        $this->request('POST', '/yonetim/kuryeler', ['name' => 'Mehmet', 'phone' => '0532 111 22 33', 'active' => '1']);
        $courier = $db->first('SELECT * FROM couriers');
        $cid = $this->customer($app, 'm@test.local');
        $oid = $this->order($app, $cid, 400, 0, 'processing');
        $db->update('orders', ['shipping_address' => json_encode(['first_name' => 'Ali', 'last_name' => 'Veli', 'address' => 'Atatürk Cd. 5', 'district' => 'Kadıköy', 'city' => 'İstanbul', 'phone' => '05320000000'])], ['id' => $oid]);
        $this->assertContains('Kurye ile teslimat', $this->request('GET', '/yonetim/siparisler/' . $oid)->body);
        $this->request('POST', '/yonetim/siparisler/' . $oid . '/kurye', ['courier_id' => $courier['id']]);
        $this->assertSame('assigned', $db->value('SELECT courier_status FROM orders WHERE id = ?', [$oid]));
        $panel = $this->request('GET', '/kurye/' . $courier['token']);
        $this->assertContains('Atatürk Cd. 5', $panel->body);
        $this->assertSame(404, $this->request('GET', '/kurye/yanlis')->status);
        $this->request('POST', '/kurye/' . $courier['token'] . '/' . $oid, ['status' => 'on_way']);
        $this->assertSame('shipped', $db->value('SELECT status FROM orders WHERE id = ?', [$oid]));
        $this->request('POST', '/kurye/' . $courier['token'] . '/' . $oid, ['status' => 'delivered']);
        $this->assertSame('delivered', $db->value('SELECT status FROM orders WHERE id = ?', [$oid]));

        // ürün özel alanı: zorunlu not, farklı not ayrı satır
        $catalog = $app->container->get('catalog');
        $pid = $catalog->save(['name' => 'Yan Fırça', 'sku' => 'SPG-7', 'price' => 100, 'stock' => 10]);
        $app->container->get('crm')->saveFields($pid, "Robotunuzun modeli | metin | zorunlu\nFotoğraf | dosya");
        $fields = $app->container->get('crm')->fields($pid);
        $this->assertSame(2, count($fields));
        $page = $this->request('GET', '/urun/' . $catalog->find($pid)['slug'])->body;
        $this->assertContains('Robotunuzun modeli', $page);
        $this->assertContains('enctype="multipart/form-data"', $page);
        $this->request('POST', '/sepet/ekle', ['product_id' => $pid, 'qty' => 1]);
        $this->assertSame(0, $app->container->get('cart')->count(), 'zorunlu alan boşsa eklenmez');
        $fid = (int) $fields[0]['id'];
        $this->request('POST', '/sepet/ekle', ['product_id' => $pid, 'qty' => 1, 'pf' => [$fid => 'Roborock S7']]);
        $this->request('POST', '/sepet/ekle', ['product_id' => $pid, 'qty' => 1, 'pf' => [$fid => 'Roborock S7']]);
        $this->request('POST', '/sepet/ekle', ['product_id' => $pid, 'qty' => 1, 'pf' => [$fid => 'Xiaomi S10']]);
        $items = $app->container->get('cart')->items();
        $this->assertSame(2, count($items));
        $this->assertSame(2, $items[0]['qty']);
        $this->assertSame('Roborock S7', $items[0]['custom'][0]['value']);
        $this->assertContains('Xiaomi S10', $this->request('GET', '/sepet')->body);

        // paylaş butonları ve ölçüm kodları (çerez onayı çubuğuyla)
        $this->assertContains('wa.me', $page);
        $app->settings()->set('tracking.ga4', 'G-ABC1234');
        $app->settings()->set('tracking.meta', 'javascript:alert(1)');
        $page = $this->request('GET', '/urun/' . $catalog->find($pid)['slug'])->body;
        $this->assertContains('"ga4":"G-ABC1234"', $page);
        $this->assertNotContains('javascript:alert', $page);
        $this->assertContains('cookie-bar', $page);
        $this->assertContains('view_item', $this->request('GET', '/')->body, 'olay bir sonraki sayfada gönderilir');
    }
}
