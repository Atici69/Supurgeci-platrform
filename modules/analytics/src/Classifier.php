<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

/**
 * Ziyaretin kaynağı (nereden geldi), cihaz / tarayıcı ve il adı çözümlemesi.
 * Durumsuz yardımcılar; testlerde doğrudan çağrılır.
 */
final class Classifier
{
    /** Yönlendiren alan adı => [kaynak, ortam]. İlk eşleşen kazanır (gemini.google.com, google'dan önce). */
    private const REFERRERS = [
        ['~(^|\.)chatgpt\.com$|(^|\.)openai\.com$~', 'chatgpt', 'yapay-zeka'],
        ['~(^|\.)perplexity\.ai$~', 'perplexity', 'yapay-zeka'],
        ['~^gemini\.google\.com$|^bard\.google\.com$~', 'gemini', 'yapay-zeka'],
        ['~(^|\.)copilot\.microsoft\.com$~', 'copilot', 'yapay-zeka'],
        ['~(^|\.)claude\.ai$~', 'claude', 'yapay-zeka'],
        ['~(^|\.)googleadservices\.com$|(^|\.)doubleclick\.net$|^googleads\.g\.doubleclick~', 'google', 'reklam'],
        ['~(^|\.)google\.[a-z.]+$~', 'google', 'organik'],
        ['~(^|\.)bing\.com$~', 'bing', 'organik'],
        ['~(^|\.)yandex\.[a-z.]+$|(^|\.)ya\.ru$~', 'yandex', 'organik'],
        ['~(^|\.)duckduckgo\.com$~', 'duckduckgo', 'organik'],
        ['~(^|\.)yahoo\.com$~', 'yahoo', 'organik'],
        ['~(^|\.)instagram\.com$~', 'instagram', 'sosyal'],
        ['~(^|\.)facebook\.com$|(^|\.)fb\.com$|(^|\.)fb\.me$~', 'facebook', 'sosyal'],
        ['~(^|\.)tiktok\.com$~', 'tiktok', 'sosyal'],
        ['~(^|\.)youtube\.com$|^youtu\.be$~', 'youtube', 'sosyal'],
        ['~^t\.co$|(^|\.)twitter\.com$|(^|\.)x\.com$~', 'x', 'sosyal'],
        ['~(^|\.)whatsapp\.com$|^wa\.me$~', 'whatsapp', 'sosyal'],
        ['~(^|\.)t\.me$|(^|\.)telegram\.org$~', 'telegram', 'sosyal'],
        ['~(^|\.)pinterest\.[a-z.]+$~', 'pinterest', 'sosyal'],
        ['~(^|\.)linkedin\.com$|^lnkd\.in$~', 'linkedin', 'sosyal'],
        ['~(^|\.)eksisozluk\.com$~', 'ekşi sözlük', 'sosyal'],
        ['~(^|\.)akakce\.com$~', 'akakçe', 'fiyat-karsilastirma'],
        ['~(^|\.)cimri\.com$~', 'cimri', 'fiyat-karsilastirma'],
        ['~(^|\.)epey\.com$~', 'epey', 'fiyat-karsilastirma'],
        ['~(^|\.)trendyol\.com$~', 'trendyol', 'yönlendirme'],
        ['~(^|\.)hepsiburada\.com$~', 'hepsiburada', 'yönlendirme'],
        ['~(^|\.)n11\.com$~', 'n11', 'yönlendirme'],
        ['~(^|\.)(mail\.google\.com|outlook\.live\.com|outlook\.office\.com|mail\.yandex\.com|mail\.yahoo\.com)$~', 'e-posta', 'e-posta'],
    ];

    /** Türkiye'nin 81 ili: ASCII yazımı (Cloudflare / DB-IP) => Türkçe yazımı. */
    public const PROVINCES = ['Adana', 'Adıyaman', 'Afyonkarahisar', 'Ağrı', 'Aksaray', 'Amasya', 'Ankara', 'Antalya', 'Ardahan', 'Artvin', 'Aydın', 'Balıkesir',
        'Bartın', 'Batman', 'Bayburt', 'Bilecik', 'Bingöl', 'Bitlis', 'Bolu', 'Burdur', 'Bursa', 'Çanakkale', 'Çankırı', 'Çorum', 'Denizli', 'Diyarbakır', 'Düzce',
        'Edirne', 'Elazığ', 'Erzincan', 'Erzurum', 'Eskişehir', 'Gaziantep', 'Giresun', 'Gümüşhane', 'Hakkari', 'Hatay', 'Iğdır', 'Isparta', 'İstanbul', 'İzmir',
        'Kahramanmaraş', 'Karabük', 'Karaman', 'Kars', 'Kastamonu', 'Kayseri', 'Kilis', 'Kırıkkale', 'Kırklareli', 'Kırşehir', 'Kocaeli', 'Konya', 'Kütahya',
        'Malatya', 'Manisa', 'Mardin', 'Mersin', 'Muğla', 'Muş', 'Nevşehir', 'Niğde', 'Ordu', 'Osmaniye', 'Rize', 'Sakarya', 'Samsun', 'Şanlıurfa', 'Siirt',
        'Sinop', 'Şırnak', 'Sivas', 'Tekirdağ', 'Tokat', 'Trabzon', 'Tunceli', 'Uşak', 'Van', 'Yalova', 'Yozgat', 'Zonguldak'];

    /** Eski / farklı yazımlar. */
    private const PROVINCE_ALIASES = ['icel' => 'Mersin', 'afyon' => 'Afyonkarahisar', 'sanliurfa' => 'Şanlıurfa', 'urfa' => 'Şanlıurfa', 'maras' => 'Kahramanmaraş',
        'k. maras' => 'Kahramanmaraş', 'antep' => 'Gaziantep', 'izmit' => 'Kocaeli', 'adapazari' => 'Sakarya', 'antakya' => 'Hatay', 'istanbul province' => 'İstanbul',
        'ankara province' => 'Ankara', 'izmir province' => 'İzmir'];

    /**
     * Ziyaretin kaynağı.
     * @param array<string, mixed> $query sayfa adresinin sorgu parametreleri (utm_*, gclid, fbclid ...)
     * @return array{source: string, medium: string, campaign: string, term: string, referrer_host: string}
     */
    public static function source(string $referrer, array $query, string $ownHost = '', string $userAgent = ''): array
    {
        $q = fn(string $k): string => mb_substr(trim(strip_tags((string) (is_scalar($query[$k] ?? null) ? $query[$k] : ''))), 0, 120);
        $host = strtolower((string) parse_url($referrer, PHP_URL_HOST));
        $host = (string) preg_replace('/^www\./', '', $host);
        $own = (string) preg_replace('/^www\./', '', strtolower($ownHost));
        if ($host !== '' && $own !== '' && ($host === $own || str_ends_with($host, '.' . $own))) {
            $host = '';    // sitenin kendi sayfası: dışarıdan gelmiyor
        }
        $out = ['source' => '', 'medium' => '', 'campaign' => $q('utm_campaign'), 'term' => $q('utm_term'), 'referrer_host' => mb_substr($host, 0, 120)];

        // 1) Etiketli bağlantı (UTM) her zaman önce gelir
        if ($q('utm_source') !== '') {
            $out['source'] = mb_strtolower($q('utm_source'), 'UTF-8');
            $m = mb_strtolower($q('utm_medium'), 'UTF-8');
            $out['medium'] = match (true) {
                $m === '' => 'kampanya',
                (bool) preg_match('/cpc|ppc|paid|ads?$|reklam|display|banner|cpm|retarget/', $m) => 'reklam',
                (bool) preg_match('/social|sosyal|story|reel|post|bio/', $m) => 'sosyal',
                (bool) preg_match('/mail|bulten|newsletter/', $m) => 'e-posta',
                (bool) preg_match('/sms/', $m) => 'sms',
                (bool) preg_match('/organic|organik|seo/', $m) => 'organik',
                (bool) preg_match('/qr/', $m) => 'qr-kod',
                default => mb_substr($m, 0, 30),
            };
            return $out;
        }
        // 2) Reklam tıklama kimlikleri
        foreach (['gclid' => 'google', 'gbraid' => 'google', 'wbraid' => 'google', 'msclkid' => 'bing', 'ttclid' => 'tiktok', 'yclid' => 'yandex'] as $k => $src) {
            if ($q($k) !== '') {
                return ['source' => $src, 'medium' => 'reklam'] + $out;
            }
        }
        if ($q('fbclid') !== '') {
            // fbclid hem reklamda hem normal paylaşımda eklenir; Instagram uygulamasından mı Facebook'tan mı geldiğine bakılır
            $src = str_contains($host, 'instagram') || stripos($userAgent, 'Instagram') !== false ? 'instagram' : 'facebook';
            return ['source' => $src, 'medium' => 'sosyal'] + $out;
        }
        // 3) Yönlendiren site
        if ($host !== '') {
            foreach (self::REFERRERS as [$re, $src, $medium]) {
                if (preg_match($re, $host)) {
                    return ['source' => $src, 'medium' => $medium] + $out;
                }
            }
            return ['source' => $host, 'medium' => 'yönlendirme'] + $out;
        }
        // 4) Uygulama içi tarayıcılar çoğu zaman yönlendiren adres göndermez
        foreach (['Instagram' => 'instagram', 'FBAN' => 'facebook', 'FBAV' => 'facebook', 'musical_ly' => 'tiktok', 'BytedanceWebview' => 'tiktok', 'WhatsApp' => 'whatsapp'] as $needle => $src) {
            if (stripos($userAgent, $needle) !== false) {
                return ['source' => $src, 'medium' => 'sosyal'] + $out;
            }
        }
        return ['source' => '(doğrudan)', 'medium' => 'doğrudan'] + $out;
    }

    /** Arama motoru, önizleme ve izleme botları sayılmaz. */
    public static function isBot(string $ua): bool
    {
        return $ua === '' || (bool) preg_match('~bot\b|bot/|crawl|spider|slurp|mediapartners|facebookexternalhit|facebookcatalog|embedly|preview|headless|lighthouse|pagespeed|pingdom|uptime|monitor|curl/|wget|python|java/|go-http|okhttp|axios|node-fetch|php/|scrapy|httpclient|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|claudebot|ccbot|applebot|yandex(bot|images)|bingpreview|whatsapp/|telegrambot|discordbot|skypeuripreview~i', $ua);
    }

    /** @return array{device: string, os: string, browser: string} */
    public static function userAgent(string $ua): array
    {
        $device = match (true) {
            (bool) preg_match('/iPad|Tablet|PlayBook|Silk|Kindle|SM-T\d|SM-X\d|Tab\b/i', $ua) => 'tablet',
            (bool) preg_match('/Android/i', $ua) && !preg_match('/Mobile/i', $ua) => 'tablet',
            (bool) preg_match('/Mobi|iPhone|iPod|Android|Windows Phone|Opera Mini|IEMobile/i', $ua) => 'mobil',
            default => 'masaüstü',
        };
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod|CPU OS|iOS/i', $ua) => 'iOS',
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/HarmonyOS|HuaweiBrowser/i', $ua) => 'HarmonyOS',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/CrOS/i', $ua) => 'ChromeOS',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => 'Diğer',
        };
        $browser = match (true) {
            (bool) preg_match('/Instagram/i', $ua) => 'Instagram uygulaması',
            (bool) preg_match('/FBAN|FBAV|FB_IAB/i', $ua) => 'Facebook uygulaması',
            (bool) preg_match('/musical_ly|BytedanceWebview|TikTok/i', $ua) => 'TikTok uygulaması',
            (bool) preg_match('/SamsungBrowser/i', $ua) => 'Samsung Internet',
            (bool) preg_match('/YaBrowser/i', $ua) => 'Yandex',
            (bool) preg_match('/Edg(e|A|iOS)?\//i', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua) => 'Opera',
            (bool) preg_match('/HuaweiBrowser/i', $ua) => 'Huawei Browser',
            (bool) preg_match('/MiuiBrowser|XiaoMi/i', $ua) => 'Mi Browser',
            (bool) preg_match('/Firefox|FxiOS/i', $ua) => 'Firefox',
            (bool) preg_match('/CriOS|Chrome\//i', $ua) => 'Chrome',
            (bool) preg_match('/Safari/i', $ua) => 'Safari',
            default => 'Diğer',
        };
        return ['device' => $device, 'os' => $os, 'browser' => $browser];
    }

    /** "Istanbul", "IZMIR", "Sanliurfa" gibi yazımları Türkçe il adına çevirir; il değilse olduğu gibi (baş harfleri büyük) döner. */
    public static function province(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }
        $key = self::ascii($name);
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::PROVINCES as $p) {
                $map[self::ascii($p)] = $p;
            }
            foreach (self::PROVINCE_ALIASES as $k => $v) {
                $map[$k] = $v;
            }
        }
        $key = (string) preg_replace('/\s+(province|ili|il)$/', '', $key);
        return $map[$key] ?? mb_convert_case(mb_substr($name, 0, 80), MB_CASE_TITLE, 'UTF-8');
    }

    private static function ascii(string $s): string
    {
        $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c', 'Â' => 'a', 'â' => 'a']);
        return strtolower(trim((string) preg_replace('/\s+/', ' ', $s)));
    }

    /** Medium kodunun panelde görünen adı. */
    public static function mediumLabel(string $m): string
    {
        return [
            'organik' => 'Arama (organik)', 'reklam' => 'Reklam', 'sosyal' => 'Sosyal medya', 'yönlendirme' => 'Başka site', 'doğrudan' => 'Doğrudan',
            'e-posta' => 'E-posta', 'sms' => 'SMS', 'yapay-zeka' => 'Yapay zekâ asistanı', 'fiyat-karsilastirma' => 'Fiyat karşılaştırma', 'kampanya' => 'Kampanya bağlantısı',
            'qr-kod' => 'QR kod',
        ][$m] ?? ($m === '' ? 'Bilinmiyor' : $m);
    }
}
