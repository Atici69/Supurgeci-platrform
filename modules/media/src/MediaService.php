<?php
declare(strict_types=1);

namespace Sp\Modules\Media;

use Sp\Core\Api\Webhooks;
use Sp\Core\Database\Database;

/**
 * Görsel saklama. Yüklenen her dosya:
 *  - uzantıya değil içeriğe göre doğrulanır (finfo + getimagesize),
 *  - GD ile yeniden kodlanır (EXIF/gizli içerik atılır, çok dilli dosya saldırısı biter),
 *  - storage/uploads/YYYY/MM/<özet>.<uzantı> olarak saklanır,
 *  - küçük boyutları (thumb/medium/large) WebP olarak üretilir.
 * Aynı içerik ikinci kez gelirse mevcut kayıt döner.
 */
final class MediaService
{
    public const SIZES = ['thumb' => 320, 'medium' => 800, 'large' => 1600];
    private const MAX_BYTES = 12 * 1024 * 1024;
    private const MAX_PIXELS = 40_000_000;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    private ?Watermark $watermark = null;
    private int $wmBudget = 24;          // bir istekte en fazla bu kadar filigranlı kopya üretilir; kalanlar sonraki isteklerde

    public function __construct(private Database $db, private string $root, private string $baseUrl)
    {
    }

    /** Göreli medya yolunun diskteki tam yolu. */
    public function absPath(string $rel): string
    {
        return $this->root . '/' . ltrim($rel, '/');
    }

    public function setWatermark(?Watermark $w): void
    {
        $this->watermark = $w;
    }

    public function watermark(): ?Watermark
    {
        return $this->watermark;
    }

    /**
     * Ürün görseli adresi: filigran açıksa filigranlı kopya (yoksa üretir), kapalıysa normal küçük sürüm.
     * Feed'ler ve pazaryerleri bunu değil url()'i kullanır, böylece oraya filigransız görsel gider.
     */
    public function productUrl(?string $path, string $size = 'medium'): string
    {
        if (!$path || preg_match('~^https?://~', $path) || !$this->watermark || !$this->watermark->active($size)) {
            return $this->url($path, $size);
        }
        $variant = $this->variantPath($path, $size);
        $wm = (string) preg_replace('/\.webp$/', '', $variant) . '-wm' . $this->watermark->signature() . '.webp';
        if (!is_file($this->root . '/' . $wm)) {
            $src = is_file($this->root . '/' . $variant) ? $this->root . '/' . $variant : $this->root . '/' . $path;
            if ($this->wmBudget <= 0 || !is_file($src) || str_ends_with($path, '.gif') || !$this->watermark->apply($src, $this->root . '/' . $wm)) {
                return $this->url($path, $size);
            }
            $this->wmBudget--;
        }
        return $this->baseUrl . '/' . $wm;
    }

    /** Eski ayarla üretilmiş filigranlı kopyaları siler (ayar değişince). @return int silinen dosya */
    public function purgeWatermarks(int $limit = 5000): int
    {
        $keep = $this->watermark ? '-wm' . $this->watermark->signature() . '.webp' : '';
        $n = 0;
        foreach ($this->db->all('SELECT path FROM media ORDER BY id DESC LIMIT ' . max(1, $limit)) as $m) {
            $base = (string) preg_replace('/\.[a-z0-9]+$/i', '', (string) $m['path']);
            foreach (glob($this->root . '/' . $base . '-*-wm*.webp') ?: [] as $f) {
                if ($keep === '' || !str_ends_with($f, $keep) || empty($this->watermark?->config()['enabled'])) {
                    @unlink($f);
                    $n++;
                }
            }
        }
        return $n;
    }

    /**
     * $_FILES öğesinden kaydeder.
     * @param array<string, mixed> $file
     * @return array<string, mixed> media satırı
     */
    public function storeUpload(array $file, int $userId = 0, string $alt = ''): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name']) && PHP_SAPI !== 'cli') {
            $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            throw new MediaException(match ($code) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Dosya sunucunun yükleme sınırından büyük. Daha küçük bir görsel yükleyin.',
                UPLOAD_ERR_PARTIAL => 'Dosya yarım yüklendi, tekrar deneyin.',
                UPLOAD_ERR_NO_FILE => 'Dosya seçilmedi.',
                default => 'Dosya yüklenemedi (kod ' . $code . ').',
            });
        }
        return $this->storeFile((string) $file['tmp_name'], (string) ($file['name'] ?? 'gorsel'), $userId, $alt);
    }

    /** Uzak adresten indirir (SSRF korumalı, boyut sınırlı). @return array<string, mixed> */
    public function storeFromUrl(string $url, string $alt = '', int $userId = 0): array
    {
        $existing = $this->db->first('SELECT * FROM media WHERE source_url = ?', [$url]);
        if ($existing && is_file($this->root . '/' . $existing['path'])) {
            return $existing;
        }
        if (!Webhooks::safeUrl($url)) {
            throw new MediaException('Görsel adresi güvenli değil: ' . $url);
        }
        if (!function_exists('curl_init')) {
            throw new MediaException('Sunucuda cURL kapalı; görsel indirilemedi.');
        }
        $tmp = \Sp\Core\Support\Env::tmpFile('spimg');
        $fh = fopen((string) $tmp, 'wb');
        $received = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Supurgeci-Media/1.0',
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use ($fh, &$received) {
                $received += strlen($chunk);
                if ($received > self::MAX_BYTES) {
                    return 0;   // sınırı aşınca indirmeyi kes
                }
                return fwrite($fh, $chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirect = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        fclose($fh);
        try {
            if ($redirect !== '' && in_array($code, [301, 302, 303, 307, 308], true)) {
                @unlink((string) $tmp);
                // Yönlendirme hedefi de doğrulanır (tek adım)
                if (!Webhooks::safeUrl($redirect) || $redirect === $url) {
                    throw new MediaException('Güvensiz yönlendirme: ' . $redirect);
                }
                return $this->storeFromUrl($redirect, $alt, $userId);
            }
            if (!$ok || $code !== 200) {
                throw new MediaException("Görsel indirilemedi (HTTP $code): $url");
            }
            $name = basename((string) parse_url($url, PHP_URL_PATH)) ?: 'gorsel';
            $row = $this->storeFile((string) $tmp, $name, $userId, $alt);
            if ($row['source_url'] === '') {
                $this->db->update('media', ['source_url' => mb_substr($url, 0, 1000)], ['id' => $row['id']]);
                $row['source_url'] = $url;
            }
            return $row;
        } finally {
            @unlink((string) $tmp);
        }
    }

    /** @return array<string, mixed> */
    public function storeFile(string $tmpPath, string $originalName, int $userId = 0, string $alt = ''): array
    {
        $size = (int) @filesize($tmpPath);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new MediaException('Görsel boş veya 12 MB sınırını aşıyor.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
        $info = @getimagesize($tmpPath);
        if (!isset(self::TYPES[$mime]) || !$info || $info[0] < 1 || $info[1] < 1) {
            throw new MediaException('Desteklenmeyen dosya türü. JPG, PNG, WebP veya GIF yükleyin.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new MediaException('Görsel çözünürlüğü çok yüksek.');
        }
        $checksum = hash_file('sha256', $tmpPath);
        if ($dup = $this->db->first('SELECT * FROM media WHERE checksum = ?', [$checksum])) {
            if (is_file($this->root . '/' . $dup['path'])) {
                return $dup;
            }
        }
        $ext = self::TYPES[$mime];
        $rel = date('Y/m') . '/' . substr($checksum, 0, 20) . '.' . $ext;
        $abs = $this->root . '/' . $rel;
        if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0775, true) && !is_dir(dirname($abs))) {
            throw new MediaException('Yükleme klasörü oluşturulamadı.');
        }
        [$w, $h] = $this->reencode($tmpPath, $abs, $mime, $info);
        $this->variants($abs, $rel);
        $id = $this->db->insert('media', [
            'path' => $rel, 'original_name' => mb_substr($originalName, 0, 255), 'mime' => $mime, 'size' => (int) filesize($abs),
            'width' => $w, 'height' => $h, 'alt' => mb_substr($alt, 0, 255), 'checksum' => $checksum, 'source_url' => '',
            'user_id' => $userId, 'created_at' => $this->db->now(), 'updated_at' => $this->db->now(),
        ]);
        return (array) $this->db->first('SELECT * FROM media WHERE id = ?', [$id]);
    }

    /** Yatay kampanya görselinden telefon için kare sürüm (görsel kırpılmaz). Kayıtlı medya satırı ya da hata durumunda null. */
    public function mobileBanner(int $mediaId, int $userId = 0): ?array
    {
        $m = $this->db->first('SELECT * FROM media WHERE id = ?', [$mediaId]);
        if (!$m || !is_file($this->root . '/' . $m['path'])) {
            return null;
        }
        // geçici dosya yükleme klasöründe: paylaşımlı sunucularda /tmp'ye erişim kapalı olabilir (open_basedir)
        $tmp = \Sp\Core\Support\Env::tmpFile('mobil', 'jpg');
        try {
            if (!MobileBanner::make($this->root . '/' . $m['path'], $tmp)) {
                return null;
            }
            return $this->storeFile($tmp, 'mobil-' . pathinfo((string) $m['original_name'], PATHINFO_FILENAME) . '.jpg', $userId, (string) $m['alt']);
        } catch (\Throwable $e) {
            error_log('Süpürgeci mobil görsel: ' . $e->getMessage());
            return null;
        } finally {
            @unlink($tmp);
        }
    }

    /** Görsel adresi; boyut verilirse WebP küçük sürüm (yoksa orijinal). */
    public function url(?string $path, string $size = ''): string
    {
        if (!$path) {
            return '';
        }
        if (preg_match('~^https?://~', $path)) {
            return $path;
        }
        if ($size !== '' && isset(self::SIZES[$size])) {
            $v = $this->variantPath($path, $size);
            if (is_file($this->root . '/' . $v)) {
                return $this->baseUrl . '/' . $v;
            }
        }
        return $this->baseUrl . '/' . $path;
    }

    public function delete(int $id): void
    {
        $m = $this->db->first('SELECT * FROM media WHERE id = ?', [$id]);
        if (!$m) {
            return;
        }
        @unlink($this->root . '/' . $m['path']);
        foreach (array_keys(self::SIZES) as $s) {
            @unlink($this->root . '/' . $this->variantPath((string) $m['path'], $s));
        }
        foreach (glob($this->root . '/' . preg_replace('/\.[a-z0-9]+$/i', '', (string) $m['path']) . '-*-wm*.webp') ?: [] as $f) {
            @unlink($f);
        }
        $this->db->delete('media', ['id' => $id]);
    }

    public function variantPath(string $path, string $size): string
    {
        return (string) preg_replace('/\.[a-z0-9]+$/i', '', $path) . '-' . $size . '.webp';
    }

    /** @param array<int|string, mixed> $info @return array{0: int, 1: int} */
    private function reencode(string $src, string $dest, string $mime, array $info): array
    {
        if (!function_exists('imagecreatefromstring')) {
            if (!copy($src, $dest)) {
                throw new MediaException('Görsel kaydedilemedi.');
            }
            return [(int) $info[0], (int) $info[1]];
        }
        if ($mime === 'image/gif') {
            copy($src, $dest);   // animasyon korunur; içerik getimagesize ile doğrulandı
            return [(int) $info[0], (int) $info[1]];
        }
        $img = @imagecreatefromstring((string) file_get_contents($src));
        if (!$img) {
            throw new MediaException('Görsel okunamadı (bozuk dosya).');
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $img = $this->autoRotate($img, $src);
        }
        $ok = match ($mime) {
            'image/png' => (function () use ($img, $dest) { imagesavealpha($img, true); return imagepng($img, $dest, 7); })(),
            'image/webp' => (function () use ($img, $dest) { imagesavealpha($img, true); return imagewebp($img, $dest, 88); })(),
            default => imagejpeg($img, $dest, 88),
        };
        $w = imagesx($img);
        $h = imagesy($img);
        imagedestroy($img);
        if (!$ok) {
            throw new MediaException('Görsel kaydedilemedi.');
        }
        return [$w, $h];
    }

    private function autoRotate(\GdImage $img, string $src): \GdImage
    {
        $exif = @exif_read_data($src);
        $deg = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
        if ($deg) {
            $rot = imagerotate($img, $deg, 0);
            if ($rot) {
                imagedestroy($img);
                return $rot;
            }
        }
        return $img;
    }

    private function variants(string $abs, string $rel): void
    {
        if (!function_exists('imagewebp') || str_ends_with($abs, '.gif')) {
            return;
        }
        $img = @imagecreatefromstring((string) file_get_contents($abs));
        if (!$img) {
            return;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        foreach (self::SIZES as $name => $max) {
            $scale = min(1, $max / max($w, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagewebp($dst, $this->root . '/' . $this->variantPath($rel, $name), 82);
            imagedestroy($dst);
        }
        imagedestroy($img);
    }
}
