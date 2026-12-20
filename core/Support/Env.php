<?php
declare(strict_types=1);

namespace Sp\Core\Support;

/**
 * Paylaşımlı barındırmada kapatılabilen PHP fonksiyonları için güvenli sarmalayıcılar.
 * PHP 8'de disable_functions ile kapatılan fonksiyon tanımsız sayılır ve çağrılırsa ölümcül hata verir;
 * "@" bunu engellemez. Bu yüzden her çağrıdan önce function_exists ile bakılır.
 */
final class Env
{
    public static function has(string $fn): bool
    {
        return function_exists($fn);
    }

    public static function ini(string $key, string $default = ''): string
    {
        if (!function_exists('ini_get')) {
            return $default;
        }
        $v = ini_get($key);
        return $v === false ? $default : (string) $v;
    }

    public static function iniSet(string $key, string $value): void
    {
        if (function_exists('ini_set')) {
            @ini_set($key, $value);
        }
    }

    public static function diskFree(string $path): ?float
    {
        if (!function_exists('disk_free_space')) {
            return null;
        }
        $v = @disk_free_space($path);
        return $v === false ? null : (float) $v;
    }

    public static function chmod(string $file, int $mode): void
    {
        if (function_exists('chmod')) {
            @chmod($file, $mode);
        }
    }

    /**
     * Geçici dosya yolu: sistemin /tmp klasörü yerine storage/tmp (open_basedir kısıtlı sunucularda /tmp'ye erişilemeyebilir).
     * Dosyayı çağıran siler.
     */
    public static function tmpFile(string $prefix = 'sp', string $ext = ''): string
    {
        $dir = (defined('SP_ROOT') ? SP_ROOT : dirname(__DIR__, 2)) . '/storage/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/' . preg_replace('/[^a-z0-9_-]/i', '', $prefix) . '-' . bin2hex(random_bytes(8)) . ($ext !== '' ? '.' . ltrim($ext, '.') : '');
    }

    /** Sunucuda kapatılmış fonksiyonlardan yazılımın kullandıkları (Sistem durumu sayfası için) @return list<string> */
    public static function disabledUsed(): array
    {
        $used = ['curl_init', 'curl_exec', 'mail', 'imagecreatefromstring', 'imagewebp', 'imagejpeg', 'disk_free_space', 'ini_set', 'ini_get', 'chmod', 'flock', 'random_bytes', 'openssl_encrypt'];
        return array_values(array_filter($used, fn($f) => !function_exists($f)));
    }
}
