<?php
declare(strict_types=1);

namespace Sp\Modules\Media;

/**
 * Ürün görsellerine filigran. Orijinal dosyaya ve normal küçük sürümlere dokunulmaz;
 * filigranlı kopya ayrı bir dosya olarak üretilir (ör. 2026/12/abc-large-wm3f9a1c.webp).
 * Google Merchant feed'i ve pazaryerleri filigransız sürümü kullanır, çünkü Google ve çoğu pazaryeri
 * ürün görselinde logo ya da filigran kabul etmez.
 * Ayar değişince dosya adındaki kısa özet değişir, yeni kopyalar kendiliğinden üretilir.
 */
final class Watermark
{
    public const POSITIONS = ['diagonal' => 'Çapraz (sol üstten sağ alta)', 'bottom-center' => 'Altta ortada', 'bottom-right' => 'Sağ altta', 'bottom-left' => 'Sol altta', 'center' => 'Ortada'];
    public const DEFAULTS = ['enabled' => 0, 'image' => '', 'position' => 'diagonal', 'width_percent' => 26, 'opacity' => 22, 'margin_percent' => 4, 'sizes' => ['medium', 'large']];

    /** @param array<string, mixed> $cfg */
    public function __construct(private array $cfg, private string $defaultImage)
    {
        $this->cfg = $cfg + self::DEFAULTS;
        $this->cfg['width_percent'] = max(5, min(80, (int) $this->cfg['width_percent']));
        $this->cfg['opacity'] = max(5, min(100, (int) $this->cfg['opacity']));
        $this->cfg['margin_percent'] = max(0, min(20, (int) $this->cfg['margin_percent']));
        if (!isset(self::POSITIONS[$this->cfg['position']])) {
            $this->cfg['position'] = 'diagonal';
        }
    }

    /** @return array<string, mixed> */
    public function config(): array
    {
        return $this->cfg;
    }

    public function active(string $size): bool
    {
        return !empty($this->cfg['enabled']) && in_array($size, (array) $this->cfg['sizes'], true) && $this->imagePath() !== '' && function_exists('imagewebp');
    }

    /** Filigran olarak basılacak PNG (panelden yüklenen ya da temanın varsayılanı). */
    public function imagePath(): string
    {
        $p = (string) $this->cfg['image'];
        if ($p !== '' && is_file($p)) {
            return $p;
        }
        return is_file($this->defaultImage) ? $this->defaultImage : '';
    }

    /** Ayarların kısa özeti: ayar ya da filigran görseli değişince yeni dosya adı üretilir. */
    public function signature(): string
    {
        $img = $this->imagePath();
        return substr(sha1(json_encode([$this->cfg['position'], $this->cfg['width_percent'], $this->cfg['opacity'], $this->cfg['margin_percent'], $img, $img ? filesize($img) : 0]) ?: ''), 0, 6);
    }

    /** Kaynak görsele filigran basıp WebP olarak kaydeder. */
    public function apply(string $src, string $dest): bool
    {
        $img = @imagecreatefromstring((string) @file_get_contents($src));
        $mark = @imagecreatefrompng($this->imagePath());
        if (!$img || !$mark) {
            return false;
        }
        imagealphablending($img, true);
        imagesavealpha($img, true);
        $w = imagesx($img);
        $h = imagesy($img);
        $mw = imagesx($mark);
        $mh = imagesy($mark);
        $diagonal = $this->cfg['position'] === 'diagonal';
        if ($diagonal) {
            // çapraz: logo köşegenin yaklaşık %85'i uzunluğunda, sol üstten sağ alta
            $tw = (int) round(sqrt($w * $w + $h * $h) * 0.92);
            $th = max(1, (int) round($mh * $tw / $mw));
        } else {
            $tw = max(40, (int) round($w * $this->cfg['width_percent'] / 100));
            $th = max(1, (int) round($mh * $tw / $mw));
            if ($th > $h * 0.4) {                              // çok yüksek logolar görseli kapatmasın
                $th = (int) round($h * 0.4);
                $tw = (int) round($mw * $th / $mh);
            }
        }
        // ölçekle ve saydamlığı uygula (PNG'nin kendi saydamlığı korunur)
        $scaled = imagecreatetruecolor($tw, $th);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagefill($scaled, 0, 0, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
        imagecopyresampled($scaled, $mark, 0, 0, 0, 0, $tw, $th, $mw, $mh);
        $k = $this->cfg['opacity'] / 100;
        for ($x = 0; $x < $tw; $x++) {
            for ($y = 0; $y < $th; $y++) {
                $c = imagecolorat($scaled, $x, $y);
                $a = ($c >> 24) & 0x7F;
                if ($a === 127) {
                    continue;
                }
                $na = (int) round(127 - (127 - $a) * $k);
                imagesetpixel($scaled, $x, $y, ($na << 24) | ($c & 0xFFFFFF));
            }
        }
        if ($diagonal) {
            // saat yönünde köşegen açısı kadar döndür (imagerotate saat yönünün tersine döndürür)
            $rot = imagerotate($scaled, -rad2deg(atan2($h, $w)), imagecolorallocatealpha($scaled, 0, 0, 0, 127));
            if ($rot) {
                imagealphablending($rot, false);
                imagesavealpha($rot, true);
                imagedestroy($scaled);
                $scaled = $rot;
                $tw = imagesx($scaled);
                $th = imagesy($scaled);
            }
        }
        $m = (int) round(min($w, $h) * $this->cfg['margin_percent'] / 100);
        [$x, $y] = match ($this->cfg['position']) {
            'bottom-right' => [$w - $tw - $m, $h - $th - $m],
            'bottom-left' => [$m, $h - $th - $m],
            'center', 'diagonal' => [intdiv($w - $tw, 2), intdiv($h - $th, 2)],
            default => [intdiv($w - $tw, 2), $h - $th - $m],
        };
        // açık renkli ince bir hale: koyu ürünlerde de filigran seçilsin
        $halo = imagecreatetruecolor($tw, $th);
        imagealphablending($halo, false);
        imagesavealpha($halo, true);
        for ($x2 = 0; $x2 < $tw; $x2++) {
            for ($y2 = 0; $y2 < $th; $y2++) {
                $a = (imagecolorat($scaled, $x2, $y2) >> 24) & 0x7F;
                imagesetpixel($halo, $x2, $y2, ($a << 24) | 0xFFFFFF);
            }
        }
        // döndürülen logo görselden büyükse taşan kısım kırpılır
        $sx = max(0, -$x);
        $sy = max(0, -$y);
        $cw = min($tw - $sx, $w);
        $ch = min($th - $sy, $h);
        $d = max(1, (int) round(min($w, $h) / 400));
        foreach ([[-$d, 0], [$d, 0], [0, -$d], [0, $d]] as [$ox, $oy]) {
            imagecopy($img, $halo, max(0, $x) + $ox, max(0, $y) + $oy, $sx, $sy, $cw, $ch);
        }
        imagecopy($img, $scaled, max(0, $x), max(0, $y), $sx, $sy, $cw, $ch);
        imagedestroy($halo);
        $ok = imagewebp($img, $dest, 84);
        imagedestroy($img);
        imagedestroy($mark);
        imagedestroy($scaled);
        return $ok;
    }
}
