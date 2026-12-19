<?php
declare(strict_types=1);

namespace Sp\Modules\Crm;

use Sp\Core\App;
use Sp\Core\Support\Activity;
use Sp\Modules\Catalog\Catalog;

/** Kurye teslimatı, ürün özel alanları, ölçüm kodları ve paylaş butonları. */
final class Crm
{
    public const COURIER_STATUSES = ['assigned' => 'Kuryeye verildi', 'on_way' => 'Yolda', 'delivered' => 'Teslim edildi'];
    public const FILE_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
    public const FILE_MAX = 5 * 1024 * 1024;

    public function __construct(private App $app)
    {
    }

    /* ============================================================ kurye */

    public function saveCourier(string $name, string $phone, bool $active, int $id = 0): int|string
    {
        $db = $this->app->db();
        if (trim($name) === '') {
            return 'Kurye adı gerekli.';
        }
        $row = ['name' => mb_substr(trim($name), 0, 120), 'phone' => mb_substr(preg_replace('/[^\d+ ]/', '', $phone) ?? '', 0, 30), 'active' => $active ? 1 : 0, 'updated_at' => $db->now()];
        if ($id) {
            $db->update('couriers', $row, ['id' => $id]);
            return $id;
        }
        return $db->insert('couriers', $row + ['token' => bin2hex(random_bytes(24)), 'created_at' => $db->now()]);
    }

    public function assign(int $orderId, int $courierId): ?string
    {
        $db = $this->app->db();
        $o = $db->first('SELECT id, number, status FROM orders WHERE id = ?', [$orderId]);
        if (!$o) {
            return 'Sipariş bulunamadı.';
        }
        if ($courierId === 0) {
            $db->update('orders', ['courier_id' => 0, 'courier_status' => ''], ['id' => $orderId]);
            return null;
        }
        $c = $db->first('SELECT * FROM couriers WHERE id = ? AND active = 1', [$courierId]);
        if (!$c) {
            return 'Kurye bulunamadı.';
        }
        if (in_array($o['status'], ['pending', 'cancelled', 'refunded'], true)) {
            return 'Ödemesi alınmamış ya da iptal edilmiş sipariş kuryeye verilemez.';
        }
        $db->update('orders', ['courier_id' => $courierId, 'courier_status' => 'assigned'], ['id' => $orderId]);
        $this->app->container->get('orders')->history($orderId, (string) $o['status'], 'Kuryeye verildi: ' . $c['name'], false, (int) ($this->app->auth()->id() ?? 0));
        Activity::log('courier.assigned', 'orders', $orderId, ['courier' => $c['name']]);
        return null;
    }

    /** Kurye panelinden durum: yola çıktım / teslim ettim. Müşteriye sipariş durumu e-postası gider. */
    public function courierUpdate(array $courier, int $orderId, string $status): ?string
    {
        $db = $this->app->db();
        $o = $db->first('SELECT id, status, courier_status FROM orders WHERE id = ? AND courier_id = ?', [$orderId, (int) $courier['id']]);
        if (!$o) {
            return 'Bu sipariş size atanmamış.';
        }
        $orders = $this->app->container->get('orders');
        if ($status === 'on_way' && $o['courier_status'] === 'assigned') {
            $db->update('orders', ['courier_status' => 'on_way'], ['id' => $orderId]);
            return $orders->setStatus($orderId, 'shipped', 'Kurye yola çıktı: ' . $courier['name'], true);
        }
        if ($status === 'delivered' && in_array($o['courier_status'], ['assigned', 'on_way'], true)) {
            $db->update('orders', ['courier_status' => 'delivered'], ['id' => $orderId]);
            if ($o['status'] === 'processing') {
                $orders->setStatus($orderId, 'shipped', 'Kurye yola çıktı: ' . $courier['name'], false);
            }
            return $orders->setStatus($orderId, 'delivered', 'Kurye teslim etti: ' . $courier['name'], true);
        }
        return 'Bu adım şu an yapılamaz.';
    }

    /** @return list<array<string, mixed>> */
    public function courierOrders(int $courierId): array
    {
        return $this->app->db()->all("SELECT id, number, status, courier_status, shipping_address, grand_total, payment_method, customer_note, created_at FROM orders
            WHERE courier_id = ? AND (courier_status IN ('assigned', 'on_way') OR (courier_status = 'delivered' AND updated_at >= ?)) ORDER BY courier_status = 'delivered', id",
            [$courierId, date('Y-m-d H:i:s', time() - 86400)]);
    }

    /* ============================================================ ürün özel alanları */

    /** @return list<array<string, mixed>> */
    public function fields(int $productId): array
    {
        return $this->app->db()->all('SELECT * FROM product_fields WHERE product_id = ? ORDER BY sort, id', [$productId]);
    }

    /** Ürün formundan gelen tanımlar: satır başına "Etiket | metin/dosya | zorunlu". */
    public function saveFields(int $productId, string $spec): void
    {
        $db = $this->app->db();
        $db->delete('product_fields', ['product_id' => $productId]);
        $i = 0;
        foreach (preg_split('/\R/', $spec) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (($parts[0] ?? '') === '' || $i >= 5) {
                continue;
            }
            $type = in_array(mb_strtolower($parts[1] ?? ''), ['dosya', 'file'], true) ? 'file' : 'text';
            $db->insert('product_fields', ['product_id' => $productId, 'label' => mb_substr($parts[0], 0, 120), 'type' => $type,
                'required' => in_array(mb_strtolower($parts[2] ?? ''), ['zorunlu', 'evet', '1'], true) ? 1 : 0, 'max_length' => 200, 'sort' => $i++]);
        }
    }

    /**
     * Sepete eklerken gönderilen özel alanları doğrular ve saklar.
     * @param array<string, mixed> $post @param array<string, mixed> $files
     * @return array{error: string|null, values: list<array{label: string, value: string, file?: string}>}
     */
    public function collect(int $productId, array $post, array $files): array
    {
        $values = [];
        foreach ($this->fields($productId) as $f) {
            $key = 'pf' . (int) $f['id'];
            if ($f['type'] === 'text') {
                $v = trim(strip_tags((string) ($post['pf'][$f['id']] ?? $post[$key] ?? '')));
                if ($v === '' && $f['required']) {
                    return ['error' => '"' . $f['label'] . '" alanını doldurun.', 'values' => []];
                }
                if ($v !== '') {
                    $values[] = ['label' => (string) $f['label'], 'value' => mb_substr($v, 0, max(1, (int) $f['max_length']))];
                }
                continue;
            }
            $file = $files[$key] ?? null;
            $has = is_array($file) && (int) ($file['error'] ?? 4) === UPLOAD_ERR_OK;
            if (!$has) {
                if ($f['required']) {
                    return ['error' => '"' . $f['label'] . '" için dosya yükleyin.', 'values' => []];
                }
                continue;
            }
            $stored = $this->storeFile($file);
            if (is_string($stored) && str_starts_with($stored, 'HATA:')) {
                return ['error' => substr($stored, 5), 'values' => []];
            }
            $values[] = ['label' => (string) $f['label'], 'value' => (string) $file['name'], 'file' => $stored];
        }
        return ['error' => null, 'values' => $values];
    }

    /** Müşteri dosyası: web'den erişilemeyen klasöre, rastgele adla. @param array<string, mixed> $file */
    private function storeFile(array $file): string
    {
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!isset(self::FILE_TYPES[$ext])) {
            return 'HATA:Yalnızca JPG, PNG ya da PDF yükleyebilirsiniz.';
        }
        if ((int) $file['size'] > self::FILE_MAX || (int) $file['size'] <= 0) {
            return 'HATA:Dosya en fazla 5 MB olabilir.';
        }
        $tmp = (string) $file['tmp_name'];
        $mime = is_file($tmp) ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) : '';
        if ($mime !== self::FILE_TYPES[$ext] && !($ext === 'jpg' && $mime === 'image/jpeg')) {
            return 'HATA:Dosya türü uzantısıyla uyuşmuyor.';
        }
        $dir = $this->privateDir() . '/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return 'HATA:Dosya kaydedilemedi.';
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $ok = is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dir . '/' . $name) : copy($tmp, $dir . '/' . $name);
        return $ok ? date('Y/m') . '/' . $name : 'HATA:Dosya kaydedilemedi.';
    }

    public function privateDir(): string
    {
        return (string) ($this->app->config->get('paths.private') ?: $this->app->path('storage/private'));
    }

    /** Siparişteki müşteri dosyasının tam yolu (yalnızca panelden indirme için). */
    public function filePath(string $rel): ?string
    {
        if (!preg_match('~^\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|jpeg|png|pdf)$~', $rel)) {
            return null;
        }
        $p = $this->privateDir() . '/' . $rel;
        return is_file($p) ? $p : null;
    }

    /* ============================================================ ölçüm kodları */

    /** @return array<string, string> */
    public static function trackingIds(): array
    {
        $ids = [];
        foreach (['ga4' => '/^G-[A-Z0-9]{4,15}$/', 'ads' => '/^AW-\d{6,15}$/', 'meta' => '/^\d{8,20}$/', 'tiktok' => '/^[A-Z0-9]{10,30}$/'] as $k => $re) {
            $v = strtoupper(trim(setting('tracking.' . $k)));
            if ($v !== '' && preg_match($re, $v)) {
                $ids[$k] = $v;
            }
        }
        return $ids;
    }

    /** Oturumda bekleyen ölçüm olayı ekler (bir sonraki sayfada gönderilir). @param array<string, mixed> $data */
    public function queueEvent(string $name, array $data): void
    {
        if (!self::trackingIds()) {
            return;
        }
        $s = $this->app->session();
        $list = (array) ($s->get('crm.events') ?? []);
        $list[] = ['name' => $name, 'data' => $data];
        $s->set('crm.events', array_slice($list, -10));
    }

    /** @return list<array{name: string, data: array<string, mixed>}> */
    public function takeEvents(): array
    {
        $s = $this->app->session();
        $list = (array) ($s->get('crm.events') ?? []);
        if ($list) {
            $s->forget('crm.events');
        }
        return $list;
    }

    /** @param array<string, mixed> $p @return array<string, mixed> GA4 ürün nesnesi */
    public static function item(array $p, int $qty = 1, ?float $price = null): array
    {
        return ['item_id' => (string) ($p['sku'] ?? $p['id']), 'item_name' => (string) $p['name'], 'item_brand' => (string) ($p['brand_name'] ?? ''),
            'price' => round($price ?? Catalog::price($p), 2), 'quantity' => $qty];
    }

    /* ============================================================ paylaş */

    /** @return array<string, string> */
    public static function shareLinks(array $p): array
    {
        $url = Catalog::productUrl($p);
        $t = (string) $p['name'];
        return [
            'WhatsApp' => 'https://wa.me/?text=' . rawurlencode($t . ' ' . $url),
            'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($url),
            'X' => 'https://twitter.com/intent/tweet?text=' . rawurlencode($t) . '&url=' . rawurlencode($url),
            'Pinterest' => 'https://pinterest.com/pin/create/button/?url=' . rawurlencode($url) . '&description=' . rawurlencode($t),
        ];
    }
}
