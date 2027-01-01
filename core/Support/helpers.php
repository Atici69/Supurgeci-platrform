<?php
/**
 * Şablonlarda ve modüllerde kullanılan kısa yardımcılar.
 */
declare(strict_types=1);

use Sp\Core\App;

/** HTML kaçırma — şablonlarda her değişken için kullanılır. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app(): App
{
    return App::get();
}

/** Site köküne göre tam adres. */
function url(string $path = ''): string
{
    $base = '';
    try {
        $base = rtrim((string) App::get()->config->get('app.url', ''), '/');
    } catch (Throwable) {
    }
    if (preg_match('~^https?://~', $path)) {
        return $path;
    }
    return $base . '/' . ltrim($path, '/');
}

/** Adlandırılmış rotadan adres. */
function route(string $name, array $params = []): string
{
    return url(App::get()->router()->url($name, $params));
}

function asset(string $path): string
{
    $file = SP_ROOT . '/' . ltrim($path, '/');
    $v = is_file($file) ? substr((string) filemtime($file), -6) : SP_VERSION;
    return url($path) . '?v=' . $v;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(App::get()->session()->csrfToken()) . '">';
}

function csrf_token(): string
{
    return App::get()->session()->csrfToken();
}

function setting(string $key, string $default = ''): string
{
    return App::get()->settings()->get($key, $default);
}

/** Sayı ayarı; panelde boş bırakılmışsa varsayılan kullanılır (boş alan 0 sayılmaz). */
function setting_int(string $key, int $default, int $min = PHP_INT_MIN): int
{
    $v = trim(setting($key, (string) $default));
    $n = $v === '' ? $default : (int) $v;
    return $n < $min ? $default : $n;
}

/**
 * Panelde Türkçe ya da İngilizce yazılmış tutarı sayıya çevirir; okunamazsa null.
 * "3.000" → 3000, "1.250,50 TL" → 1250.5, "79,90" → 79.9, "79.90" → 79.9, "₺750" → 750.
 * Yalnız nokta varsa ve 3'erli gruplar hâlindeyse ("3.000", "1.000.000") nokta binlik ayırıcı sayılır.
 */
function parse_number(string $v): ?float
{
    $v = str_ireplace(['TL', '₺', ' ', "\u{00A0}"], '', trim($v));
    if ($v === '') {
        return null;
    }
    $dot = strrpos($v, '.');
    $comma = strrpos($v, ',');
    if ($dot !== false && $comma !== false) {
        $v = $comma > $dot ? str_replace(['.', ','], ['', '.'], $v) : str_replace(',', '', $v);
    } elseif ($comma !== false) {
        $v = substr_count($v, ',') > 1 ? str_replace(',', '', $v) : str_replace(',', '.', $v);
    } elseif ($dot !== false && preg_match('~^-?\d{1,3}(\.\d{3})+$~', $v)) {
        $v = str_replace('.', '', $v);
    }
    return is_numeric($v) ? (float) $v : null;
}

/** Tutar ayarı (TL, desi vb.); "3.000" gibi Türkçe yazımı doğru okur, boş/okunamazsa varsayılan. */
function setting_float(string $key, float $default = 0.0): float
{
    return parse_number(setting($key, '')) ?? $default;
}

/** 1234.5 → "1.234,50 TL" */
function money(float|int|string|null $amount, bool $symbol = true): string
{
    return number_format((float) $amount, 2, ',', '.') . ($symbol ? ' TL' : '');
}

/**
 * WhatsApp için uluslararası numara: "0545 895 94 69", "545...", "+90 545..." → "905458959469".
 * wa.me başında 0 olan numarayı açamaz; boş ya da okunamazsa boş döner.
 */
function whatsapp_number(string $v): string
{
    $n = preg_replace('/\D/', '', $v) ?? '';
    if (str_starts_with($n, '00')) {
        $n = substr($n, 2);
    }
    if (strlen($n) === 11 && $n[0] === '0') {
        $n = '90' . substr($n, 1);
    } elseif (strlen($n) === 10 && $n[0] === '5') {
        $n = '90' . $n;
    }
    return strlen($n) >= 10 ? $n : '';
}

function old(string $key, string $default = ''): string
{
    return App::get()->session()->old($key, $default);
}

/** Türkçe karakterleri dönüştürerek adres dostu metin üretir. */
function slugify(string $text, string $fallback = 'kayit'): string
{
    $text = strtr($text, ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i',
        'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u']);
    $text = mb_strtolower($text);
    $text = (string) preg_replace('~[^a-z0-9]+~', '-', $text);
    $text = trim($text, '-');
    return $text !== '' ? mb_substr($text, 0, 180) : $fallback;
}

/**
 * Dışarıdan gelen ürün açıklaması gibi HTML'i temizler: izinli etiketler
 * kalır, tüm öznitelikler (on*, style, href…) silinir.
 */
function clean_html(string $html): string
{
    $html = (string) preg_replace('~<(script|style|iframe|object|embed|form|svg|math)\b[^>]*>.*?</\1>~is', '', $html);
    // izin verilmeyen etiketler silinirken yazı bitişmesin: özellik listesi (dl) tabloya, diğer blok etiketleri paragrafa döner
    $html = (string) preg_replace_callback('~<dl\b[^>]*>(.*?)</dl>~is', function ($m) {
        $rows = (string) preg_replace('~<dt\b[^>]*>(.*?)</dt>\s*<dd\b[^>]*>(.*?)</dd>~is', '<tr><td>$1</td><td>$2</td></tr>', $m[1]);
        return '<table><tbody>' . $rows . '</tbody></table>';
    }, $html);
    $html = (string) preg_replace('~<(h1|h6|section|article|header|footer|figure|figcaption|address|pre|dt|dd|main|aside|nav)\b[^>]*>~i', '<p>', $html);
    $html = (string) preg_replace('~</(h1|h6|section|article|header|footer|figure|figcaption|address|pre|dt|dd|main|aside|nav)>~i', '</p>', $html);
    $html = strip_tags($html, '<p><br><b><strong><i><em><u><ul><ol><li><table><thead><tbody><tr><td><th><h2><h3><h4><h5><span><div><blockquote>');
    return (string) preg_replace('~<(/?)([a-z0-9]+)\b[^>]*?(/?)>~i', '<$1$2$3>', $html);
}

/** "3 gün önce" gibi okunur zaman. */
function ago(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $d = time() - (int) strtotime($datetime);
    return match (true) {
        $d < 60 => 'az önce',
        $d < 3600 => intdiv($d, 60) . ' dk önce',
        $d < 86400 => intdiv($d, 3600) . ' sa önce',
        $d < 86400 * 30 => intdiv($d, 86400) . ' gün önce',
        default => date('d.m.Y', (int) strtotime($datetime)),
    };
}

/** Türkçe kurallarıyla küçük harf: "İSTANBUL" → "istanbul", "IŞIK" → "ışık". */
function tr_lower(string $s): string
{
    return mb_strtolower(strtr($s, ['İ' => 'i', 'I' => 'ı']), 'UTF-8');
}

/** Etkin temanın logosu (panel ve e-postalar için). $light: koyu zemin için açık renkli sürüm. Logo yoksa boş döner. */
function brand_logo(bool $light = false): string
{
    $app = App::get();
    $theme = $app->view()->theme();
    foreach ($light ? ['logo-light.svg', 'logo-light.png', 'logo.svg', 'logo.png'] : ['logo.svg', 'logo.png'] as $f) {
        if (is_file($app->path("themes/$theme/assets/img/$f"))) {
            return asset("themes/$theme/assets/img/$f");
        }
    }
    return '';
}
