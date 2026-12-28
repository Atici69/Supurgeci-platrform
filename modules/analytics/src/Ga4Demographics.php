<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

use Sp\Core\App;

/**
 * Yaş ve cinsiyet: site ziyaretçinin yaşını bilemez. Bu bilgi yalnızca Google Analytics 4'ün demografi verisinden gelir
 * (Google signals açık olmalı; Google, kişiyi tanınabilir kılmamak için az sayıdaki grupları gizler).
 *
 * Bağlantı: Google Cloud'da bir hizmet hesabı (JSON anahtarı) açılır, GA4 mülküne "Görüntüleyen" olarak eklenir,
 * panele mülk kimliği ve JSON yapıştırılır. Google Analytics Data API v1 (runReport) ile okunur, 6 saat önbelleğe alınır.
 */
final class Ga4Demographics
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API = 'https://analyticsdata.googleapis.com/v1beta/properties/%s:runReport';
    private const AGE = ['18-24' => '18-24', '25-34' => '25-34', '35-44' => '35-44', '45-54' => '45-54', '55-64' => '55-64', '65+' => '65 ve üstü', 'unknown' => 'Bilinmiyor'];
    private const GENDER = ['male' => 'Erkek', 'female' => 'Kadın', 'unknown' => 'Bilinmiyor'];

    public function __construct(private App $app)
    {
    }

    public function configured(): bool
    {
        return $this->propertyId() !== '' && $this->credentials() !== null;
    }

    public function propertyId(): string
    {
        return (string) preg_replace('/\D/', '', setting('analytics.ga4_property'));
    }

    /** @return array{client_email: string, private_key: string}|null */
    public function credentials(): ?array
    {
        $j = json_decode($this->app->settings()->secret('analytics.ga4_credentials'), true);
        if (!is_array($j) || empty($j['client_email']) || empty($j['private_key'])) {
            return null;
        }
        return ['client_email' => (string) $j['client_email'], 'private_key' => (string) $j['private_key']];
    }

    /** Panelden kaydedilen JSON'u doğrular. Hata metni ya da null döner. */
    public static function validate(string $json): ?string
    {
        $j = json_decode($json, true);
        if (!is_array($j) || ($j['type'] ?? '') !== 'service_account' || empty($j['client_email']) || empty($j['private_key'])) {
            return 'Bu bir hizmet hesabı JSON anahtarı değil. Google Cloud > IAM > Hizmet hesapları > Anahtarlar > JSON indirin.';
        }
        if (!function_exists('openssl_pkey_get_private') || !@openssl_pkey_get_private((string) $j['private_key'])) {
            return 'JSON içindeki özel anahtar okunamadı (sunucuda OpenSSL kapalı olabilir).';
        }
        return null;
    }

    /** RS256 imzalı JWT (Google OAuth hizmet hesabı akışı). */
    public static function jwt(string $email, string $privateKey, int $now): string
    {
        $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $head = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = $b64((string) json_encode(['iss' => $email, 'scope' => 'https://www.googleapis.com/auth/analytics.readonly', 'aud' => self::TOKEN_URL,
            'iat' => $now, 'exp' => $now + 3600]));
        $sig = '';
        if (!openssl_sign($head . '.' . $claim, $sig, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('JWT imzalanamadı.');
        }
        return $head . '.' . $claim . '.' . $b64($sig);
    }

    /**
     * @return array{ages: list<array{label: string, users: int}>, genders: list<array{label: string, users: int}>, cross: array<string, array<string, int>>, total: int, fetched_at: string}
     */
    public function report(string $from, string $to, bool $fresh = false): array
    {
        if (!$this->configured()) {
            throw new \RuntimeException('Google Analytics bağlantısı kurulmamış.');
        }
        $key = 'analytics.ga4demo.' . md5($this->propertyId() . $from . $to);
        if (!$fresh && is_array($c = $this->app->cache()->get($key))) {
            return $c;
        }
        $cr = (array) $this->credentials();
        $http = $this->app->http();
        $tok = $http->postForm(self::TOKEN_URL, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => self::jwt($cr['client_email'], $cr['private_key'], time())]);
        $token = (string) (json_decode($tok['body'], true)['access_token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException('Google erişim anahtarı alınamadı: ' . mb_substr($tok['error'] ?: $tok['body'], 0, 200));
        }
        $res = $http->postJson(sprintf(self::API, $this->propertyId()), [
            'dateRanges' => [['startDate' => $from, 'endDate' => $to]],
            'dimensions' => [['name' => 'userAgeBracket'], ['name' => 'userGender']],
            'metrics' => [['name' => 'activeUsers']],
            'limit' => 100,
        ], ['Authorization' => 'Bearer ' . $token]);
        if ($res['status'] !== 200) {
            $msg = (string) ($res['json']['error']['message'] ?? ($res['error'] ?: 'HTTP ' . $res['status']));
            if ($res['status'] === 403) {
                $msg .= ' (Hizmet hesabının e-postasını GA4 > Yönetici > Mülk erişim yönetimi bölümünden "Görüntüleyen" olarak ekleyin.)';
            }
            throw new \RuntimeException('Google Analytics yanıtı: ' . mb_substr($msg, 0, 300));
        }
        $out = self::parse($res['json']);
        $this->app->cache()->set($key, $out, 6 * 3600);
        return $out;
    }

    /** runReport yanıtını panel tablosuna çevirir. @param array<mixed> $json */
    public static function parse(array $json): array
    {
        $ages = [];
        $genders = [];
        $cross = [];
        $total = 0;
        foreach ((array) ($json['rows'] ?? []) as $row) {
            $age = (string) ($row['dimensionValues'][0]['value'] ?? 'unknown');
            $gender = (string) ($row['dimensionValues'][1]['value'] ?? 'unknown');
            $n = (int) ($row['metricValues'][0]['value'] ?? 0);
            $a = self::AGE[$age] ?? $age;
            $g = self::GENDER[$gender] ?? $gender;
            $ages[$a] = ($ages[$a] ?? 0) + $n;
            $genders[$g] = ($genders[$g] ?? 0) + $n;
            $cross[$a][$g] = ($cross[$a][$g] ?? 0) + $n;
            $total += $n;
        }
        $order = array_flip(array_values(self::AGE));
        uksort($ages, fn($x, $y) => ($order[$x] ?? 99) <=> ($order[$y] ?? 99));
        uksort($cross, fn($x, $y) => ($order[$x] ?? 99) <=> ($order[$y] ?? 99));
        arsort($genders);
        $list = fn(array $m) => array_map(fn($k, $v) => ['label' => (string) $k, 'users' => (int) $v], array_keys($m), array_values($m));
        return ['ages' => $list($ages), 'genders' => $list($genders), 'cross' => $cross, 'total' => $total, 'fetched_at' => date('d.m.Y H:i')];
    }
}
