<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Modules\Bankpos\Gateways\GarantiGateway;
use Sp\Modules\Bankpos\Gateways\NestPayGateway;

final class BankposTest extends TestCase
{
    private function bankApp(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'bankpos']);
        $s = $app->settings();
        $s->set('store.free_shipping_limit', '1000');
        $s->set('store.shipping_fee', '50');
        return $app;
    }

    private function order(\Sp\Core\App $app, string $method): array
    {
        $pid = $app->container->get('catalog')->save(['name' => 'Yan Fırça', 'price' => 600, 'stock' => 20, 'track_stock' => 1, 'active' => 1]);
        $this->request('POST', '/sepet/ekle', ['product_id' => (string) $pid, 'qty' => '2']);
        $this->request('POST', '/odeme', ['email' => 'pos@test.local', 'payment' => $method, 'accept_terms' => '1', 'bill_same' => '1',
            'ship' => ['full_name' => 'Ayşe Kaya', 'phone' => '0533 222 33 44', 'city' => 'İzmir', 'district' => 'Karşıyaka', 'address' => 'Cumhuriyet Cad. No 5 Daire 3']]);
        $o = $app->db()->first('SELECT * FROM orders ORDER BY id DESC');
        $this->assertSame($method, $o['payment_method'], 'sipariş bu ödeme yöntemiyle oluşmalı');
        return $o;
    }

    /** @return array<int, array{action: string, fields: array<string, string>}> */
    private function forms(string $html): array
    {
        preg_match_all('#<form method="post" action="([^"]+)" class="bank-pay-form">(.*?)</form>#s', $html, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $f) {
            preg_match_all('#<input type="hidden" name="([^"]+)" value="([^"]*)">#', $f[2], $in, PREG_SET_ORDER);
            $fields = [];
            foreach ($in as $i) {
                $fields[html_entity_decode($i[1], ENT_QUOTES)] = html_entity_decode($i[2], ENT_QUOTES);
            }
            $out[] = ['action' => html_entity_decode($f[1], ENT_QUOTES), 'fields' => $fields];
        }
        return $out;
    }

    /** Belgedeki tarife göre bağımsız hesap (sınıftaki koddan ayrı) */
    private function nestpayHash(array $p, string $key): string
    {
        unset($p['hash'], $p['HASH'], $p['encoding']);
        $keys = array_keys($p);
        usort($keys, 'strnatcasecmp');
        $esc = fn(string $v) => str_replace(['\\', '|'], ['\\\\', '\\|'], $v);
        $s = implode('|', array_map(fn($k) => $esc((string) $p[$k]), $keys)) . '|' . $esc($key);
        return base64_encode(hash('sha512', $s, true));
    }

    public function testNestPayHashEscapesAndSorts(): void
    {
        $p = ['clientid' => '100', 'Amount' => '1.00', 'oid' => 'a|b', 'BillToName' => 'x\\y', 'hash' => 'eski', 'encoding' => 'utf-8'];
        $this->assertSame($this->nestpayHash($p, 'KEY|1'), NestPayGateway::hash($p, 'KEY|1'));
        $this->assertSame(GarantiGateway::hashedPassword('123qweASD/', '30691297'), strtoupper(sha1('123qweASD/030691297')));
    }

    public function testAkbankInstallmentFormsAndVerifiedReturn(): void
    {
        $app = $this->bankApp();
        $s = $app->settings();
        // eksik bilgiyle ödeme sayfasında çıkmaz
        $s->set('pay.bank.akbank.active', '1');
        $this->assertNotContains('bank_akbank', $this->request('GET', '/odeme')->body);
        $s->set('pay.bank.akbank.client_id', '100200300');
        $s->setSecret('pay.bank.akbank.store_key', 'TEST|KEY');
        $s->set('pay.bank.akbank.test_mode', '1');
        $s->set('pay.bank.akbank.max_installment', '3');
        $s->set('pay.bank.akbank.min_installment_amount', '500');

        $o = $this->order($app, 'bank_akbank');
        $this->assertSame(1200.0, (float) $o['grand_total']);
        $page = $this->request('GET', '/siparis/' . $o['track_token'] . '/ode');
        $this->assertSame(200, $page->status);
        $this->assertContains('Akbank', $page->body);
        $forms = $this->forms($page->body);
        $this->assertSame(3, count($forms), 'tek çekim, 2 ve 3 taksit');
        foreach ($forms as $f) {
            $this->assertSame('https://entegrasyon.asseco-see.com.tr/fim/est3Dgate', $f['action'], 'test modunda test adresi');
            $this->assertSame($this->nestpayHash($f['fields'], 'TEST|KEY'), $f['fields']['hash'], 'istek imzası');
            $this->assertSame('1200.00', $f['fields']['amount']);
            $this->assertSame('3d_pay_hosting', $f['fields']['storetype']);
            $this->assertFalse(isset($f['fields']['pan']), 'kart alanı bizde yok');
        }
        $this->assertSame(['', '2', '3'], array_map(fn($f) => $f['fields']['taksit'], $forms));
        $req = $forms[2]['fields'];

        // bankanın imzalı dönüşü: 3 taksit onaylandı
        $resp = ['oid' => $req['oid'], 'amount' => '1200.00', 'taksit' => '3', 'mdStatus' => '1', 'Response' => 'Approved', 'ProcReturnCode' => '00',
            'TransId' => '24001ABC', 'AuthCode' => 'P12345', 'clientid' => '100200300', 'maskedCreditCard' => '4355 08** **** 4358', 'rnd' => 'x1',
            '_csrf' => 'yok'];   // test istemcisi CSRF alanı ekler; imza gönderilen tüm alanları kapsar
        // sahte imza: sipariş değişmez
        $bad = $this->request('POST', '/odeme/sonuc/bank_akbank', $resp + ['HASH' => 'sahte']);
        $this->assertContains('odeme=bilinmiyor', $bad->headers['Location'] ?? '');
        $this->assertSame('unpaid', $app->db()->value('SELECT payment_status FROM orders WHERE id = ?', [$o['id']]));

        $resp['HASH'] = $this->nestpayHash($resp, 'TEST|KEY');
        $ok = $this->request('POST', '/odeme/sonuc/bank_akbank', $resp);
        $this->assertContains('odeme=ok', $ok->headers['Location'] ?? '');
        $row = $app->db()->first('SELECT * FROM orders WHERE id = ?', [$o['id']]);
        $this->assertSame('paid', $row['payment_status']);
        $this->assertSame(3, (int) $row['installments']);
        $this->assertSame('24001ABC', $row['payment_ref']);

        // 3D doğrulaması başarısız ama imzalı yanıt: ödeme başarısız sayılır
        $o2 = $this->order($app, 'bank_akbank');
        $req2 = $this->forms($this->request('GET', '/siparis/' . $o2['track_token'] . '/ode')->body)[0]['fields'];
        $fail = ['oid' => $req2['oid'], 'amount' => '1200.00', 'mdStatus' => '0', 'Response' => 'Declined', 'ProcReturnCode' => '99', 'ErrMsg' => 'Kart doğrulanamadı', '_csrf' => 'yok'];
        $fail['HASH'] = $this->nestpayHash($fail, 'TEST|KEY');
        $this->assertContains('odeme=hata', $this->request('POST', '/odeme/sonuc/bank_akbank', $fail)->headers['Location'] ?? '');
        $this->assertSame('failed', $app->db()->value('SELECT payment_status FROM orders WHERE id = ?', [$o2['id']]));

        // taksit alt sınırı: 500 TL altı siparişte yalnız tek çekim
        $this->assertSame([1], \Sp\Modules\Bankpos\Banks::installments(['max_installment' => '6', 'min_installment_amount' => '500'], 300));
    }

    public function testGarantiRequestHashAndSignedResponse(): void
    {
        $app = $this->bankApp();
        $s = $app->settings();
        foreach (['active' => '1', 'merchant_id' => '7000679', 'terminal_id' => '30691297', 'prov_user' => 'PROVOOS'] as $k => $v) {
            $s->set('pay.bank.garanti.' . $k, $v);
        }
        $s->setSecret('pay.bank.garanti.prov_password', '123qweASD/');
        $s->setSecret('pay.bank.garanti.store_key', '12345678');

        $o = $this->order($app, 'bank_garanti');
        $forms = $this->forms($this->request('GET', '/siparis/' . $o['track_token'] . '/ode')->body);
        $this->assertSame(1, count($forms), 'taksit kapalıyken tek form');
        $f = $forms[0]['fields'];
        $this->assertSame(GarantiGateway::LIVE, $forms[0]['action']);
        $this->assertSame('PROD', $f['mode']);
        $this->assertSame('120000', $f['txnamount']);
        $hp = strtoupper(sha1('123qweASD/030691297'));
        $this->assertSame(strtoupper(hash('sha512', '30691297' . $f['orderid'] . '120000949' . $f['successurl'] . $f['errorurl'] . 'sales' . '' . '12345678' . $hp)), $f['secure3dhash']);

        $resp = ['orderid' => $f['orderid'], 'mdstatus' => '1', 'procreturncode' => '00', 'response' => 'Approved', 'txnamount' => '120000', 'hostrefnum' => '612345678901',
            'authcode' => '304919', 'txninstallmentcount' => '', 'clientid' => '30691297'];
        $resp['hashparams'] = 'clientid:orderid:authcode:procreturncode:response:mdstatus:';
        $plain = $resp['clientid'] . $resp['orderid'] . $resp['authcode'] . $resp['procreturncode'] . $resp['response'] . $resp['mdstatus'] . '12345678';
        $this->assertContains('odeme=bilinmiyor', $this->request('POST', '/odeme/sonuc/bank_garanti', $resp + ['hash' => 'AAAA'])->headers['Location'] ?? '');
        $resp['hash'] = strtoupper(hash('sha512', $plain));
        $this->assertContains('odeme=ok', $this->request('POST', '/odeme/sonuc/bank_garanti', $resp)->headers['Location'] ?? '');
        $row = $app->db()->first('SELECT * FROM orders WHERE id = ?', [$o['id']]);
        $this->assertSame('paid', $row['payment_status']);
        $this->assertSame('612345678901', $row['payment_ref']);
    }

    public function testAdminSavesBankSettingsAndPendingBanksStayHidden(): void
    {
        $app = $this->bankApp();
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/banka-pos');
        $this->assertSame(200, $page->status);
        foreach (['Akbank', 'İş Bankası', 'Halkbank', 'Ziraat Bankası', 'Garanti BBVA', 'Yapı Kredi', 'Kuveyt Türk', 'Vakıfbank', 'Teknik belge bekleniyor'] as $t) {
            $this->assertContains($t, $page->body);
        }
        $bad = $this->request('POST', '/yonetim/banka-pos/isbank', ['f_client_id' => '123', 'f_gate_url' => 'http://saldirgan.example/gate', 'active' => '1']);
        $this->assertSame(302, $bad->status);
        $this->assertSame('', setting('pay.bank.isbank.gate_url'), 'https olmayan adres kaydedilmez');
        $this->request('POST', '/yonetim/banka-pos/isbank', ['f_client_id' => '700655000200', 'f_store_key' => 'GIZLI123', 'active' => '1',
            'test_mode' => '1', 'max_installment' => '6']);
        $this->assertSame('700655000200', setting('pay.bank.isbank.client_id'));
        $this->assertSame('GIZLI123', $app->settings()->secret('pay.bank.isbank.store_key'));
        $this->assertNotSame('GIZLI123', (string) $app->db()->value("SELECT v FROM settings WHERE k = 'pay.bank.isbank.store_key'"), 'şifreli saklanır');
        // boş gizli alan eski değeri korur
        $this->request('POST', '/yonetim/banka-pos/isbank', ['f_client_id' => '700655000200', 'f_store_key' => '', 'active' => '1']);
        $this->assertSame('GIZLI123', $app->settings()->secret('pay.bank.isbank.store_key'));
        // Yapı Kredi aktif işaretlense de ödeme sayfasında çıkmaz
        $this->request('POST', '/yonetim/banka-pos/yapikredi', ['f_merchant_id' => '6706598320', 'active' => '1']);
        $checkout = $this->request('GET', '/odeme')->body;
        $this->assertNotContains('bank_yapikredi', $checkout);
    }
}
