<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping\Providers;

use Sp\Core\App;
use Sp\Modules\Shipping\Provider;

/**
 * Kargo firması bağlantılarının ortak parçaları: HTTP / SOAP çağrısı, alıcı ve paket bilgisi, telefon ve tutar biçimi.
 * Bağlantılar firmaların yayımladığı servis tanımlarına göre yazıldı; firmayla yapılan sözleşmenin API bilgileriyle
 * önce "Test ortamı" açıkken denenmeli. Canlı hesapla henüz denenmedi.
 */
abstract class CarrierBase implements Provider
{
    public function __construct(protected string $code, protected string $label)
    {
    }

    public function code(): string
    {
        return $this->code;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function ready(): bool
    {
        return true;
    }

    /** Panelde ortak alanlar: test ortamı ve isteğe bağlı servis adresi. */
    protected function commonFields(): array
    {
        return [
            ['key' => 'test_mode', 'label' => 'Test ortamı', 'type' => 'bool'],
            ['key' => 'service_url', 'label' => 'Servis adresi (boş bırakın)', 'type' => 'text', 'help' => 'Firma farklı bir adres verirse yazın; boşsa varsayılan adres kullanılır.'],
        ];
    }

    protected function testMode(array $config): bool
    {
        return ($config['test_mode'] ?? '') === '1';
    }

    /** Panelde girilen adres (https) ya da test/canlı varsayılanı. */
    protected function baseUrl(array $config, string $live, string $test): string
    {
        $custom = trim((string) ($config['service_url'] ?? ''));
        if ($custom !== '' && preg_match('~^https?://~i', $custom)) {
            return rtrim($custom, '/');
        }
        return $this->testMode($config) ? $test : $live;
    }

    /** Zorunlu panel alanları boşsa okunur bir hata döner, doluysa null. */
    protected function missing(array $config, array $keys): ?string
    {
        $labels = array_column($this->fields(), 'label', 'key');
        $empty = array_values(array_filter($keys, fn($k) => trim((string) ($config[$k] ?? '')) === ''));
        return $empty ? $this->label . ' için eksik bilgi: ' . implode(', ', array_map(fn($k) => $labels[$k] ?? $k, $empty)) . '.' : null;
    }

    /** @return array{status: int, body: string, json: mixed, error: string} */
    protected function http(App $app, string $method, string $url, array $headers = [], ?array $json = null, string $raw = '', int $timeout = 40): array
    {
        $body = $raw;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = (string) json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        }
        $headers += ['Accept' => 'application/json'];
        $r = $app->http()->request($method, $url, $headers, $body, $timeout);
        return ['status' => (int) $r['status'], 'body' => (string) $r['body'], 'json' => json_decode((string) $r['body'], true), 'error' => (string) ($r['error'] ?? '')];
    }

    /**
     * SOAP 1.1 çağrısı. Zarf elle kurulur (sunucuda SOAP eklentisi gerekmez).
     * @return array{status: int, body: string, xml: ?\DOMXPath, fault: string, error: string}
     */
    protected function soap(App $app, string $url, string $action, string $bodyXml): array
    {
        $env = '<?xml version="1.0" encoding="utf-8"?>'
            . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
            . '<soap:Body>' . $bodyXml . '</soap:Body></soap:Envelope>';
        $r = $app->http()->request('POST', $url, ['Content-Type' => 'text/xml; charset=utf-8', 'SOAPAction' => '"' . $action . '"', 'Accept' => 'text/xml'], $env, 40);
        $xp = null;
        $fault = '';
        if (trim((string) $r['body']) !== '') {
            $doc = new \DOMDocument();
            $prev = libxml_use_internal_errors(true);
            if ($doc->loadXML((string) $r['body'], LIBXML_NONET | LIBXML_NOCDATA)) {
                $xp = new \DOMXPath($doc);
                $fault = $this->xtext($xp, 'faultstring');
            }
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
        return ['status' => (int) $r['status'], 'body' => (string) $r['body'], 'xml' => $xp, 'fault' => $fault, 'error' => (string) ($r['error'] ?? '')];
    }

    /** XML'de adı verilen ilk elemanın metni (ad alanı önekinden bağımsız). */
    protected function xtext(?\DOMXPath $xp, string $name, ?\DOMNode $ctx = null): string
    {
        if (!$xp) {
            return '';
        }
        $n = $xp->query('.//*[local-name()="' . $name . '"]', $ctx ?? $xp->document->documentElement);
        return $n && $n->length ? trim((string) $n->item(0)->textContent) : '';
    }

    /** @return list<\DOMElement> */
    protected function xall(?\DOMXPath $xp, string $name, ?\DOMNode $ctx = null): array
    {
        if (!$xp) {
            return [];
        }
        $out = [];
        foreach ($xp->query('.//*[local-name()="' . $name . '"]', $ctx ?? $xp->document->documentElement) ?: [] as $n) {
            if ($n instanceof \DOMElement) {
                $out[] = $n;
            }
        }
        return $out;
    }

    protected static function esc(string|int|float $v): string
    {
        return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** SOAP / HTTP hatasını okunur metne çevirir. */
    protected function failure(array $r, string $extra = ''): string
    {
        $l = $this->label;
        if (($r['status'] ?? 0) === 0) {
            return "$l servisine bağlanılamadı." . (($r['error'] ?? '') !== '' ? ' ' . $r['error'] : '');
        }
        $msg = $extra !== '' ? $extra : (string) ($r['fault'] ?? '');
        if ($msg === '' && is_array($r['json'] ?? null)) {
            $j = $r['json'];
            $msg = (string) ($j['detail'] ?? $j['message'] ?? $j['Message'] ?? $j['error']['Message'] ?? $j['error']['Description'] ?? $j['httpMessage'] ?? $j['title'] ?? '');
            if (isset($j['additionalDetails']) && is_array($j['additionalDetails'])) {
                $msg .= ' ' . implode(' ', array_map('strval', array_slice($j['additionalDetails'], 0, 3)));
            }
        }
        return match (true) {
            $r['status'] === 401 => "$l API bilgileri hatalı (401)." . ($msg !== '' ? ' ' . mb_substr(trim($msg), 0, 200) : ''),
            $r['status'] === 403 => "$l isteği reddetti (403): API yetkisini kontrol edin." . ($msg !== '' ? ' ' . mb_substr(trim($msg), 0, 200) : ''),
            default => "$l hatası (HTTP {$r['status']})" . ($msg !== '' ? ': ' . mb_substr(trim($msg), 0, 300) : ''),
        };
    }

    // ---- sipariş bilgileri

    /** @return array{name: string, phone: string, email: string, address: string, district: string, city: string, postcode: string, country: string} */
    protected function receiver(array $order): array
    {
        $s = (array) ($order['shipping'] ?? []);
        return [
            'name' => trim((string) ($s['full_name'] ?? $order['customer_name'] ?? '')),
            'phone' => self::phone((string) ($s['phone'] ?? $order['phone'] ?? '')),
            'email' => trim((string) ($order['email'] ?? '')),
            'address' => trim(preg_replace('/\s+/', ' ', (string) ($s['address'] ?? '')) ?? ''),
            'district' => trim((string) ($s['district'] ?? '')),
            'city' => trim((string) ($s['city'] ?? '')),
            'postcode' => trim((string) ($s['postcode'] ?? '')),
            'country' => strtoupper(trim((string) ($s['country'] ?? 'TR'))) ?: 'TR',
        ];
    }

    /** @return array{name: string, phone: string, address: string, district: string, city: string} */
    protected function sender(): array
    {
        return [
            'name' => setting('shipping.sender_name', setting('site.company', setting('site.name', 'Süpürgeci'))),
            'phone' => self::phone(setting('shipping.sender_phone', setting('site.phone'))),
            'address' => setting('shipping.sender_address', setting('site.address')),
            'district' => setting('shipping.sender_district'),
            'city' => setting('shipping.sender_city'),
        ];
    }

    /**
     * Paket: ürünlerin ağırlık ve desi toplamı (en az 1), içerik metni.
     * @return array{kg: float, desi: float, pieces: int, content: string, value: float}
     */
    protected function parcel(App $app, array $order): array
    {
        $kg = 0.0;
        $desi = 0.0;
        $names = [];
        $items = (array) ($order['items'] ?? []);
        $ids = array_values(array_filter(array_map(fn($i) => (int) ($i['product_id'] ?? 0), $items)));
        $products = [];
        if ($ids) {
            foreach ($app->db()->all('SELECT id, weight, desi FROM products WHERE id IN (' . implode(',', $ids) . ')') as $p) {
                $products[(int) $p['id']] = $p;
            }
        }
        foreach ($items as $i) {
            $p = $products[(int) ($i['product_id'] ?? 0)] ?? [];
            $q = max(1, (int) ($i['qty'] ?? 1));
            $kg += (float) ($p['weight'] ?? 0) * $q;
            $desi += (float) ($p['desi'] ?? 0) * $q;
            $names[] = ($q > 1 ? $q . ' x ' : '') . (string) ($i['name'] ?? '');
        }
        return [
            'kg' => round(max(1.0, $kg), 2), 'desi' => round(max(1.0, $desi), 2), 'pieces' => 1,
            'content' => mb_substr(implode(', ', $names), 0, 200), 'value' => (float) ($order['grand_total'] ?? 0),
        ];
    }

    /** Telefonun son 10 hanesi (5XXXXXXXXX). */
    protected static function phone(string $raw): string
    {
        $d = (string) preg_replace('/\D/', '', $raw);
        return strlen($d) > 10 ? substr($d, -10) : $d;
    }

    /** Türkçe büyük harf (i → İ, ı → I). */
    protected static function upper(string $s): string
    {
        return mb_strtoupper(strtr($s, ['i' => 'İ', 'ı' => 'I']), 'UTF-8');
    }

    /** Karşılaştırma için sade metin: "Kadıköy" → "kadikoy" */
    protected static function fold(string $s): string
    {
        $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c']);
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($s, 'UTF-8'));
    }

    protected static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** Firmaya gönderilecek gönderi anahtarı: sipariş numarası (harf ve rakam). */
    protected static function key(array $order): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $order['number']), 0, 30);
    }
}
