<?php
declare(strict_types=1);

namespace Sp\Modules\Media;

/**
 * Yatay kampanya görselinden telefon için 4:3 sürüm üretir.
 * Görsel hiç kırpılmaz (üzerindeki yazı kesilmesin): tamamı ortaya sığdırılır,
 * kalan alan aynı görselin yumuşak bulanık ve hafif açılmış hâliyle doldurulur.
 */
final class MobileBanner
{
    public const W = 1080;
    public const H = 810;   // 4:3; telefonda daha az boş alan

    public static function make(string $src, string $out, int $w = self::W, int $h = self::H): bool
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg') || !is_file($src)) {
            return false;
        }
        $info = @getimagesize($src);
        // çok büyük görselde bellek sınırına takılmasın (yaklaşık 5 bayt/piksel, iki kopya)
        if (!$info || $info[0] * $info[1] > 12_000_000) {
            return false;
        }
        $img = @imagecreatefromstring((string) file_get_contents($src));
        if (!$img) {
            return false;
        }
        $sw = imagesx($img);
        $sh = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);

        // arka plan: görseli alanı kaplayacak kadar büyütüp çok küçültüp geri büyüt (ucuz ve yumuşak bulanıklık)
        $scale = max($w / $sw, $h / $sh);
        $cw = (int) ceil($w / $scale);
        $ch = (int) ceil($h / $scale);
        $cx = (int) max(0, ($sw - $cw) / 2);
        $cy = (int) max(0, ($sh - $ch) / 2);
        // küçültüp adım adım büyüterek yumuşak bulanıklık (kare kare görünmesin)
        $n = 32;
        $small = imagecreatetruecolor($n, $n);
        imagecopyresampled($small, $img, 0, 0, $cx, $cy, $n, $n, min($cw, $sw), min($ch, $sh));
        while ($n < $w) {
            $m = min($w, $n * 2);
            $mh = (int) round($m * $h / $w);
            $next = imagecreatetruecolor($m, $mh);
            imagecopyresampled($next, $small, 0, 0, 0, 0, $m, $mh, imagesx($small), imagesy($small));
            imagefilter($next, IMG_FILTER_GAUSSIAN_BLUR);
            imagefilter($next, IMG_FILTER_GAUSSIAN_BLUR);
            imagedestroy($small);
            $small = $next;
            $n = $m;
        }
        imagecopy($canvas, $small, 0, 0, 0, 0, $w, $h);
        imagedestroy($small);
        // hafif beyaz örtü: ön plandaki görsel öne çıksın
        imagealphablending($canvas, true);
        imagefilledrectangle($canvas, 0, 0, $w, $h, imagecolorallocatealpha($canvas, 255, 255, 255, 100));

        // ön plan: görselin tamamı, sığdırılmış ve ortada
        $fs = min($w / $sw, $h / $sh);
        $fw = (int) round($sw * $fs);
        $fh = (int) round($sh * $fs);
        $fx = (int) (($w - $fw) / 2);
        $fy = (int) (($h - $fh) / 2);
        // yumuşak gölge: düşük çözünürlükte çizilip bulanıklaştırılır
        $q = 8;
        $sh2 = imagecreatetruecolor(intdiv($w, $q), intdiv($h, $q));
        imagealphablending($sh2, false);
        imagefill($sh2, 0, 0, imagecolorallocatealpha($sh2, 0, 0, 0, 127));
        imagefilledrectangle($sh2, intdiv($fx, $q), intdiv($fy + 12, $q), intdiv($fx + $fw, $q), intdiv($fy + $fh + 12, $q), imagecolorallocatealpha($sh2, 11, 31, 58, 90));
        for ($i = 0; $i < 4; $i++) {
            imagefilter($sh2, IMG_FILTER_GAUSSIAN_BLUR);
        }
        imagesavealpha($sh2, true);
        imagecopyresampled($canvas, $sh2, 0, 0, 0, 0, $w, $h, imagesx($sh2), imagesy($sh2));
        imagedestroy($sh2);
        imagecopyresampled($canvas, $img, $fx, $fy, 0, 0, $fw, $fh, $sw, $sh);
        imagedestroy($img);
        $ok = imagejpeg($canvas, $out, 88);
        imagedestroy($canvas);
        return $ok;
    }
}
