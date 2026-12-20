<?php
declare(strict_types=1);

namespace Sp\Core\Http;

/**
 * Dış servislere HTTP istemcisi (ödeme, kargo, pazaryeri, tedarikçi). Testlerde taşıyıcı (transport) değiştirilebilir.
 * TLS sertifikası her zaman doğrulanır.
 */
final class Client
{
    /** @param (\Closure(string, string, array<string, string>, string): array{status: int, body: string})|null $transport */
    public function __construct(private ?\Closure $transport = null)
    {
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, error: string}
     */
    public function request(string $method, string $url, array $headers = [], string $body = '', int $timeout = 25): array
    {
        if ($this->transport) {
            $r = ($this->transport)($method, $url, $headers, $body);
            return ['status' => (int) $r['status'], 'body' => (string) $r['body'], 'error' => (string) ($r['error'] ?? '')];
        }
        if (!preg_match('~^https?://~i', $url)) {
            return ['status' => 0, 'body' => '', 'error' => 'Geçersiz adres'];
        }
        if (!function_exists('curl_init') || !function_exists('curl_exec')) {
            return ['status' => 0, 'body' => '', 'error' => 'Sunucuda cURL kapalı. Barındırma firmasından açılmasını isteyin.'];
        }
        $ch = curl_init($url);
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . str_replace(["\r", "\n"], '', $v);
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method), CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $timeout, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'Supurgeci-Platform/' . (defined('SP_VERSION') ? SP_VERSION : '1'),
        ]);
        if ($body !== '' || in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $res = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = $res === false ? curl_error($ch) : '';
        curl_close($ch);
        return ['status' => $status, 'body' => $res === false ? '' : (string) $res, 'error' => $err];
    }

    /** @param array<string, mixed> $data @param array<string, string> $headers @return array{status: int, body: string, error: string, json: array<mixed>} */
    public function postJson(string $url, array $data, array $headers = []): array
    {
        $r = $this->request('POST', $url, $headers + ['Content-Type' => 'application/json', 'Accept' => 'application/json'], (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $r['json'] = (array) json_decode($r['body'], true);
        return $r;
    }

    /** @param array<string, scalar> $fields @return array{status: int, body: string, error: string, json: array<mixed>} */
    public function postForm(string $url, array $fields, array $headers = []): array
    {
        $r = $this->request('POST', $url, $headers + ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($fields));
        $r['json'] = (array) json_decode($r['body'], true);
        return $r;
    }
}
