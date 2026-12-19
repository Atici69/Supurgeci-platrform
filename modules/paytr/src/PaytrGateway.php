<?php
declare(strict_types=1);

namespace Sp\Modules\Paytr;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Modules\Shop\Payment\Basket;
use Sp\Modules\Shop\Payment\Gateway;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Shop\Payment\PaymentStart;

/**
 * PayTR iFrame API.
 * 1) get-token ile ödeme anahtarı alınır, ödeme formu PayTR iframe'inde açılır,
 * 2) PayTR sonucu Bildirim URL'ine (/odeme/bildirim/paytr) imzalı POST eder; sipariş yalnızca bu bildirimle onaylanır,
 * 3) müşteri başarılı/başarısız sayfasına (sipariş sayfası) yönlenir.
 */
final class PaytrGateway implements Gateway
{
    private const TOKEN_URL = 'https://www.paytr.com/odeme/api/get-token';

    public function code(): string { return 'paytr'; }
    public function label(): string { return setting('pay.paytr.label') ?: 'Kredi / banka kartı (PayTR)'; }
    public function description(): string { return 'Kartınızla 3D Secure güvenceli ödeme. Taksit seçenekleri ödeme formunda gösterilir.'; }
    public function online(): bool { return true; }
    public function fee(App $app, float $total): float { return 0.0; }

    public function enabled(App $app): bool
    {
        return $app->settings()->bool('pay.paytr.enabled') && setting('pay.paytr.merchant_id') !== ''
            && $app->settings()->secret('pay.paytr.merchant_key') !== '' && $app->settings()->secret('pay.paytr.merchant_salt') !== '';
    }

    /** PayTR sipariş no yalnızca harf/rakam kabul eder ve her denemede tekil olmalı: SPG100245T12345 */
    public static function merchantOid(string $number): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', $number) . 'T' . substr((string) time(), -6) . random_int(10, 99);
    }

    public static function orderNumberFromOid(string $oid): string
    {
        return preg_match('/^([A-Za-z]+\d+)T\d+$/', $oid, $m) ? $m[1] : '';
    }

    public function start(App $app, array $order, Request $r): PaymentStart
    {
        $s = $app->settings();
        $merchantId = setting('pay.paytr.merchant_id');
        $key = $s->secret('pay.paytr.merchant_key');
        $salt = $s->secret('pay.paytr.merchant_salt');
        $oid = self::merchantOid((string) $order['number']);
        $amount = (string) (int) round((float) $order['grand_total'] * 100);
        $basket = base64_encode((string) json_encode(array_map(fn($l) => [$l['name'], Basket::amount($l['price'] / max(1, $l['qty'])), $l['qty']], Basket::lines($order)), JSON_UNESCAPED_UNICODE));
        $maxInst = max(0, min(12, (int) setting('pay.paytr.max_installment', '0')));
        $noInst = $maxInst === 1 ? '1' : '0';
        $testMode = $s->bool('pay.paytr.test_mode') ? '1' : '0';
        $ip = $r->ip() ?: (string) $order['ip'];
        $email = (string) $order['email'];
        $hashStr = $merchantId . $ip . $oid . $email . $amount . $basket . $noInst . $maxInst . 'TL' . $testMode;
        $token = base64_encode(hash_hmac('sha256', $hashStr . $salt, $key, true));
        $ship = $order['shipping'];
        $back = url('/siparis/' . $order['track_token']);
        $res = $app->http()->postForm(self::TOKEN_URL, [
            'merchant_id' => $merchantId, 'user_ip' => $ip, 'merchant_oid' => $oid, 'email' => $email, 'payment_amount' => $amount,
            'paytr_token' => $token, 'user_basket' => $basket, 'debug_on' => $testMode, 'no_installment' => $noInst, 'max_installment' => (string) $maxInst,
            'user_name' => mb_substr((string) ($ship['full_name'] ?? $order['customer_name']), 0, 60),
            'user_address' => mb_substr(trim(($ship['address'] ?? '') . ' ' . ($ship['district'] ?? '') . ' ' . ($ship['city'] ?? '')), 0, 400),
            'user_phone' => mb_substr(preg_replace('/\D/', '', (string) $order['phone']), 0, 20),
            'merchant_ok_url' => $back . '?odeme=kontrol', 'merchant_fail_url' => $back . '?odeme=hata',
            'timeout_limit' => '30', 'currency' => 'TL', 'test_mode' => $testMode, 'lang' => 'tr',
        ]);
        $data = $res['json'];
        if (($data['status'] ?? '') === 'success' && preg_match('/^[A-Za-z0-9]+$/', (string) ($data['token'] ?? ''))) {
            $t = (string) $data['token'];
            return PaymentStart::embed('<script src="https://www.paytr.com/js/iframeResizer.min.js"></script>'
                . '<iframe src="https://www.paytr.com/odeme/guvenli/' . $t . '" id="paytriframe" frameborder="0" scrolling="no" style="width:100%;min-height:600px" title="PayTR güvenli ödeme"></iframe>'
                . '<script>iFrameResize({},"#paytriframe");</script>');
        }
        $app->logger()->log('error', 'PayTR ödeme başlatılamadı', ['order' => $order['number'], 'reason' => $data['reason'] ?? $res['error'], 'http' => $res['status']], 'payment');
        return PaymentStart::failed('Ödeme formu açılamadı' . (!empty($data['reason']) ? ': ' . $data['reason'] : '') . '. Lütfen tekrar deneyin.');
    }

    /** Tarayıcı dönüşü kanıt değildir; sonuç bildirimle gelir. */
    public function handleReturn(App $app, Request $r): PaymentResult
    {
        return new PaymentResult('', false, message: 'PayTR sonucu bildirimle onaylanır');
    }

    public function handleNotify(App $app, Request $r): PaymentResult
    {
        $s = $app->settings();
        $key = $s->secret('pay.paytr.merchant_key');
        $salt = $s->secret('pay.paytr.merchant_salt');
        $oid = $r->str('merchant_oid');
        $status = $r->str('status');
        $total = $r->str('total_amount');
        $expected = base64_encode(hash_hmac('sha256', $oid . $salt . $status . $total, $key, true));
        if ($key === '' || !hash_equals($expected, $r->str('hash'))) {
            $app->logger()->log('warning', 'PayTR bildirimi: imza hatalı', ['oid' => $oid, 'ip' => $r->ip()], 'payment');
            // imzasız isteğe "OK" verilmez; PayTR yeniden dener, saldırgan bir şey kazanmaz
            return new PaymentResult('', false, message: 'imza hatalı', responseBody: 'PAYTR notification failed: bad hash');
        }
        $number = self::orderNumberFromOid($oid);
        $ok = $status === 'success';
        // payment_amount: siparişin ilk tutarı (kuruş); total_amount taksit farkını içerebilir
        $amount = ((int) ($r->str('payment_amount') !== '' ? $r->str('payment_amount') : $total)) / 100;
        return new PaymentResult($number, $ok, $oid, $amount, $ok ? '' : (trim($r->str('failed_reason_msg')) ?: 'Ödeme başarısız'),
            ['merchant_oid' => $oid, 'total_amount' => $total, 'payment_type' => $r->str('payment_type'), 'installment_count' => $r->str('installment_count'),
                'test_mode' => $r->str('test_mode'), 'failed_reason_code' => $r->str('failed_reason_code')],
            'OK', max(1, (int) $r->str('installment_count', '1')));
    }
}
