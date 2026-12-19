<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Tests\Support\TestGateway;

final class ShopTest extends TestCase
{
    private function shopApp(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        $s = $app->settings();
        $s->set('store.free_shipping_limit', '750');
        $s->set('store.shipping_fee', '49.90');
        $s->set('mail.admin_to', 'yonetim@test.local');
        $s->set('shop.points_percent', '10');
        return $app;
    }

    private function product(\Sp\Core\App $app, string $name, float $price, int $stock): int
    {
        return $app->container->get('catalog')->save(['name' => $name, 'price' => $price, 'stock' => $stock, 'track_stock' => 1, 'active' => 1]);
    }

    /** @return array<string, string> */
    private function address(): array
    {
        return ['full_name' => 'Ayşe Yılmaz', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy',
            'address' => 'Örnek Mahallesi, Deneme Sokak No 5 Daire 3', 'postcode' => '34000'];
    }

    private function checkout(string $email = 'ayse@test.local', array $extra = []): \Sp\Core\Http\Response
    {
        return $this->request('POST', '/odeme', $extra + ['email' => $email, 'ship' => $this->address(), 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1']);
    }

    public function testCartTotalsShippingAndStockLimit(): void
    {
        $app = $this->shopApp();
        $brush = $this->product($app, 'Yan Fırça', 250, 3);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $brush, 'qty' => '2']);
        $cart = $app->container->get('cart');
        $t = $cart->totals();
        $this->assertSame(500.0, $t['subtotal']);
        $this->assertSame(49.9, $t['shipping']);
        $this->assertSame(250.0, $t['free_left']);
        $this->assertSame(549.9, $t['grand']);
        // stoktan fazla eklenemez
        $r = $this->request('POST', '/sepet/ekle', ['product_id' => (string) $brush, 'qty' => '5'], ['HTTP_ACCEPT' => 'application/json']);
        $this->assertSame(422, $r->status);
        $this->assertContains('en fazla 3', $r->body);
        // 3 adet: kargo bedava
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $brush, 'qty' => '1']);
        $t = $cart->totals();
        $this->assertSame(0.0, $t['shipping']);
        $this->assertSame(750.0, $t['grand']);
        $page = $this->request('GET', '/sepet');
        $this->assertSame(200, $page->status);
        $this->assertContains('Kargonuz bedava', $page->body);
        $this->assertContains('cart-count', $this->request('GET', '/')->body);
    }

    public function testGuestCheckoutPaymentStockAndEmails(): void
    {
        $app = $this->shopApp();
        $pid = $this->product($app, 'HEPA Filtre', 300, 5);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '2']);
        $this->assertSame(200, $this->request('GET', '/odeme')->status);

        // sözleşme onayı olmadan sipariş alınmaz
        $r = $this->checkout('ayse@test.local', ['accept_terms' => '']);
        $this->assertSame(0, (int) $app->db()->value('SELECT COUNT(*) FROM orders'));

        $r = $this->checkout();
        $this->assertSame(302, $r->status);
        $o = $app->db()->first('SELECT * FROM orders');
        $this->assertSame('pending', $o['status']);
        $this->assertSame('SPG' . (100000 + (int) $o['id']), $o['number']);
        $this->assertSame(649.9, (float) $o['grand_total']);
        $this->assertSame(3, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pid]), 'stok sipariş anında düşmeli');
        $this->assertContains('/siparis/' . $o['track_token'] . '/ode', $r->headers['Location']);
        $this->assertSame(0, $app->container->get('cart')->count(), 'sepet boşalmalı');

        // ödeme sayfası sağlayıcıya yönlendirir, dönüşte ödeme uygulanır
        $pay = $this->request('GET', '/siparis/' . $o['track_token'] . '/ode');
        $this->assertSame(302, $pay->status);
        $back = $this->request('GET', parse_url($pay->headers['Location'], PHP_URL_PATH) . '?' . parse_url($pay->headers['Location'], PHP_URL_QUERY) . '&sonuc=ok');
        $this->assertContains('odeme=ok', $back->headers['Location'] ?? '');
        $o = $app->container->get('orders')->find((int) $o['id']);
        $this->assertSame('paid', $o['payment_status']);
        $this->assertSame('processing', $o['status']);
        $mails = $app->mailer()->sent;
        $this->assertSame(['ayse@test.local', 'yonetim@test.local'], array_column($mails, 'to'));
        $this->assertContains($o['number'], $mails[0]['subject']);
        $this->assertContains('HEPA Filtre', $mails[0]['html']);

        // aynı bildirim ikinci kez gelirse bir şey değişmez
        $app->container->get('orders')->applyPayment(new \Sp\Modules\Shop\Payment\PaymentResult($o['number'], true, 'X', 649.9));
        $this->assertSame(2, count($app->mailer()->sent));

        // sipariş sayfası ve takip
        $page = $this->request('GET', '/siparis/' . $o['track_token'] . '?yeni=1');
        $this->assertContains('Siparişiniz alındı', $page->body);
        $this->assertSame(404, $this->request('GET', '/siparis/' . str_repeat('a', 40))->status);
        $t = $this->request('POST', '/siparis-takip', ['number' => strtolower($o['number']), 'email' => 'AYSE@test.local']);
        $this->assertContains($o['track_token'], $t->headers['Location'] ?? '');
        $t = $this->request('POST', '/siparis-takip', ['number' => $o['number'], 'email' => 'baska@test.local']);
        $this->assertContains('/siparis-takip', $t->headers['Location'] ?? '');
    }

    public function testFailedAndMismatchedPaymentsAndExpiryCancel(): void
    {
        $app = $this->shopApp();
        $pid = $this->product($app, 'Batarya', 1000, 2);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid]);
        $this->checkout();
        $o = $app->db()->first('SELECT * FROM orders');
        $orders = $app->container->get('orders');
        $orders->applyPayment(new \Sp\Modules\Shop\Payment\PaymentResult($o['number'], false, '', 0, 'Yetersiz bakiye'));
        $this->assertSame('failed', $app->db()->value('SELECT payment_status FROM orders'));
        $orders->applyPayment(new \Sp\Modules\Shop\Payment\PaymentResult($o['number'], true, 'R1', 1.0));
        $this->assertSame('failed', $app->db()->value('SELECT payment_status FROM orders'), 'tutarı tutmayan ödeme onaylanmamalı');
        $this->assertContains('tutarı uyuşmuyor', $this->request('GET', '/siparis/' . $o['track_token'])->body . implode(' ', array_column($orders->find((int) $o['id'])['history'], 'note')));
        // süre dolunca iptal + stok geri
        $app->db()->query('UPDATE orders SET created_at = ?', [date('Y-m-d H:i:s', time() - 3 * 3600)]);
        $this->assertSame(1, $orders->cancelExpired());
        $this->assertSame('cancelled', $app->db()->value('SELECT status FROM orders'));
        $this->assertSame(2, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pid]));
        // ikinci iptal stoğu tekrar eklemez
        $orders->setStatus((int) $o['id'], 'refunded');
        $this->assertSame(2, (int) $app->db()->value('SELECT stock FROM products WHERE id = ?', [$pid]));
    }

    public function testCustomerAccountCartMergePointsAndReturns(): void
    {
        $app = $this->shopApp();
        $pid = $this->product($app, 'Paspas Bezi', 400, 10);
        // misafir sepeti
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '2']);
        $r = $this->request('POST', '/hesabim/kayit', ['first_name' => 'Mehmet', 'last_name' => 'Kaya', 'email' => 'mehmet@test.local',
            'password' => 'gizli-sifre-1', 'password_confirm' => 'gizli-sifre-1', 'accept_kvkk' => '1']);
        $this->assertContains('/hesabim', $r->headers['Location'] ?? '');
        $c = $app->db()->first('SELECT * FROM customers');
        $this->assertTrue(password_verify('gizli-sifre-1', $c['password_hash']));
        $this->assertSame(2, $app->container->get('cart')->count(), 'misafir sepeti üyeye geçmeli');
        $this->assertContains('Mehmet', $this->request('GET', '/hesabim')->body);
        // aynı e-postayla ikinci kayıt olmaz
        $this->request('POST', '/hesabim/cikis');
        $this->request('POST', '/hesabim/kayit', ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'MEHMET@test.local', 'password' => 'baska-sifre-1',
            'password_confirm' => 'baska-sifre-1', 'accept_kvkk' => '1']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM customers'));
        // hatalı şifre / doğru şifre
        $this->request('POST', '/hesabim/giris', ['email' => 'mehmet@test.local', 'password' => 'yanlis']);
        $this->assertSame(302, $this->request('GET', '/hesabim')->status);
        $this->request('POST', '/hesabim/giris', ['email' => 'mehmet@test.local', 'password' => 'gizli-sifre-1']);
        $this->assertSame(200, $this->request('GET', '/hesabim')->status);
        $this->assertSame(2, $app->container->get('cart')->count(), 'girişte eski sepet geri gelmeli');

        // sipariş → teslim → puan
        $this->checkout('', ['save_address' => '1']);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM customer_addresses'));
        $o = $app->db()->first('SELECT * FROM orders');
        $this->assertSame((int) $c['id'], (int) $o['customer_id']);
        $orders = $app->container->get('orders');
        $orders->applyPayment(new \Sp\Modules\Shop\Payment\PaymentResult($o['number'], true, 'P1', (float) $o['grand_total']));
        $this->loginAsAdmin();
        $r = $this->request('POST', '/yonetim/siparisler/' . $o['id'], ['status' => 'shipped', 'notify' => '1']);
        $this->assertSame('processing', $app->db()->value('SELECT status FROM orders'), 'takip numarasız kargoya verilemez');
        $this->request('POST', '/yonetim/siparisler/' . $o['id'], ['status' => 'shipped', 'carrier' => 'Yurtiçi Kargo', 'tracking_number' => '123456', 'notify' => '1']);
        $this->assertSame('shipped', $app->db()->value('SELECT status FROM orders'));
        $orders->setStatus((int) $o['id'], 'delivered');
        $this->assertSame(80, (int) $app->db()->value('SELECT points FROM customers'), '%10 puan: 800 TL → 80 puan');
        $orders->setStatus((int) $o['id'], 'completed');
        $this->assertSame(80, (int) $app->db()->value('SELECT points FROM customers'), 'puan bir kez kazanılır');
        $subjects = array_column($app->mailer()->sent, 'subject');
        $this->assertTrue((bool) array_filter($subjects, fn($s) => str_contains($s, 'kargoya verildi')), 'kargo e-postası gitmeli');

        // değişim talebi (teslimden sonra)
        $item = $app->db()->first('SELECT * FROM order_items');
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iade', ['items' => [$item['id'] => '1'], 'type' => 'exchange', 'reason' => 'Robotuma uymadı', 'note' => 'Model S7']);
        $rr = $app->db()->first('SELECT * FROM return_requests');
        $this->assertSame('exchange', $rr['type']);
        $this->assertSame(1, (int) $rr['qty']);
        // talep edilenden fazlası istenemez
        $this->request('POST', '/siparis/' . $o['track_token'] . '/iade', ['items' => [$item['id'] => '5'], 'type' => 'return', 'reason' => 'Vazgeçtim']);
        $this->assertSame(2, (int) $app->db()->value('SELECT SUM(qty) FROM return_requests'));
        $this->request('POST', '/yonetim/iadeler/' . $rr['id'], ['status' => 'approved', 'admin_note' => 'Kargo kodu 999', 'notify' => '1']);
        $this->assertSame('approved', $app->db()->value('SELECT status FROM return_requests WHERE id = ?', [$rr['id']]));
        foreach (['/yonetim/siparisler', '/yonetim/siparisler/' . $o['id'], '/yonetim/musteriler', '/yonetim/musteriler/' . $c['id'], '/yonetim/iadeler', '/yonetim', '/yonetim/ayarlar'] as $p) {
            $resp = $this->request('GET', $p);
            $this->assertSame(200, $resp->status, $p . ' ' . mb_substr(strip_tags($resp->body), 0, 300));
        }
        $csv = $this->request('GET', '/yonetim/siparisler/disa-aktar');
        $this->assertContains($o['number'], $csv->body);
    }

    public function testPointsSpendAndPasswordReset(): void
    {
        $app = $this->shopApp();
        $pid = $this->product($app, 'Toz Torbası', 200, 10);
        $id = $app->container->get('customers')->register(['email' => 'zeynep@test.local', 'password' => 'zeynep-sifre-1', 'first_name' => 'Zeynep', 'last_name' => 'Ak']);
        $app->container->get('customers')->addPoints($id, 50, 'Hoş geldin');
        $this->request('POST', '/hesabim/giris', ['email' => 'zeynep@test.local', 'password' => 'zeynep-sifre-1']);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid]);
        $this->checkout('', ['use_points' => '500']);
        $o = $app->db()->first('SELECT * FROM orders');
        $this->assertSame(50, (int) $o['points_used'], 'bakiyeden fazla puan kullanılamaz');
        $this->assertSame(199.9, (float) $o['grand_total'], '200 - 50 puan + 49,90 kargo');
        $this->assertSame(0, (int) $app->db()->value('SELECT points FROM customers'));
        $app->container->get('orders')->setStatus((int) $o['id'], 'cancelled');
        $this->assertSame(50, (int) $app->db()->value('SELECT points FROM customers'), 'iptalde kullanılan puan geri gelir');

        // şifre yenileme
        $this->request('POST', '/hesabim/cikis');
        $this->request('POST', '/hesabim/sifremi-unuttum', ['email' => 'zeynep@test.local']);
        $mail = end($app->mailer()->sent);
        $this->assertContains('Şifre yenileme', $mail['subject']);
        preg_match('~/hesabim/sifre-yenile/([a-f0-9]{48})~', $mail['html'], $m);
        $this->assertTrue(isset($m[1]), 'bağlantı e-postada olmalı');
        $this->request('POST', '/hesabim/sifre-yenile/' . $m[1], ['password' => 'yeni-sifre-12', 'password_confirm' => 'yeni-sifre-12']);
        $this->assertTrue($app->container->get('customers')->attempt('zeynep@test.local', 'yeni-sifre-12') !== null);
        $this->assertSame(302, $this->request('GET', '/hesabim/sifre-yenile/' . $m[1])->status, 'bağlantı bir kez kullanılır');
        // bilinmeyen e-posta için de aynı yanıt
        $r = $this->request('POST', '/hesabim/sifremi-unuttum', ['email' => 'yok@test.local']);
        $this->assertSame(302, $r->status);
    }

    public function testFavoritesAndVariantRequired(): void
    {
        $app = $this->shopApp();
        $pid = $app->container->get('catalog')->save(['name' => 'Renkli Robot', 'price' => 5000, 'stock' => 0, 'track_stock' => 1, 'active' => 1,
            'options' => [['name' => 'Renk', 'values' => ['Siyah', 'Beyaz']]],
            'variants' => [['options' => ['Renk' => 'Siyah'], 'stock' => 1], ['options' => ['Renk' => 'Beyaz'], 'stock' => 0]]]);
        $r = $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid]);
        $this->assertContains('/urun/', $r->headers['Location'] ?? '', 'seçeneksiz eklenince ürün sayfasına dönmeli');
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'opt' => ['Renk' => 'Siyah']]);
        $this->assertSame(1, $app->container->get('cart')->count());
        $r = $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'opt' => ['Renk' => 'Beyaz']], ['HTTP_ACCEPT' => 'application/json']);
        $this->assertSame(422, $r->status);

        $r = $this->request('POST', '/favoriler/' . $pid, [], ['HTTP_ACCEPT' => 'application/json']);
        $this->assertSame(401, $r->status);
        $app->container->get('customers')->register(['email' => 'f@test.local', 'password' => 'favori-sifre', 'first_name' => 'F', 'last_name' => 'G']);
        $this->request('POST', '/hesabim/giris', ['email' => 'f@test.local', 'password' => 'favori-sifre']);
        $this->assertContains('"favorite":true', $this->request('POST', '/favoriler/' . $pid, [], ['HTTP_ACCEPT' => 'application/json'])->body);
        $this->assertContains('Renkli Robot', $this->request('GET', '/favoriler')->body);
    }
}
