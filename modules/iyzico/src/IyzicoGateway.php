<?php
declare(strict_types=1);

namespace Sp\Modules\Iyzico;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Modules\Shop\Payment\Basket;
use Sp\Modules\Shop\Payment\Gateway;
use Sp\Modules\Shop\Payment\PaymentResult;
use Sp\Modules\Shop\Payment\PaymentStart;

/**
 * iyzico Checkout Form.
 * 1) initialize → paymentPageUrl'e yönlendir, 2) iyzico callbackUrl'e token POST eder,
 * 3) token ile "checkoutform/auth/ecom/detail" sorgulanır; yalnızca bu sunucu yanıtına güvenilir.
 */
final class IyzicoGateway implements Gateway
{
    private const INIT = '/payment/iyzipos/checkoutform/initialize/auth/ecom';
    private const DETAIL = '/payment/iyzipos/checkoutform/auth/ecom/detail';

    public function code(): string { return 'iyzico'; }
    public function label(): string { return setting('pay.iyzico.label') ?: 'Kredi / banka kartı (iyzico)'; }
    public function description(): string { return 'Kartınızla 3D Secure güvenceli ödeme. Taksit seçenekleri iyzico sayfasında gösterilir.'; }
    public function online(): bool { return true; }
    public function fee(App $app, float $total): float { return 0.0; }

    public function enabled(App $app): bool
    {
        return $app->settings()->bool('pay.iyzico.enabled') && setting('pay.iyzico.api_key') !== '' && $app->settings()->secret('pay.iyzico.secret_key') !== '';
    }

    private function base(App $app): string
    {
        return $app->settings()->bool('pay.iyzico.sandbox') ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com';
    }

    /** IYZWSv2 imzalı istek @param array<string, mixed> $body @return array<mixed> */
    private function call(App $app, string $path, array $body): array
    {
        $json = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $apiKey = setting('pay.iyzico.api_key');
        $secret = $app->settings()->secret('pay.iyzico.secret_key');
        $rnd = (string) (int) (microtime(true) * 1000) . random_int(100000, 999999);
        $signature = hash_hmac('sha256', $rnd . $path . $json, $secret);
        $auth = 'IYZWSv2 ' . base64_encode('apiKey:' . $apiKey . '&randomKey:' . $rnd . '&signature:' . $signature);
        $r = $app->http()->request('POST', $this->base($app) . $path, ['Authorization' => $auth, 'x-iyzi-rnd' => $rnd,
            'Content-Type' => 'application/json', 'Accept' => 'application/json'], $json);
        $data = (array) json_decode($r['body'], true);
        if ($r['status'] === 0 || !$data) {
            $app->logger()->log('error', 'iyzico yanıt vermedi', ['path' => $path, 'http' => $r['status'], 'error' => $r['error']], 'payment');
        }
        return $data;
    }

    public function start(App $app, array $order, Request $r): PaymentStart
    {
        $ship = $order['shipping'];
        $bill = $order['billing'] ?: $ship;
        [$name, $surname] = Basket::splitName((string) ($ship['full_name'] ?? $order['customer_name']));
        $lines = Basket::lines($order);
        if (!$lines) {
            return PaymentStart::failed('Ödenecek tutar bulunamadı.');
        }
        $addr = fn(array $a) => ['contactName' => ($a['invoice_type'] ?? '') === 'corporate' && ($a['company'] ?? '') !== '' ? $a['company'] : ($a['full_name'] ?? $order['customer_name']),
            'city' => (string) ($a['city'] ?? ''), 'country' => 'Turkey', 'address' => trim(($a['address'] ?? '') . ' ' . ($a['district'] ?? '')), 'zipCode' => (string) ($a['postcode'] ?? '')];
        $installments = array_values(array_filter(array_map('intval', explode(',', setting('pay.iyzico.installments'))), fn($n) => in_array($n, [1, 2, 3, 4, 6, 9, 12], true)));
        $customer = $order['customer_id'] ? $app->container->get('customers')->find((int) $order['customer_id']) : null;
        $body = [
            'locale' => 'tr', 'conversationId' => $order['number'], 'price' => Basket::amount((float) $order['grand_total']), 'paidPrice' => Basket::amount((float) $order['grand_total']),
            'currency' => 'TRY', 'basketId' => $order['number'], 'paymentGroup' => 'PRODUCT', 'callbackUrl' => url('/odeme/sonuc/iyzico'),
            'buyer' => [
                'id' => $order['customer_id'] ? 'C' . $order['customer_id'] : 'G' . $order['id'], 'name' => $name, 'surname' => $surname,
                'gsmNumber' => Basket::gsm((string) $order['phone']), 'email' => $order['email'],
                // T.C. kimlik numarası toplanmıyor; iyzico'nun e-ticaret için kabul ettiği varsayılan değer gönderilir
                'identityNumber' => '11111111111',
                'registrationDate' => date('Y-m-d H:i:s', strtotime((string) ($customer['created_at'] ?? $order['created_at']))),
                'lastLoginDate' => date('Y-m-d H:i:s', strtotime((string) ($customer['last_login_at'] ?? $order['created_at']))),
                'registrationAddress' => $addr($ship)['address'], 'ip' => $order['ip'] ?: $r->ip(), 'city' => (string) ($ship['city'] ?? ''), 'country' => 'Turkey',
                'zipCode' => (string) ($ship['postcode'] ?? ''),
            ],
            'shippingAddress' => $addr($ship), 'billingAddress' => $addr($bill),
            'basketItems' => array_map(fn($l, $i) => ['id' => $l['id'] . '-' . $i, 'name' => $l['name'] . ($l['qty'] > 1 ? ' x' . $l['qty'] : ''), 'category1' => $l['category'],
                'itemType' => $l['type'], 'price' => Basket::amount($l['price'])], $lines, array_keys($lines)),
        ];
        if ($installments) {
            $body['enabledInstallments'] = $installments;
        }
        $res = $this->call($app, self::INIT, $body);
        if (($res['status'] ?? '') === 'success' && !empty($res['paymentPageUrl']) && str_starts_with((string) $res['paymentPageUrl'], 'https://')) {
            return PaymentStart::redirect((string) $res['paymentPageUrl']);
        }
        $app->logger()->log('error', 'iyzico ödeme başlatılamadı', ['order' => $order['number'], 'code' => $res['errorCode'] ?? '', 'message' => $res['errorMessage'] ?? ''], 'payment');
        return PaymentStart::failed('Ödeme sayfası açılamadı' . (!empty($res['errorMessage']) ? ': ' . $res['errorMessage'] : '') . '. Lütfen tekrar deneyin.');
    }

    private function retrieve(App $app, string $token): PaymentResult
    {
        if (!preg_match('/^[A-Za-z0-9\-_]{10,200}$/', $token)) {
            return new PaymentResult('', false, message: 'Geçersiz ödeme anahtarı');
        }
        $res = $this->call($app, self::DETAIL, ['locale' => 'tr', 'token' => $token]);
        $number = (string) ($res['basketId'] ?? '');
        $ok = ($res['status'] ?? '') === 'success' && ($res['paymentStatus'] ?? '') === 'SUCCESS' && (int) ($res['fraudStatus'] ?? 1) === 1;
        $data = array_intersect_key($res, array_flip(['paymentId', 'price', 'paidPrice', 'installment', 'cardAssociation', 'cardFamily', 'binNumber', 'lastFourDigits', 'fraudStatus', 'authCode']));
        // "price" sepet tutarıdır; "paidPrice" taksit farkını içerebilir
        return new PaymentResult($number, $ok, (string) ($res['paymentId'] ?? ''), (float) ($res['price'] ?? 0),
            $ok ? '' : (string) ($res['errorMessage'] ?? 'Ödeme onaylanmadı'), $data, 'OK', max(1, (int) ($res['installment'] ?? 1)));
    }

    public function handleReturn(App $app, Request $r): PaymentResult
    {
        return $this->retrieve($app, $r->str('token'));
    }

    /** iyzico bildirimi (webhook): gövdedeki token ile iyzico'dan yeniden sorgulanır, gövdeye tek başına güvenilmez. */
    public function handleNotify(App $app, Request $r): PaymentResult
    {
        $token = (string) ($r->json()['token'] ?? $r->str('token'));
        return $this->retrieve($app, $token);
    }
}
