<?php
declare(strict_types=1);

namespace Sp\Modules\Bankpos\Gateways;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Modules\Bankpos\Banks;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Shop\Payment\PaymentStart;

/**
 * Garanti BBVA sanal POS, 3D OOS Pay (ortak ödeme sayfası, API sürümü 512).
 * Şifrelenmiş parola = SHA1(provizyon şifresi + 9 haneye sıfırla tamamlanmış terminal no), büyük harf hex.
 * İstek imzası = SHA512(terminal + sipariş + tutar + para birimi + başarılı adres + hatalı adres + işlem tipi + taksit + 3D anahtarı + şifrelenmiş parola), büyük harf hex.
 * Yanıt: hashparams'ta adı geçen alanların değerleri + 3D anahtarı ile imza doğrulanır.
 * Not: canlıya almadan önce Garanti'nin test terminaliyle uçtan uca denenmelidir.
 */
final class GarantiGateway extends BankGateway
{
    public const LIVE = 'https://sanalposprov.garanti.com.tr/servlet/gt3dengine';
    public const TEST = 'https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine';

    public function __construct()
    {
        parent::__construct('garanti', 'Garanti BBVA');
    }

    public function infrastructure(): string { return 'GVP 3D OOS Pay'; }

    public function fields(): array
    {
        return [
            ['key' => 'merchant_id', 'label' => 'Üye işyeri no (Merchant ID)', 'type' => 'text'],
            ['key' => 'terminal_id', 'label' => 'Terminal no', 'type' => 'text'],
            ['key' => 'prov_user', 'label' => 'Provizyon kullanıcısı', 'type' => 'text', 'default' => 'PROVOOS'],
            ['key' => 'prov_password', 'label' => 'Provizyon şifresi', 'type' => 'secret'],
            ['key' => 'store_key', 'label' => '3D güvenlik anahtarı (Store Key)', 'type' => 'secret'],
            ['key' => 'gate_url', 'label' => 'Canlı 3D ödeme adresi', 'type' => 'url', 'default' => self::LIVE],
            ['key' => 'test_gate_url', 'label' => 'Test 3D ödeme adresi', 'type' => 'url', 'default' => self::TEST],
        ];
    }

    protected function configured(array $cfg): bool
    {
        foreach (['merchant_id', 'terminal_id', 'prov_password', 'store_key'] as $k) {
            if ($cfg[$k] === '') {
                return false;
            }
        }
        return NestPayGateway::httpsUrl($cfg['gate_url'] ?: self::LIVE) && NestPayGateway::httpsUrl($cfg['test_gate_url'] ?: self::TEST);
    }

    public static function hashedPassword(string $password, string $terminalId): string
    {
        return strtoupper(sha1($password . str_pad($terminalId, 9, '0', STR_PAD_LEFT)));
    }

    public static function requestHash(string $terminalId, string $orderId, string $amount, string $currency, string $ok, string $fail, string $type, string $inst, string $storeKey, string $hashedPw): string
    {
        return strtoupper(hash('sha512', $terminalId . $orderId . $amount . $currency . $ok . $fail . $type . $inst . $storeKey . $hashedPw));
    }

    /** Yanıt imzası: hashparams (":" ile ayrılmış alan adları) değerleri + 3D anahtarı; SHA512 büyük harf hex (512) ya da base64 SHA1 (eski sürüm). */
    public static function responseValid(array $p, string $storeKey): bool
    {
        $params = (string) ($p['hashparams'] ?? '');
        $given = (string) ($p['hash'] ?? '');
        if ($params === '' || $given === '' || $storeKey === '') {
            return false;
        }
        $vals = '';
        foreach (array_filter(explode(':', $params), 'strlen') as $name) {
            $vals .= (string) ($p[$name] ?? $p[strtolower($name)] ?? '');
        }
        $plain = $vals . $storeKey;
        return hash_equals(strtoupper(hash('sha512', $plain)), strtoupper($given)) || hash_equals(base64_encode(sha1($plain, true)), $given);
    }

    public function start(App $app, array $order, Request $r): PaymentStart
    {
        $cfg = $this->cfg($app);
        $test = $this->testMode($app);
        $total = (float) $order['grand_total'];
        $orderId = Banks::oid((string) $order['number']);
        $amount = (string) (int) round($total * 100);
        $ret = url('/odeme/sonuc/' . $this->code());
        $hashedPw = self::hashedPassword($cfg['prov_password'], $cfg['terminal_id']);
        $forms = [];
        foreach (Banks::installments($cfg, $total) as $n) {
            $inst = $n > 1 ? (string) $n : '';
            $forms[$n] = [
                'mode' => $test ? 'TEST' : 'PROD', 'apiversion' => '512', 'secure3dsecuritylevel' => '3D_OOS_PAY',
                'terminalprovuserid' => $cfg['prov_user'] ?: 'PROVOOS', 'terminaluserid' => $cfg['prov_user'] ?: 'PROVOOS',
                'terminalmerchantid' => $cfg['merchant_id'], 'terminalid' => $cfg['terminal_id'], 'orderid' => $orderId,
                'customeremailaddress' => (string) $order['email'], 'customeripaddress' => $r->ip() ?: (string) $order['ip'],
                'txnamount' => $amount, 'txncurrencycode' => '949', 'txntype' => 'sales', 'txninstallmentcount' => $inst,
                'successurl' => $ret, 'errorurl' => $ret, 'lang' => 'tr', 'refreshtime' => '5', 'txntimestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'companyname' => mb_substr(setting('store.name', 'Süpürgeci'), 0, 40),
                'secure3dhash' => self::requestHash($cfg['terminal_id'], $orderId, $amount, '949', $ret, $ret, 'sales', $inst, $cfg['store_key'], $hashedPw),
            ];
        }
        $gate = $test ? ($cfg['test_gate_url'] ?: self::TEST) : ($cfg['gate_url'] ?: self::LIVE);
        return PaymentStart::embed(Banks::formsHtml($gate, $forms, $total, $this->name));
    }

    public function handleReturn(App $app, Request $r): PaymentResult
    {
        return $this->verify($app, $r->post);
    }

    public function handleNotify(App $app, Request $r): PaymentResult
    {
        return $this->verify($app, $r->post);
    }

    public function verify(App $app, array $p): PaymentResult
    {
        $cfg = $this->cfg($app);
        $orderId = (string) ($p['orderid'] ?? $p['oid'] ?? '');
        if (!self::responseValid($p, $cfg['store_key'])) {
            $app->logger()->log('warning', 'Garanti 3D yanıtı: imza hatalı', ['orderid' => $orderId], 'payment');
            return new PaymentResult('', false, message: 'Bankadan gelen yanıt doğrulanamadı', responseBody: 'Hash error');
        }
        $md = (string) ($p['mdstatus'] ?? '');
        $ok = in_array($md, ['1', '2', '3', '4'], true) && ($p['procreturncode'] ?? '') === '00' && strcasecmp((string) ($p['response'] ?? ''), 'Approved') === 0;
        $msg = $ok ? '' : (trim((string) ($p['errmsg'] ?? $p['mderrormessage'] ?? '')) ?: 'Ödeme onaylanmadı');
        $data = ['bank' => 'garanti', 'orderid' => $orderId, 'mdstatus' => $md, 'procreturncode' => (string) ($p['procreturncode'] ?? ''),
            'authcode' => (string) ($p['authcode'] ?? ''), 'hostrefnum' => (string) ($p['hostrefnum'] ?? ''), 'retrefnum' => (string) ($p['retrefnum'] ?? ''),
            'installments' => (string) ($p['txninstallmentcount'] ?? ''), 'masked' => (string) ($p['MaskedPan'] ?? $p['maskedpan'] ?? ''), 'test' => $this->testMode($app)];
        return new PaymentResult(Banks::numberFromOid($orderId), $ok, (string) ($p['hostrefnum'] ?? $orderId), ((int) ($p['txnamount'] ?? 0)) / 100, $msg, $data,
            $ok ? 'Approved' : 'Declined', max(1, (int) ($p['txninstallmentcount'] ?? 1)));
    }
}
