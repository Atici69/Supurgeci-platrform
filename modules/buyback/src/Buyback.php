<?php
declare(strict_types=1);

namespace Sp\Modules\Buyback;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Robotunu sat: ikinci el robot alım teklifi.
 *
 * Tahmini teklif aralığı: üst sınır = sıfır fiyatı × durumun oranı (Yakup: iyi %40, orta %35, kötü %30),
 * alt sınır = üst sınırdan aralık payı kadar puan aşağısı (varsayılan 5). Hızlı formdaki 8 eksiklik kutucuğunun
 * her biri 2 puan düşürür; yaş indirimi varsayılan olarak kapalıdır. Örnek: sıfırı 35.000 TL, iyi durumda → 12.250 - 14.000 TL.
 * Gösterilen bütün fiyatlar tahminidir ve bağlayıcı değildir; net teklif ürün teslim alınıp incelendikten sonra verilir.
 */
final class Buyback
{
    public const STATUSES = [
        'new' => 'Talep alındı', 'offered' => 'Teklif verildi', 'accepted' => 'Müşteri kabul etti', 'received' => 'Ürün teslim alındı',
        'inspected' => 'İncelendi, net teklif verildi', 'paid' => 'Ödeme yapıldı', 'rejected' => 'Alınmadı', 'cancelled' => 'İptal edildi',
    ];

    /** Varsayılan fiyat politikası. Oranlar sıfır fiyatının yüzdesidir. */
    public const DEFAULT_POLICY = [
        'conditions' => [
            'good' => ['label' => 'İyi', 'desc' => 'Normal kullanım izleri var, her şey sorunsuz çalışıyor', 'percent' => 40],
            'fair' => ['label' => 'Orta', 'desc' => 'Belirgin çizikler var ya da batarya süresi kısalmış, çalışıyor', 'percent' => 35],
            'poor' => ['label' => 'Kötü', 'desc' => 'Arızası ya da eksik parçası var, kısmen çalışıyor', 'percent' => 30],
        ],
        // quick: hızlı formda küçük kutucuk olarak sorulur. Yakup 2026-12-21: her eksiklik 2 puan düşürür.
        'options' => [
            'no_box' => ['label' => 'Kutusu yok', 'points' => -2, 'quick' => true],
            'no_invoice' => ['label' => 'Faturası yok', 'points' => -2, 'quick' => true],
            'battery_weak' => ['label' => 'Batarya çabuk bitiyor', 'points' => -2, 'quick' => true],
            'water_tank' => ['label' => 'Su haznesi kırık ya da yok', 'points' => -2, 'quick' => true],
            'dust_bin' => ['label' => 'Toz haznesi kırık ya da yok', 'points' => -2, 'quick' => true],
            'no_station' => ['label' => 'Şarj istasyonu yok', 'points' => -2, 'quick' => true],
            'damaged' => ['label' => 'Kasada kırık ya da deforme var', 'points' => -2, 'quick' => true],
            'parts_faulty' => ['label' => 'Fırça, tekerlek ya da sensör arızalı', 'points' => -2, 'quick' => true],
            // eski taleplerde görünen seçenekler (formda sorulmaz)
            'box' => ['label' => 'Kutusu var', 'points' => 0, 'quick' => false],
            'invoice' => ['label' => 'Faturası var', 'points' => 0, 'quick' => false],
            'warranty' => ['label' => 'Garantisi devam ediyor', 'points' => 0, 'quick' => false],
            'accessories' => ['label' => 'Şarj istasyonu ve aksesuarları tam', 'points' => 0, 'quick' => false],
        ],
        'range_percent' => 5,          // aralık payı: alt sınır, üst sınırın bu kadar puan altı
        'age_free_years' => 3,         // bu yaşa kadar yaş indirimi yok
        'age_points_per_year' => 0,    // sonraki her yıl için düşülen puan (0: yaş indirimi yok)
        'min_percent' => 8,            // teklif sıfır fiyatının bu oranının altına inmez
        'max_percent' => 45,           // ve bu oranı geçmez
        'round_to' => 250,             // TL
    ];

    /** Eski talepler için durum adları (artık formda yok). */
    public const LEGACY_CONDITIONS = ['very_good' => 'Çok iyi'];

    /** Durum kodunun adı (eski talepler dahil). */
    public function conditionLabel(string $code): string
    {
        return (string) ($this->policy()['conditions'][$code]['label'] ?? self::LEGACY_CONDITIONS[$code] ?? $code);
    }

    /** Müşterinin yükleyebileceği dosya türleri (içerik türüne göre denetlenir, uzantıya göre değil). */
    public const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'jpg', 'image/webp' => 'jpg', 'image/heic' => 'heic', 'image/heif' => 'heic'];
    public const VIDEO_TYPES = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm'];

    public const DEFAULT_LIMITS = ['max_photos' => 6, 'photo_mb' => 10, 'max_videos' => 1, 'video_mb' => 50, 'photo_px' => 1600];

    public function __construct(private App $app)
    {
    }

    /** Yükleme sınırları (panelden ayarlanır). @return array{max_photos: int, photo_mb: int, max_videos: int, video_mb: int, photo_px: int} */
    public function limits(): array
    {
        $saved = json_decode(setting('buyback.limits', ''), true);
        $l = self::DEFAULT_LIMITS;
        foreach ($l as $k => $v) {
            if (is_array($saved) && isset($saved[$k]) && is_numeric($saved[$k])) {
                $l[$k] = (int) $saved[$k];
            }
        }
        $l['max_photos'] = max(0, min(12, $l['max_photos']));
        $l['max_videos'] = max(0, min(3, $l['max_videos']));
        $l['photo_mb'] = max(1, min(25, $l['photo_mb']));
        $l['video_mb'] = max(1, min(200, $l['video_mb']));
        $l['photo_px'] = max(800, min(3000, $l['photo_px']));
        return $l;
    }

    /**
     * Formdan gelen dosyaları denetler (kaydetmez). PHP'nin dizi biçimli $_FILES yapısını düzleştirir.
     * @param array<string, mixed> $files
     * @return array{error: string|null, photos: list<array<string, mixed>>, videos: list<array<string, mixed>>}
     */
    public function checkFiles(array $files): array
    {
        $l = $this->limits();
        $out = ['error' => null, 'photos' => [], 'videos' => []];
        foreach (['photos' => 'photo', 'videos' => 'video'] as $field => $kind) {
            foreach (self::flatten($files[$field] ?? null) as $f) {
                $err = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $mb = $kind === 'photo' ? $l['photo_mb'] : $l['video_mb'];
                if (in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $f['size'] > $mb * 1024 * 1024) {
                    return ['error' => ($kind === 'photo' ? 'Her fotoğraf' : 'Video') . " en fazla $mb MB olabilir.", 'photos' => [], 'videos' => []];
                }
                if ($err !== UPLOAD_ERR_OK || (int) $f['size'] <= 0 || !is_file((string) $f['tmp_name'])) {
                    return ['error' => 'Bir dosya yüklenemedi, lütfen tekrar deneyin.', 'photos' => [], 'videos' => []];
                }
                $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']);
                $types = $kind === 'photo' ? self::PHOTO_TYPES : self::VIDEO_TYPES;
                if (!isset($types[$mime])) {
                    return ['error' => $kind === 'photo' ? 'Fotoğraflar JPG, PNG, WEBP ya da HEIC olabilir.' : 'Video MP4, MOV ya da WEBM olabilir.', 'photos' => [], 'videos' => []];
                }
                $out[$field][] = $f + ['mime' => $mime];
            }
        }
        if (count($out['photos']) > $l['max_photos']) {
            return ['error' => 'En fazla ' . $l['max_photos'] . ' fotoğraf yükleyebilirsiniz.', 'photos' => [], 'videos' => []];
        }
        if (count($out['videos']) > $l['max_videos']) {
            return ['error' => $l['max_videos'] ? 'En fazla ' . $l['max_videos'] . ' video yükleyebilirsiniz.' : 'Video yüklenemiyor.', 'photos' => [], 'videos' => []];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function flatten(mixed $f): array
    {
        if (!is_array($f) || !isset($f['name'])) {
            return [];
        }
        if (!is_array($f['name'])) {
            return [$f];
        }
        $list = [];
        foreach (array_keys($f['name']) as $i) {
            $list[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $f['size'][$i] ?? 0];
        }
        return $list;
    }

    /** Denetlenmiş dosyaları kaydeder. Fotoğraflar küçültülüp JPEG olarak yeniden kodlanır (konum dahil EXIF bilgileri silinir). */
    private function storeFiles(int $requestId, array $checked): void
    {
        $db = $this->app->db();
        $l = $this->limits();
        $dir = $this->privateDir() . '/robotunu-sat/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dosya klasörü oluşturulamadı.');
        }
        foreach (['photos' => 'photo', 'videos' => 'video'] as $field => $kind) {
            foreach ($checked[$field] as $f) {
                $tmp = (string) $f['tmp_name'];
                $ext = ($kind === 'photo' ? self::PHOTO_TYPES : self::VIDEO_TYPES)[$f['mime']];
                $name = bin2hex(random_bytes(16)) . '.' . $ext;
                $dest = $dir . '/' . $name;
                if ($kind === 'photo' && $ext === 'jpg') {
                    if (!$this->resizePhoto($tmp, $dest, (string) $f['mime'], $l['photo_px'])) {
                        continue;
                    }
                } elseif (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest))) {
                    continue;
                }
                $db->insert('bb_files', ['request_id' => $requestId, 'kind' => $kind, 'path' => 'robotunu-sat/' . date('Y/m') . '/' . $name, 'size' => (int) filesize($dest),
                    'original_name' => mb_substr(basename((string) $f['name']), 0, 190), 'created_at' => $db->now()]);
            }
        }
    }

    private function resizePhoto(string $src, string $dest, string $mime, int $maxPx): bool
    {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($src),
            'image/png' => @imagecreatefrompng($src),
            'image/webp' => @imagecreatefromwebp($src),
            default => false,
        };
        if (!$img) {
            return false;
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $o = (int) ((@exif_read_data($src)['Orientation'] ?? 1));
            $img = match ($o) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img } ?: $img;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $maxPx / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = imagejpeg($out, $dest, 82);
        imagedestroy($img);
        imagedestroy($out);
        return $ok;
    }

    public function privateDir(): string
    {
        return (string) ($this->app->config->get('paths.private') ?: $this->app->path('storage/private'));
    }

    /** @return list<array<string, mixed>> */
    public function files(int $requestId): array
    {
        return $this->app->db()->all('SELECT * FROM bb_files WHERE request_id = ? ORDER BY kind DESC, id', [$requestId]);
    }

    /** Panelden indirme için dosyanın tam yolu. */
    public function filePath(int $fileId): ?array
    {
        $f = $this->app->db()->first('SELECT * FROM bb_files WHERE id = ?', [$fileId]);
        if (!$f || !preg_match('~^robotunu-sat/\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|heic|mp4|mov|webm)$~', (string) $f['path'])) {
            return null;
        }
        $p = $this->privateDir() . '/' . $f['path'];
        return is_file($p) ? $f + ['abs' => $p] : null;
    }

    /** @return array<string, mixed> */
    public function policy(): array
    {
        $saved = json_decode(setting('buyback.policy', ''), true);
        $p = self::DEFAULT_POLICY;
        if (is_array($saved)) {
            foreach (['range_percent', 'age_free_years', 'age_points_per_year', 'min_percent', 'max_percent', 'round_to'] as $k) {
                if (isset($saved[$k]) && is_numeric($saved[$k])) {
                    $p[$k] = (float) $saved[$k];
                }
            }
            foreach (['conditions' => 'percent', 'options' => 'points'] as $group => $field) {
                foreach ($p[$group] as $code => $def) {
                    if (isset($saved[$group][$code][$field]) && is_numeric($saved[$group][$code][$field])) {
                        $p[$group][$code][$field] = (float) $saved[$group][$code][$field];
                    }
                }
            }
        }
        return $p;
    }

    /**
     * Tahmini teklif aralığı. Sıfır fiyatı bilinmiyorsa null döner (talep yine alınır, teklif elle verilir).
     * @param list<string> $options
     * @return array{min: float, max: float, mid: float, percent: float}|null
     */
    public function estimate(float $newPrice, string $condition, array $options, int $releaseYear = 0): ?array
    {
        $p = $this->policy();
        if ($newPrice <= 0 || !isset($p['conditions'][$condition])) {
            return null;
        }
        $percent = (float) $p['conditions'][$condition]['percent'];
        foreach (array_unique($options) as $o) {
            $percent += (float) ($p['options'][$o]['points'] ?? 0);
        }
        if ($releaseYear > 2000) {
            $age = (int) date('Y') - $releaseYear;
            $percent -= max(0, $age - (int) $p['age_free_years']) * (float) $p['age_points_per_year'];
        }
        $percent = max((float) $p['min_percent'], min((float) $p['max_percent'], $percent));
        $low = max(0.0, $percent - (float) $p['range_percent']);
        $step = max(1.0, (float) $p['round_to']);
        $round = fn(float $v) => round($v / $step) * $step;
        $max = $round($newPrice * $percent / 100);
        $min = min($max, $round($newPrice * $low / 100));
        return ['min' => $min, 'max' => $max, 'mid' => $round(($min + $max) / 2), 'percent' => round($percent, 1)];
    }

    /** @return list<array{id: int, name: string, models: list<array<string, mixed>>}> */
    public function catalog(): array
    {
        $db = $this->app->db();
        $brands = [];
        foreach ($db->all('SELECT id, name FROM bb_brands WHERE active = 1 ORDER BY sort, name') as $b) {
            $brands[(int) $b['id']] = ['id' => (int) $b['id'], 'name' => (string) $b['name'], 'models' => []];
        }
        foreach ($db->all('SELECT id, brand_id, name, new_price, release_year FROM bb_models WHERE active = 1 ORDER BY sort, name') as $m) {
            if (isset($brands[(int) $m['brand_id']])) {
                $brands[(int) $m['brand_id']]['models'][] = ['id' => (int) $m['id'], 'name' => (string) $m['name'], 'p' => (float) $m['new_price'], 'y' => (int) $m['release_year']];
            }
        }
        return array_values(array_filter($brands, fn($b) => $b['models']));
    }

    /**
     * Müşteri talebi.
     * @param array<string, mixed> $in
     * @return array{error: string|null, token: string}
     */
    public function submit(array $in, ?array $customer, string $ip, array $files = []): array
    {
        $db = $this->app->db();
        $p = $this->policy();
        $model = (int) ($in['model_id'] ?? 0) > 0 ? $db->first('SELECT m.*, b.name AS brand FROM bb_models m JOIN bb_brands b ON b.id = m.brand_id WHERE m.id = ? AND m.active = 1', [(int) $in['model_id']]) : null;
        $brandText = mb_substr(trim(strip_tags((string) ($in['brand_text'] ?? ''))), 0, 80);
        $modelText = mb_substr(trim(strip_tags((string) ($in['model_text'] ?? ''))), 0, 120);
        if (!$model && ($brandText === '' || $modelText === '')) {
            return ['error' => 'Robotunuzun markasını ve modelini seçin ya da yazın.', 'token' => ''];
        }
        $condition = (string) ($in['condition'] ?? '');
        if (!isset($p['conditions'][$condition])) {
            return ['error' => 'Robotunuzun durumunu seçin.', 'token' => ''];
        }
        $options = array_values(array_intersect(array_keys($p['options']), array_map('strval', (array) ($in['options'] ?? []))));
        $name = mb_substr(trim(strip_tags((string) ($in['name'] ?? ''))), 0, 120);
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $phone = mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($in['phone'] ?? '')) ?? '', 0, 30);
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen(preg_replace('/\D/', '', $phone) ?? '') < 10) {
            return ['error' => 'Adınızı, e-posta adresinizi ve telefonunuzu yazın.', 'token' => ''];
        }
        if (empty($in['accept_kvkk'])) {
            return ['error' => 'Talebinizi işleyebilmemiz için aydınlatma metnini okuduğunuzu onaylayın.', 'token' => ''];
        }
        $checked = $this->checkFiles($files);
        if ($checked['error'] !== null) {
            return ['error' => $checked['error'], 'token' => ''];
        }
        $est = $model ? $this->estimate((float) $model['new_price'], $condition, $options, (int) $model['release_year']) : null;
        $token = bin2hex(random_bytes(16));
        $id = $db->insert('bb_requests', [
            'token' => $token, 'model_id' => (int) ($model['id'] ?? 0), 'brand_text' => $model ? (string) $model['brand'] : $brandText, 'model_text' => $model ? (string) $model['name'] : $modelText,
            'condition_code' => $condition, 'options' => json_encode($options), 'note' => mb_substr(trim(strip_tags((string) ($in['note'] ?? ''))), 0, 1000),
            'new_price_at' => (float) ($model['new_price'] ?? 0), 'offer_min' => $est['min'] ?? 0, 'offer_max' => $est['max'] ?? 0, 'final_price' => 0, 'status' => 'new',
            'name' => $name, 'email' => $email, 'phone' => $phone, 'city' => mb_substr(trim(strip_tags((string) ($in['city'] ?? ''))), 0, 60), 'customer_id' => (int) ($customer['id'] ?? 0),
            'admin_note' => '', 'ip' => mb_substr($ip, 0, 45), 'created_at' => $db->now(), 'updated_at' => $db->now(),
        ]);
        try {
            $this->storeFiles($id, $checked);
        } catch (\Throwable $e) {
            $this->app->logger()->error('Robotunu sat dosyası: ' . $e->getMessage());
        }
        $req = $db->first('SELECT * FROM bb_requests WHERE id = ?', [$id]);
        $this->mail($email, 'Robotunu sat talebiniz alındı', 'received', ['r' => $req]);
        if ($to = setting('mail.admin_to') ?: setting('site.email')) {
            $this->mail($to, 'Yeni robot alım talebi: ' . $req['brand_text'] . ' ' . $req['model_text'], 'admin', ['r' => $req]);
        }
        return ['error' => null, 'token' => $token];
    }

    /** Panelden durum ve teklif güncellemesi. */
    public function update(int $id, string $status, float $offerMin, float $offerMax, float $final, string $note, bool $notify): ?string
    {
        $db = $this->app->db();
        $r = $db->first('SELECT * FROM bb_requests WHERE id = ?', [$id]);
        if (!$r || !isset(self::STATUSES[$status])) {
            return 'Talep bulunamadı.';
        }
        if ($offerMin > 0 && $offerMax > 0 && $offerMax < $offerMin) {
            return 'Teklif aralığında üst değer alt değerden küçük olamaz.';
        }
        $db->update('bb_requests', ['status' => $status, 'offer_min' => max(0, $offerMin), 'offer_max' => max(0, $offerMax), 'final_price' => max(0, $final),
            'admin_note' => mb_substr($note, 0, 2000), 'updated_at' => $db->now()], ['id' => $id]);
        Activity::log('buyback.update', 'bb_requests', $id, ['status' => [$r['status'], $status]]);
        if ($notify && ($status !== $r['status'] || $final !== (float) $r['final_price'] || $offerMin !== (float) $r['offer_min'])) {
            $this->mail((string) $r['email'], 'Robotunu sat talebiniz: ' . self::STATUSES[$status], 'status', ['r' => $db->first('SELECT * FROM bb_requests WHERE id = ?', [$id])]);
        }
        return null;
    }

    /** Müşterinin teklife cevabı. @return string|null hata */
    public function customerAnswer(int $id, bool $accept): ?string
    {
        $db = $this->app->db();
        $r = $db->first('SELECT * FROM bb_requests WHERE id = ?', [$id]);
        if (!$r || !in_array($r['status'], ['offered', 'inspected'], true)) {
            return 'Bu talep için şu an cevap verilemiyor.';
        }
        if ($accept && $r['status'] === 'inspected') {
            // net teklif kabul edildi: durum aynı kalır, ödeme panelden "Ödeme yapıldı" ile işaretlenir
            $db->update('bb_requests', ['admin_note' => trim($r['admin_note'] . "\n" . date('d.m.Y H:i') . ' müşteri net teklifi kabul etti'), 'updated_at' => $db->now()], ['id' => $id]);
        } else {
            $db->update('bb_requests', ['status' => $accept ? 'accepted' : 'cancelled', 'updated_at' => $db->now()], ['id' => $id]);
        }
        if ($to = setting('mail.admin_to') ?: setting('site.email')) {
            $this->mail($to, 'Robot alım talebi ' . $id . ': müşteri ' . ($accept ? 'kabul etti' : 'vazgeçti'), 'admin', ['r' => $db->first('SELECT * FROM bb_requests WHERE id = ?', [$id])]);
        }
        return null;
    }

    /** Başlangıç marka/model listesini ekler (var olanlara dokunmaz). @return int eklenen model sayısı */
    public function seed(): int
    {
        $db = $this->app->db();
        $list = require dirname(__DIR__) . '/data/models.php';
        $n = 0;
        $bs = 0;
        foreach ($list as $brand => $models) {
            $brand = (string) $brand;          // "360" gibi sayısal marka adları dizi anahtarında sayıya dönüşür
            $slug = slugify($brand, 'marka');
            $bid = (int) $db->value('SELECT id FROM bb_brands WHERE slug = ?', [$slug]);
            if (!$bid) {
                $bid = $db->insert('bb_brands', ['name' => $brand, 'slug' => $slug, 'active' => 1, 'sort' => $bs, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            }
            $bs++;
            foreach ($models as $i => $m) {
                $m = (string) $m;
                if (!$db->value('SELECT id FROM bb_models WHERE brand_id = ? AND name = ?', [$bid, $m])) {
                    $db->insert('bb_models', ['brand_id' => $bid, 'name' => $m, 'release_year' => 0, 'new_price' => 0, 'price_source' => '', 'price_date' => null, 'active' => 1, 'sort' => $i,
                        'created_at' => $db->now(), 'updated_at' => $db->now()]);
                    $n++;
                }
            }
        }
        return $n;
    }

    /**
     * Toplu fiyat/model aktarımı. Sütunlar: marka, model, sifir_fiyat, cikis_yili, kaynak, tarih (başlık satırı zorunlu; ; ya da , ile).
     * @return array{added: int, updated: int, errors: list<string>}
     */
    public function importRows(array $rows): array
    {
        $db = $this->app->db();
        $out = ['added' => 0, 'updated' => 0, 'errors' => []];
        foreach ($rows as $n => $r) {
            $brand = trim((string) ($r['marka'] ?? ''));
            $model = trim((string) ($r['model'] ?? ''));
            if ($brand === '' || $model === '') {
                $out['errors'][] = ($n + 2) . '. satır: marka ve model gerekli';
                continue;
            }
            $price = trim((string) ($r['sifir_fiyat'] ?? ''));
            $price = $price === '' ? null : self::number($price);
            $slug = slugify($brand, 'marka');
            $bid = (int) $db->value('SELECT id FROM bb_brands WHERE slug = ?', [$slug]);
            if (!$bid) {
                $bid = $db->insert('bb_brands', ['name' => mb_substr($brand, 0, 80), 'slug' => $slug, 'active' => 1, 'sort' => 99, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            }
            $row = ['updated_at' => $db->now()];
            if ($price !== null) {
                $row['new_price'] = max(0.0, $price);
                $row['price_source'] = mb_substr(trim((string) ($r['kaynak'] ?? '')), 0, 190);
                $date = trim((string) ($r['tarih'] ?? ''));
                $row['price_date'] = $date !== '' && ($ts = strtotime(str_replace('.', '-', $date))) ? date('Y-m-d', $ts) : date('Y-m-d');
            }
            if (($y = (int) ($r['cikis_yili'] ?? 0)) > 2000) {
                $row['release_year'] = $y;
            }
            $mid = (int) $db->value('SELECT id FROM bb_models WHERE brand_id = ? AND name = ?', [$bid, $model]);
            if ($mid) {
                $db->update('bb_models', $row, ['id' => $mid]);
                $out['updated']++;
            } else {
                $db->insert('bb_models', $row + ['brand_id' => $bid, 'name' => mb_substr($model, 0, 120), 'release_year' => $row['release_year'] ?? 0, 'new_price' => $row['new_price'] ?? 0,
                    'price_source' => $row['price_source'] ?? '', 'price_date' => $row['price_date'] ?? null, 'active' => 1, 'sort' => 99, 'created_at' => $db->now()]);
                $out['added']++;
            }
        }
        return $out;
    }

    /** Türkçe ya da İngilizce yazılmış tutar: "36.500", "36.500,00", "36500", "36,500.50" */
    public static function number(string $v): float
    {
        $v = (string) preg_replace('/[^\d,.]/', '', $v);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $v) || (str_contains($v, ',') && strrpos($v, ',') > (int) strrpos($v, '.'))) {
            $v = str_replace(',', '.', str_replace('.', '', $v));      // 36.500,50
        } else {
            $v = str_replace(',', '', $v);                             // 36,500.50 ya da 36500
        }
        return (float) $v;
    }

    /** @param array<string, mixed> $data */
    private function mail(string $to, string $subject, string $template, array $data): void
    {
        try {
            $view = $this->app->view();
            $body = $view->render('buyback::mail/' . $template, $data + ['policy' => $this->policy()]);
            $this->app->mailer()->send($to, $subject, $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]));
        } catch (\Throwable $e) {
            $this->app->logger()->error('Robotunu sat e-postası: ' . $e->getMessage());
        }
    }
}
