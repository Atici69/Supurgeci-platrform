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

    public function __construct(private Database $db, private string $root, private string $baseUrl)
    {
    }

    /**
     * $_FILES öğesinden kaydeder.
     * @param array<string, mixed> $file
     * @return array<string, mixed> media satırı
     */
    public function storeUpload(array $file, int $userId = 0, string $alt = ''): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name']) && PHP_SAPI !== 'cli') {
            throw new MediaException('Dosya yüklenemedi (kod ' . ($file['error'] ?? '?') . ').');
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
        $tmp = tempnam(sys_get_temp_dir(), 'spimg');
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
