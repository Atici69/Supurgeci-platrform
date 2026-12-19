<?php
declare(strict_types=1);

namespace Sp\Modules\Bankpos\Gateways;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Modules\Bankpos\Banks;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Shop\Payment\PaymentStart;

/**
 * NestPay (Asseco EST) 3D Pay Hosting: Akbank, İş Bankası, Halkbank, Ziraat, TEB.
 * Kart bankanın sayfasında girilir; sonuç okUrl/failUrl'e imzalı POST ile döner (hash ver3, SHA-512).
 * İmza: anahtarlar (hash ve encoding hariç) büyük/küçük harf duyarsız sıralanır, değerlerde \ → \\ ve | → \| kaçışı yapılır,
 * "|" ile birleştirilir, sonuna "|" + mağaza anahtarı eklenir; SHA-512, base64.
 */
final class NestPayGateway extends BankGateway
{
    public function __construct(string $bank, string $name, private string $liveGate)
    {
        parent::__construct($bank, $name);
    }

    public function infrastructure(): string { return 'NestPay (3D Pay Hosting)'; }

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Mağaza no (Client ID)', 'type' => 'text'],
            ['key' => 'store_key', 'label' => 'Mağaza anahtarı (Store Key)', 'type' => 'secret', 'help' => 'Banka yönetim panelinde 3D ayarlarından oluşturulur.'],
            ['key' => 'gate_url', 'label' => 'Canlı 3D ödeme adresi', 'type' => 'url', 'default' => $this->liveGate, 'help' => 'Bankanın verdiği belgedeki adresle aynı olmalı.'],
            ['key' => 'test_gate_url', 'label' => 'Test 3D ödeme adresi', 'type' => 'url', 'default' => Banks::NESTPAY_TEST],
        ];
    }

    protected function configured(array $cfg): bool
    {
        return $cfg['client_id'] !== '' && $cfg['store_key'] !== '' && self::httpsUrl($this->gate($cfg, false)) && self::httpsUrl($this->gate($cfg, true));
    }

    private function gate(array $cfg, bool $test): string
    {
        return $test ? ($cfg['test_gate_url'] ?: Banks::NESTPAY_TEST) : ($cfg['gate_url'] ?: $this->liveGate);
    }

    public static function httpsUrl(string $u): bool
    {
        return (bool) preg_match('#^https://[a-z0-9.-]+(:\d+)?/#i', $u);
    }

    public static function escape(string $v): string
    {
        return str_replace('|', '\\|', str_replace('\\', '\\\\', $v));
    }

    /** hash ver3 */
    public static function hash(array $params, string $storeKey): string
    {
        $keys = array_filter(array_keys($params), fn($k) => !in_array(strtolower((string) $k), ['hash', 'encoding'], true));
        natcasesort($keys);
        $parts = [];
        foreach ($keys as $k) {
            $parts[] = self::escape((string) $params[$k]);
        }
        $parts[] = self::escape($storeKey);
        return base64_encode(hash('sha512', implode('|', $parts), true));
    }

    public function start(App $app, array $order, Request $r): PaymentStart
    {
        $cfg = $this->cfg($app);
        $test = $this->testMode($app);
        $total = (float) $order['grand_total'];
        $oid = Banks::oid((string) $order['number']);
        $ret = url('/odeme/sonuc/' . $this->code());
        $forms = [];
        foreach (Banks::installments($cfg, $total) as $n) {
            $p = [
                'clientid' => $cfg['client_id'], 'storetype' => '3d_pay_hosting', 'hashAlgorithm' => 'ver3', 'islemtipi' => 'Auth',
                'amount' => number_format($total, 2, '.', ''), 'currency' => '949', 'oid' => $oid, 'okUrl' => $ret, 'failUrl' => $ret,
                'callbackUrl' => url('/odeme/bildirim/' . $this->code()), 'lang' => 'tr', 'rnd' => bin2hex(random_bytes(10)),
                'taksit' => $n > 1 ? (string) $n : '', 'email' => (string) $order['email'],
                'BillToName' => mb_substr((string) $order['customer_name'], 0, 60), 'refreshtime' => '5',
            ];
            $p['hash'] = self::hash($p, $cfg['store_key']);
            $forms[$n] = $p;
        }
        return PaymentStart::embed(Banks::formsHtml($this->gate($cfg, $test), $forms, $total, $this->name));
    }

    public function handleReturn(App $app, Request $r): PaymentResult
    {
        $post = $r->post;
        return $this->verify($app, is_array($post) ? $post : [], '');
    }

    public function handleNotify(App $app, Request $r): PaymentResult
    {
        $post = $r->post;
        return $this->verify($app, is_array($post) ? $post : [], 'Approved');
    }

    /** Bankanın imzalı yanıtını doğrular; imza tutmazsa sipariş değişmez. */
    public function verify(App $app, array $p, string $okBody): PaymentResult
    {
        $cfg = $this->cfg($app);
        $oid = (string) ($p['oid'] ?? $p['ReturnOid'] ?? '');
        $given = (string) ($p['HASH'] ?? $p['hash'] ?? '');
        if ($cfg['store_key'] === '' || $given === '' || !hash_equals(self::hash($p, $cfg['store_key']), $given)) {
            $app->logger()->log('warning', $this->name . ' 3D yanıtı: imza hatalı', ['oid' => $oid], 'payment');
            return new PaymentResult('', false, message: 'Bankadan gelen yanıt doğrulanamadı', responseBody: 'Hash error');
        }
        $md = (string) ($p['mdStatus'] ?? '');
        $ok = in_array($md, ['1', '2', '3', '4'], true) && ($p['Response'] ?? '') === 'Approved' && ($p['ProcReturnCode'] ?? '') === '00';
        $msg = $ok ? '' : (trim((string) ($p['ErrMsg'] ?? $p['mdErrorMsg'] ?? '')) ?: ($md !== '' && !in_array($md, ['1', '2', '3', '4'], true) ? '3D doğrulama başarısız' : 'Ödeme onaylanmadı'));
        $data = ['bank' => $this->bank, 'oid' => $oid, 'mdStatus' => $md, 'ProcReturnCode' => (string) ($p['ProcReturnCode'] ?? ''),
            'AuthCode' => (string) ($p['AuthCode'] ?? ''), 'HostRefNum' => (string) ($p['HostRefNum'] ?? ''), 'TransId' => (string) ($p['TransId'] ?? ''),
            'taksit' => (string) ($p['taksit'] ?? ''), 'maskedCreditCard' => (string) ($p['maskedCreditCard'] ?? ''), 'test' => $this->testMode($app)];
        return new PaymentResult(Banks::numberFromOid($oid), $ok, (string) ($p['TransId'] ?? $oid), (float) ($p['amount'] ?? 0), $msg, $data,
            $okBody !== '' ? ($ok ? $okBody : 'Declined') : '', max(1, (int) ($p['taksit'] ?? 1)));
    }
}
