<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Http\Client;
use Sp\Modules\Paytr\PaytrGateway;

final class PaymentGatewaysTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    private array $calls = [];

    private function payApp(callable $responder): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'iyzico', 'paytr']);
        $this->calls = [];
        $app->container->instance('http', new Client(function (string $m, string $u, array $h, string $b) use ($responder) {
            $this->calls[] = ['method' => $m, 'url' => $u, 'headers' => $h, 'body' => $b];
            return $responder($u, $b);
        }));
        $s = $app->settings();
        $s->set('store.free_shipping_limit', '1000');
        $s->set('store.shipping_fee', '50');
        return $app;
    }

    private function orderVia(\Sp\Core\App $app, string $gateway): array
    {
        $pid = $app->container->get('catalog')->save(['name' => 'Ana Fırça', 'price' => 333.33, 'stock' => 9, 'track_stock' => 1, 'active' => 1]);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '2']);
        $this->request('POST', '/odeme', ['email' => 'kart@test.local', 'payment' => $gateway, 'accept_terms' => '1', 'bill_same' => '1',
            'ship' => ['full_name' => 'Ali Veli Can', 'phone' => '0532 111 22 33', 'city' => 'Ankara', 'district' => 'Çankaya', 'address' => 'Atatürk Bulvarı No 10 Daire 2']]);
        $o = $app->db()->first('SELECT * FROM orders ORDER BY id DESC');
        $this->assertTrue((bool) $o, 'sipariş oluşmalı');
        return $o;
    }

    public function testIyzicoSignedInitializeAndVerifiedCallback(): void
    {
        $paidPrice = '716.66';
        $app = $this->payApp(function (string $url, string $body) use (&$paidPrice) {
            if (str_contains($url, '/initialize/')) {
                return ['status' => 200, 'body' => json_encode(['status' => 'success', 'token' => 'tok-123456789', 'paymentPageUrl' => 'https://sandbox-cpp.iyzipay.com?token=tok-123456789'])];
            }
            $req = json_decode($body, true);
            return ['status' => 200, 'body' => json_encode(['status' => 'success', 'paymentStatus' => 'SUCCESS', 'fraudStatus' => 1, 'basketId' => $GLOBALS['__iyz_basket'],
                'price' => $paidPrice, 'paidPrice' => $paidPrice, 'paymentId' => '9988', 'installment' => 3, 'token' => $req['token'] ?? ''])];
        });
        $s = $app->settings();
        $s->set('pay.iyzico.enabled', '1');
        $s->set('pay.iyzico.sandbox', '1');
        $s->set('pay.iyzico.api_key', 'sandbox-key');
        $s->setSecret('pay.iyzico.secret_key', 'sandbox-secret');
        $o = $this->orderVia($app, 'iyzico');
        $GLOBALS['__iyz_basket'] = $o['number'];
        $this->assertSame(716.66, (float) $o['grand_total']);

        $pay = $this->request('GET', '/siparis/' . $o['track_token'] . '/ode');
        $this->assertSame('https://sandbox-cpp.iyzipay.com?token=tok-123456789', $pay->headers['Location'] ?? '');
        $init = $this->calls[0];
        $this->assertSame('https://sandbox-api.iyzipay.com/payment/iyzipos/checkoutform/initialize/auth/ecom', $init['url']);
        // imza: HMAC-SHA256(secret, rnd + path + body)
        $rnd = $init['headers']['x-iyzi-rnd'];
        $sig = hash_hmac('sha256', $rnd . '/payment/iyzipos/checkoutform/initialize/auth/ecom' . $init['body'], 'sandbox-secret');
        $this->assertSame('IYZWSv2 ' . base64_encode('apiKey:sandbox-key&randomKey:' . $rnd . '&signature:' . $sig), $init['headers']['Authorization']);
        $body = json_decode($init['body'], true);
        $this->assertSame('716.66', $body['price']);
        $this->assertSame(716.66, round(array_sum(array_map(fn($i) => (float) $i['price'], $body['basketItems'])), 2), 'sepet satırları toplam tutara eşit olmalı');
        $this->assertSame('+905321112233', $body['buyer']['gsmNumber']);
        $this->assertSame(['Ali Veli', 'Can'], [$body['buyer']['name'], $body['buyer']['surname']]);

        // iyzico callback (siteler arası POST, CSRF ve oturum yok)
        $back = $this->request('POST', '/odeme/sonuc/iyzico', ['_csrf' => 'yok', 'token' => 'tok-123456789']);
        $this->assertContains('odeme=ok', $back->headers['Location'] ?? '');
        $row = $app->db()->first('SELECT * FROM orders WHERE id = ?', [$o['id']]);
        $this->assertSame('paid', $row['payment_status']);
        $this->assertSame(3, (int) $row['installments']);
        $this->assertSame('9988', $row['payment_ref']);

        // tutarı tutmayan sonuç onaylanmaz
        $o2 = $this->orderVia($app, 'iyzico');
        $GLOBALS['__iyz_basket'] = $o2['number'];
        $paidPrice = '1.00';
        $this->request('POST', '/odeme/sonuc/iyzico', ['_csrf' => 'yok', 'token' => 'tok-123456789']);
        $this->assertSame('unpaid', $app->db()->value('SELECT payment_status FROM orders WHERE id = ?', [$o2['id']]));
    }

    public function testPaytrTokenIframeAndSignedNotification(): void
    {
        $app = $this->payApp(fn() => ['status' => 200, 'body' => json_encode(['status' => 'success', 'token' => 'abc123TOKEN'])]);
        $s = $app->settings();
        $s->set('pay.paytr.enabled', '1');
        $s->set('pay.paytr.test_mode', '1');
        $s->set('pay.paytr.merchant_id', '123456');
        $s->setSecret('pay.paytr.merchant_key', 'KEY');
        $s->setSecret('pay.paytr.merchant_salt', 'SALT');
        $o = $this->orderVia($app, 'paytr');

        $page = $this->request('GET', '/siparis/' . $o['track_token'] . '/ode');
        $this->assertSame(200, $page->status);
        $this->assertContains('https://www.paytr.com/odeme/guvenli/abc123TOKEN', $page->body);
        parse_str($this->calls[0]['body'], $f);
        $this->assertSame('https://www.paytr.com/odeme/api/get-token', $this->calls[0]['url']);
        $this->assertSame('71666', $f['payment_amount']);
        $this->assertSame($o['number'], PaytrGateway::orderNumberFromOid($f['merchant_oid']));
        $hashStr = $f['merchant_id'] . $f['user_ip'] . $f['merchant_oid'] . $f['email'] . $f['payment_amount'] . $f['user_basket'] . $f['no_installment'] . $f['max_installment'] . 'TL' . $f['test_mode'];
        $this->assertSame(base64_encode(hash_hmac('sha256', $hashStr . 'SALT', 'KEY', true)), $f['paytr_token']);

        // sahte (imzasız) bildirim reddedilir
        $bad = $this->request('POST', '/odeme/bildirim/paytr', ['merchant_oid' => $f['merchant_oid'], 'status' => 'success', 'total_amount' => '71666', 'hash' => 'sahte']);
        $this->assertNotContains('OK', $bad->body);
        $this->assertSame('unpaid', $app->db()->value('SELECT payment_status FROM orders WHERE id = ?', [$o['id']]));

        $hash = base64_encode(hash_hmac('sha256', $f['merchant_oid'] . 'SALT' . 'success' . '75000', 'KEY', true));
        $ok = $this->request('POST', '/odeme/bildirim/paytr', ['merchant_oid' => $f['merchant_oid'], 'status' => 'success', 'total_amount' => '75000',
            'payment_amount' => '71666', 'installment_count' => '6', 'hash' => $hash]);
        $this->assertSame('OK', $ok->body);
        $row = $app->db()->first('SELECT * FROM orders WHERE id = ?', [$o['id']]);
        $this->assertSame('paid', $row['payment_status'], 'taksit farkı total_amount\'ta olsa da sipariş tutarı payment_amount ile eşleşir');
        $this->assertSame(6, (int) $row['installments']);
        // tekrar gelen bildirime yine OK
        $this->assertSame('OK', $this->request('POST', '/odeme/bildirim/paytr', ['merchant_oid' => $f['merchant_oid'], 'status' => 'success', 'total_amount' => '75000', 'payment_amount' => '71666', 'hash' => $hash])->body);

        $this->loginAsAdmin();
        $this->assertContains('/odeme/bildirim/paytr', $this->request('GET', '/yonetim/ayarlar')->body);
    }

    public function testGatewaysHiddenUntilConfigured(): void
    {
        $app = $this->payApp(fn() => ['status' => 500, 'body' => '']);
        $this->assertSame([], array_keys($app->container->get('payments')->enabled()));
        $app->settings()->set('pay.paytr.enabled', '1');
        $this->assertSame([], array_keys($app->container->get('payments')->enabled()), 'anahtarlar girilmeden açılmaz');
    }
}
