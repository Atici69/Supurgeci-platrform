<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace\Connectors;

use Sp\Core\App;
use Sp\Modules\Marketplace\Connector;

/**
 * Pazaryeri bağlantılarının ortak parçaları: HTTP çağrısı, hata metni, ürün eşleştirme kodu, döviz çevirme, kısa bekleme.
 * Bağlantılar pazaryerlerinin resmi belgelerine göre yazıldı; satıcı hesabının API bilgileriyle canlıda denenecek (status: untested).
 */
abstract class Base implements Connector
{
    /** Testlerde istek sınırı beklemeleri atlanır. */
    public static bool $noSleep = false;

    public function __construct(protected App $app)
    {
    }

    public function status(): string { return 'untested'; }

    /** @return array{status: int, body: string, json: mixed, error: string} */
    protected function call(string $method, string $url, array $headers = [], ?array $json = null, string $raw = '', int $timeout = 40): array
    {
        $body = $raw;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        }
        $headers += ['Accept' => 'application/json'];
        $r = $this->app->http()->request($method, $url, $headers, $body, $timeout);
        return ['status' => (int) $r['status'], 'body' => (string) $r['body'], 'json' => json_decode((string) $r['body'], true), 'error' => (string) ($r['error'] ?? '')];
    }

    /** Pazaryerinin döndürdüğü hata iletisini okunur hale getirir. */
    protected function error(array $r, string $extra = ''): string
    {
        $j = is_array($r['json']) ? $r['json'] : [];
        $msg = $extra !== '' ? $extra : (string) ($j['errors'][0]['message'] ?? $j['errors'][0]['description'] ?? $j['message'] ?? $j['Message'] ?? $j['error_description']
            ?? $j['errorMsg'] ?? $j['error'] ?? $j['title'] ?? (is_string($j['errors'][0] ?? null) ? $j['errors'][0] : ''));
        if (is_array($msg)) {
            $msg = (string) json_encode($msg, JSON_UNESCAPED_UNICODE);
        }
        $l = $this->label();
        return match (true) {
            $r['status'] === 401 => "$l API bilgileri hatalı (401).",
            $r['status'] === 403 => "$l isteği reddetti (403): API yetkisini ve satıcı numarasını kontrol edin." . ($msg !== '' ? ' ' . mb_substr($msg, 0, 200) : ''),
            $r['status'] === 429 => "$l istek sınırı aşıldı (429), biraz sonra yeniden denenecek.",
            $r['status'] === 0 => "$l'a bağlanılamadı." . ($r['error'] !== '' ? ' ' . $r['error'] : ''),
            default => "$l hatası (HTTP {$r['status']})" . ($msg !== '' ? ': ' . mb_substr($msg, 0, 300) : ''),
        };
    }

    /** Panelde "Ürün eşleştirme" seçimi: pazaryerindeki stok kodu sitedeki stok koduna mı barkoda mı denk? */
    protected function matchField(string $default = 'sku'): array
    {
        return ['key' => 'match', 'label' => 'Pazaryerindeki stok kodu, sitedeki hangi alana denk?', 'type' => 'select',
            'options' => ['sku' => 'Stok kodu (SKU)', 'barcode' => 'Barkod'], 'default' => $default];
    }

    protected function matchMode(array $config, string $default = 'sku'): string
    {
        $m = (string) ($config['match'] ?? '');
        return in_array($m, ['sku', 'barcode'], true) ? $m : $default;
    }

    /** Ürünün pazaryerindeki kodu (stok kodu ya da barkod). */
    protected function codeOf(array $item, array $config, string $default = 'sku'): string
    {
        $sku = trim((string) ($item['sku'] ?? ''));
        return $this->matchMode($config, $default) === 'sku' && $sku !== '' ? $sku : trim((string) $item['barcode']);
    }

    /** Sipariş satırı: pazaryerindeki kod, eşleştirme ayarına göre barkod ya da stok kodu olarak yazılır. */
    protected function line(array $config, string $barcode, string $code, string $name, int $qty, float $unit, int $vat, string $default = 'sku'): array
    {
        if ($barcode === '' && $this->matchMode($config, $default) === 'barcode') {
            $barcode = $code;
        }
        return ['barcode' => $barcode, 'sku' => $code, 'name' => $name, 'qty' => max(1, $qty), 'unit_price' => round($unit, 2), 'vat_rate' => $vat > 0 ? $vat : 20];
    }

    /** Türkçe harflere uygun küçük harf (İ → i, I → ı). */
    protected static function lower(string $s): string
    {
        return mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $s), 'UTF-8');
    }

    /** KDV dahil fiyattan KDV hariç fiyat. */
    protected static function net(float $gross, int $vat): float
    {
        return round($gross / (1 + max(0, $vat) / 100), 2);
    }

    /** 1 birim yabancı para kaç TL? Önce paneldeki elle kur, sonra ürün aktarımı modülünün (TCMB) kuru. */
    protected function rate(string $currency, array $config): float
    {
        $currency = strtoupper($currency);
        if ($currency === 'TRY' || $currency === 'TL') {
            return 1.0;
        }
        preg_match_all('/([A-Z]{3})\s*[=:]\s*(\d+(?:[.,]\d+)?)/i', (string) ($config['fx'] ?? ''), $all, PREG_SET_ORDER);
        foreach ($all as $m) {
            $v = (float) str_replace(',', '.', $m[2]);
            if (strtoupper($m[1]) === $currency && $v > 0) {
                return $v;
            }
        }
        $rates = class_exists(\Sp\Modules\Importer\Currency::class) ? \Sp\Modules\Importer\Currency::rates($this->app) : [];
        $v = (float) ($rates[$currency] ?? str_replace(',', '.', setting('import.rate.' . strtolower($currency))));
        if ($v <= 0) {
            throw new \RuntimeException("$currency kuru bulunamadı. {$this->label()} ayarlarında \"Elle kur\" alanına örn. $currency=36,50 yazın.");
        }
        return $v;
    }

    /** TL fiyatı pazaryerinin para birimine çevirir (yukarı yuvarlar). */
    protected function toCurrency(float $try, string $currency, array $config): float
    {
        $r = $this->rate($currency, $config);
        return $r === 1.0 ? round($try, 2) : ceil($try / $r * 100) / 100;
    }

    /** Yabancı para tutarı TL'ye. */
    protected function toTry(float $amount, string $currency, array $config): float
    {
        return round($amount * $this->rate($currency, $config), 2);
    }

    protected function fxField(string $example = 'EUR=36,50; USD=34,20'): array
    {
        return ['key' => 'fx', 'label' => 'Elle kur (boşsa TCMB kuru)', 'type' => 'text', 'help' => "Örn. $example. 1 birimin TL karşılığı."];
    }

    protected function pause(float $seconds): void
    {
        if (!self::$noSleep && $seconds > 0) {
            usleep((int) ($seconds * 1_000_000));
        }
    }

    /** Ayarlarda kısa süreli saklanan değer (erişim jetonu, kod eşlemesi). */
    protected function cacheGet(string $key): ?string
    {
        $raw = $this->app->settings()->secret('mp.cache.' . $this->code() . '.' . $key);
        if ($raw === '') {
            return null;
        }
        $d = json_decode($raw, true);
        return is_array($d) && (int) ($d['exp'] ?? 0) > time() ? (string) $d['v'] : null;
    }

    protected function cacheSet(string $key, string $value, int $ttl): void
    {
        $this->app->settings()->setSecret('mp.cache.' . $this->code() . '.' . $key, (string) json_encode(['v' => $value, 'exp' => time() + $ttl]));
    }

    protected function cacheClear(string $key): void
    {
        $this->app->settings()->setSecret('mp.cache.' . $this->code() . '.' . $key, '');
    }

    protected static function need(array $config, array $keys): ?string
    {
        foreach ($keys as $k => $label) {
            if (trim((string) ($config[$k] ?? '')) === '') {
                return "$label gerekli.";
            }
        }
        return null;
    }
}
