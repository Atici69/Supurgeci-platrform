<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

use Sp\Core\App;
use Sp\Core\Http\Request;

/**
 * Ziyaretçinin il / ilçesi.
 *
 *  1. Cloudflare "Add visitor location headers" açıksa istekle gelen cf-ipcity / cf-region başlıkları (en doğru ve en hızlı yol).
 *  2. Yoksa yerel geo_ip tablosu: DB-IP "IP to City Lite" verisinin yalnızca Türkiye satırları (CC BY 4.0, aylık güncellenir).
 *  3. İkisi de yoksa yalnızca ülke (cf-ipcountry).
 *
 * IP adresi hiçbir yere yazılmaz; yalnızca il / ilçe adı ziyarete eklenir.
 */
final class GeoIp
{
    public const SOURCE_URL = 'https://download.db-ip.com/free/dbip-city-lite-%s.csv.gz';

    public function __construct(private App $app)
    {
    }

    /** @return array{country: string, region: string, city: string} */
    public function locate(Request $r): array
    {
        $country = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $r->header('CF-IPCountry')) ?? '', 0, 2));
        if ($country === 'XX' || $country === 'T1') {
            $country = '';
        }
        $region = self::header($r, 'CF-Region');
        $city = self::header($r, 'CF-IPCity');
        if ($region === '' && $city === '') {
            $hit = $this->lookup($r->ip());
            if ($hit) {
                return $hit;
            }
        }
        $country = $country ?: ($region !== '' || $city !== '' ? 'TR' : '');
        return ['country' => $country, 'region' => $country === 'TR' || $country === '' ? Classifier::province($region) : mb_substr($region, 0, 80),
            'city' => mb_convert_case(mb_substr($city, 0, 80), MB_CASE_TITLE, 'UTF-8')];
    }

    private static function header(Request $r, string $name): string
    {
        $v = $r->header($name);
        // Cloudflare başlıkları UTF-8 olmayabilir (Latin-1) ya da yüzde kodlu gelebilir
        if (str_contains($v, '%')) {
            $v = rawurldecode($v);
        }
        if ($v !== '' && !mb_check_encoding($v, 'UTF-8')) {
            $v = mb_convert_encoding($v, 'UTF-8', 'ISO-8859-1');
        }
        return trim(strip_tags($v));
    }

    /** IP adresini 32 haneli onaltılık metne çevirir (IPv4 de IPv6 biçimine eşlenir). */
    public static function hex(string $ip): ?string
    {
        if (!function_exists('inet_pton')) {
            return null;
        }
        $bin = @inet_pton(trim($ip));
        if ($bin === false) {
            return null;
        }
        $hex = bin2hex($bin);
        return strlen($hex) === 8 ? '00000000000000000000ffff' . $hex : $hex;
    }

    /** @return array{country: string, region: string, city: string}|null */
    public function lookup(string $ip): ?array
    {
        $batch = (int) setting('analytics.geo_batch', '0');
        $hex = self::hex($ip);
        if ($batch <= 0 || $hex === null) {
            return null;
        }
        $row = $this->app->db()->first('SELECT ip_to, country, region, city FROM geo_ip WHERE batch = ? AND ip_from <= ? ORDER BY ip_from DESC LIMIT 1', [$batch, $hex]);
        if (!$row || strcmp((string) $row['ip_to'], $hex) < 0) {
            return null;
        }
        return ['country' => (string) $row['country'], 'region' => (string) $row['region'], 'city' => (string) $row['city']];
    }

    public function rowCount(): int
    {
        $batch = (int) setting('analytics.geo_batch', '0');
        return $batch > 0 ? (int) $this->app->db()->value('SELECT COUNT(*) FROM geo_ip WHERE batch = ?', [$batch]) : 0;
    }

    /**
     * DB-IP aylık dosyasını indirir ve Türkiye satırlarını yükler. Kuyruktan (cron) çalışır.
     * Başarılıysa yüklenen satır sayısını döndürür.
     */
    public function refresh(?string $file = null): int
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        $dir = $this->app->path('storage/tmp');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $download = $file === null;
        if ($download) {
            $file = $dir . '/dbip-city-lite.csv.gz';
            $this->download($file);
        }
        $count = $this->import((string) $file);
        if ($download) {
            @unlink((string) $file);
        }
        return $count;
    }

    private function download(string $file): void
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Sunucuda cURL kapalı.');
        }
        $last = '';
        foreach ([date('Y-m'), date('Y-m', strtotime('first day of last month'))] as $month) {
            $fh = fopen($file, 'wb');
            if (!$fh) {
                throw new \RuntimeException('Geçici dosya yazılamadı: storage/tmp');
            }
            $ch = curl_init(sprintf(self::SOURCE_URL, $month));
            curl_setopt_array($ch, [CURLOPT_FILE => $fh, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 600, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_USERAGENT => 'Supurgeci-Platform']);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $last = curl_error($ch) ?: 'HTTP ' . $status;
            curl_close($ch);
            fclose($fh);
            if ($status === 200 && filesize($file) > 1000000) {
                return;
            }
        }
        @unlink($file);
        throw new \RuntimeException('DB-IP dosyası indirilemedi (' . $last . ').');
    }

    /** CSV (gz ya da düz) içinden Türkiye satırlarını yeni bir parti olarak yükler, eski partiyi siler. */
    public function import(string $file): int
    {
        $fh = str_ends_with($file, '.gz') ? @gzopen($file, 'rb') : @fopen($file, 'rb');
        if (!$fh) {
            throw new \RuntimeException('Dosya açılamadı.');
        }
        $read = str_ends_with($file, '.gz') ? fn() => gzgets($fh) : fn() => fgets($fh);
        $db = $this->app->db();
        $old = (int) setting('analytics.geo_batch', '0');
        $batch = $old + 1;
        $db->delete('geo_ip', ['batch' => $batch]);   // yarım kalmış önceki deneme
        $rows = [];
        $n = 0;
        $flush = function () use (&$rows, $db) {
            if (!$rows) {
                return;
            }
            $place = implode(', ', array_fill(0, count($rows), '(?, ?, ?, ?, ?, ?)'));
            $db->query('INSERT INTO geo_ip (batch, ip_from, ip_to, country, region, city) VALUES ' . $place, array_merge(...$rows));
            $rows = [];
        };
        $db->pdo()->beginTransaction();
        try {
            while (($line = $read()) !== false) {
                // biçim: ip_baslangic,ip_bitis,kita,ulke,il,ilce,enlem,boylam  (ülke ikinci sütunda olabilir: eski biçim)
                if (!str_contains($line, ',TR,') && !str_contains($line, '"TR"')) {
                    continue;
                }
                $c = str_getcsv(trim($line), ',', '"', '');
                $off = ($c[3] ?? '') === 'TR' ? 3 : 2;
                if (($c[$off] ?? '') !== 'TR') {
                    continue;
                }
                $from = self::hex((string) $c[0]);
                $to = self::hex((string) $c[1]);
                if ($from === null || $to === null) {
                    continue;
                }
                $rows[] = [$batch, $from, $to, 'TR', Classifier::province((string) ($c[$off + 1] ?? '')), mb_substr((string) ($c[$off + 2] ?? ''), 0, 80)];
                $n++;
                if (count($rows) >= 300) {
                    $flush();
                }
            }
            $flush();
            $db->pdo()->commit();
        } catch (\Throwable $e) {
            $db->pdo()->rollBack();
            throw $e;
        } finally {
            str_ends_with($file, '.gz') ? gzclose($fh) : fclose($fh);
        }
        if ($n === 0) {
            throw new \RuntimeException('Dosyada Türkiye satırı bulunamadı.');
        }
        $this->app->settings()->set('analytics.geo_batch', (string) $batch);
        $this->app->settings()->set('analytics.geo_updated', date('Y-m-d H:i'));
        if ($old > 0) {
            $db->delete('geo_ip', ['batch' => $old]);
        }
        return $n;
    }
}
