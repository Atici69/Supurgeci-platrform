<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping;

use Sp\Core\App;
use Sp\Core\Queue\JobResult;
use Sp\Modules\Shipping\Providers\ArasApi;
use Sp\Modules\Shipping\Providers\CarrierApi;
use Sp\Modules\Shipping\Providers\DhlExpressApi;
use Sp\Modules\Shipping\Providers\MngApi;
use Sp\Modules\Shipping\Providers\YurticiApi;

/**
 * Kargo otomasyonu: API'si açık firmada ödenen sipariş için gönderi kendiliğinden oluşturulur, takip numarası
 * siparişe yazılır ve müşteriye e-postayla gider; teslim durumu düzenli sorgulanıp sipariş "Teslim edildi" olur.
 */
final class Shipments
{
    /** @var array<string, Provider>|null */
    private ?array $providers = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, Provider> */
    public function providers(): array
    {
        if ($this->providers === null) {
            $list = [];
            $classes = ['aras' => ArasApi::class, 'yurtici' => YurticiApi::class, 'mng' => MngApi::class, 'dhl' => DhlExpressApi::class, 'ptt' => CarrierApi::class];
            foreach ($classes as $code => $class) {
                $list[$code] = new $class($code, Module::label($code));
            }
            foreach ((array) $this->app->events()->filter('shipping.providers', []) as $p) {
                if ($p instanceof Provider) {
                    $list[$p->code()] = $p;
                }
            }
            $this->providers = $list;
        }
        return $this->providers;
    }

    public function provider(string $code): ?Provider
    {
        return $this->providers()[$code] ?? null;
    }

    /** @return array<string, string> panelde girilen bilgiler (şifreler çözülmüş) */
    public function config(string $code): array
    {
        $p = $this->provider($code);
        if (!$p) {
            return [];
        }
        $s = $this->app->settings();
        $out = [];
        foreach ($p->fields() as $f) {
            $k = "shipping.api.$code." . $f['key'];
            $out[$f['key']] = $f['type'] === 'secret' ? $s->secret($k) : $s->get($k);
        }
        return $out;
    }

    public function active(string $code): bool
    {
        return setting("shipping.api.$code.active") === '1' && $this->provider($code) !== null;
    }

    /** Otomatik gönderide kullanılacak firma */
    public function defaultCarrier(): string
    {
        $c = setting('shipping.auto_carrier');
        return $c !== '' && $this->active($c) ? $c : '';
    }

    public function queueCreate(int $orderId): void
    {
        $this->app->queue()->push('shipping.create', ['order_id' => $orderId], 0, 'shipping.create.' . $orderId, 4);
    }

    /** Siparişe gönderi oluşturur. @return string|null hata mesajı */
    public function create(int $orderId, string $carrier = ''): ?string
    {
        $orders = $this->app->container->get('orders');
        $o = $orders->find($orderId);
        if (!$o) {
            return 'Sipariş bulunamadı.';
        }
        if (in_array($o['status'], ['cancelled', 'refunded', 'delivered', 'completed'], true)) {
            return 'Bu durumdaki siparişe gönderi oluşturulmaz.';
        }
        if ($o['tracking_number'] !== '') {
            return 'Siparişin zaten takip numarası var.';
        }
        $carrier = $carrier !== '' ? $carrier : $this->defaultCarrier();
        $p = $carrier !== '' ? $this->provider($carrier) : null;
        if (!$p || !$this->active($carrier)) {
            return 'Kargo firmasının API bağlantısı açık değil.';
        }
        $db = $this->app->db();
        $existing = $db->first("SELECT * FROM shipments WHERE order_id = ? AND status NOT IN ('failed', 'cancelled') ORDER BY id DESC LIMIT 1", [$orderId]);
        if ($existing) {
            return 'Bu sipariş için gönderi zaten oluşturuldu.';
        }
        $now = $db->now();
        $sid = $db->insert('shipments', ['order_id' => $orderId, 'carrier' => $carrier, 'status' => 'pending', 'tracking_number' => '', 'reference' => '',
            'label_url' => '', 'last_event' => '', 'error' => '', 'attempts' => 1, 'created_at' => $now, 'updated_at' => $now]);
        try {
            $r = $p->createShipment($this->app, $o, $this->config($carrier));
        } catch (\Throwable $e) {
            $r = ['ok' => false, 'message' => $e->getMessage()];
        }
        if (empty($r['ok']) || trim((string) ($r['tracking_number'] ?? '')) === '') {
            $msg = (string) ($r['message'] ?? 'Kargo firması gönderiyi oluşturmadı.');
            $db->update('shipments', ['status' => 'failed', 'error' => mb_substr($msg, 0, 1000), 'updated_at' => $db->now()], ['id' => $sid]);
            $this->app->logger()->log('warning', 'Kargo gönderisi oluşturulamadı: ' . $msg, ['order' => $o['number'], 'carrier' => $carrier], 'shipping');
            return $msg;
        }
        $label = mb_substr((string) ($r['label_url'] ?? ''), 0, 500);
        if (!empty($r['label']['content']) && in_array($r['label']['format'] ?? '', ['pdf', 'zpl', 'png'], true)) {
            $label = $this->saveLabel((string) $o['number'], (string) $r['label']['format'], (string) $r['label']['content']) ?? $label;
        }
        $db->update('shipments', ['status' => 'created', 'tracking_number' => mb_substr((string) $r['tracking_number'], 0, 80),
            'reference' => mb_substr((string) ($r['reference'] ?? ''), 0, 120), 'label_url' => $label,
            'updated_at' => $db->now()], ['id' => $sid]);
        // Müşteriye takip numarasıyla "Kargoya verildi" e-postası gider
        $orders->setStatus($orderId, 'shipped', Module::label($carrier) . ' gönderisi otomatik oluşturuldu.', true, 0,
            ['carrier' => $carrier, 'tracking_number' => (string) $r['tracking_number']]);
        return null;
    }

    public function createJob(array $payload): JobResult
    {
        $err = $this->create((int) ($payload['order_id'] ?? 0));
        return JobResult::done($err ?? 'Gönderi oluşturuldu');
    }

    /** Teslim edilmemiş gönderilerin durumunu sorgular. @return int güncellenen */
    public function trackDue(int $limit = 100): int
    {
        $db = $this->app->db();
        $rows = $db->all("SELECT * FROM shipments WHERE status IN ('created', 'in_transit') AND (last_checked_at IS NULL OR last_checked_at < ?) ORDER BY last_checked_at LIMIT " . (int) $limit,
            [date('Y-m-d H:i:s', time() - 50 * 60)]);
        $n = 0;
        foreach ($rows as $s) {
            $p = $this->provider((string) $s['carrier']);
            if (!$p || !$this->active((string) $s['carrier'])) {
                continue;
            }
            try {
                $r = $p->track($this->app, $s, $this->config((string) $s['carrier']));
            } catch (\Throwable $e) {
                $r = ['ok' => false, 'message' => $e->getMessage()];
            }
            $upd = ['last_checked_at' => $db->now(), 'updated_at' => $db->now()];
            // firma gönderiyi işleyince müşterinin sorgulayacağı numara değişebilir (Yurtiçi gönderi kodu, Aras takip no)
            $newNo = trim((string) ($r['tracking_number'] ?? ''));
            if (!empty($r['ok']) && $newNo !== '' && $newNo !== (string) $s['tracking_number']) {
                $upd['tracking_number'] = mb_substr($newNo, 0, 80);
                $db->update('orders', ['tracking_number' => $upd['tracking_number'], 'updated_at' => $db->now()], ['id' => $s['order_id']]);
            }
            if (!empty($r['ok']) && in_array($r['status'] ?? '', ['in_transit', 'delivered', 'returned'], true)) {
                $upd['status'] = $r['status'];
                $upd['last_event'] = mb_substr((string) ($r['event'] ?? ''), 0, 255);
                if ($r['status'] === 'delivered') {
                    $this->app->container->get('orders')->setStatus((int) $s['order_id'], 'delivered', 'Kargo firması teslim edildi bildirdi.' .
                        ($upd['last_event'] !== '' ? ' ' . $upd['last_event'] : ''));
                }
                $n++;
            } elseif (empty($r['ok'])) {
                $upd['error'] = mb_substr((string) ($r['message'] ?? ''), 0, 1000);
            }
            $db->update('shipments', $upd, ['id' => $s['id']]);
        }
        return $n;
    }

    /** Etiket dosyalarının klasörü (dışarıdan erişilemez). */
    public function labelsDir(): string
    {
        $dir = $this->app->path('storage/labels');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
            file_put_contents("$dir/.htaccess", "Require all denied\n");
        }
        return $dir;
    }

    /** Firmanın verdiği etiketi saklar. @return string|null "file:ad.uzantı" */
    private function saveLabel(string $orderNumber, string $format, string $content): ?string
    {
        $name = 'etiket-' . preg_replace('/[^A-Za-z0-9]/', '', $orderNumber) . '-' . bin2hex(random_bytes(4)) . '.' . $format;
        return file_put_contents($this->labelsDir() . '/' . $name, $content) !== false ? 'file:' . $name : null;
    }

    /** Gönderinin saklanan etiket dosyası. @return array{path: string, format: string}|null */
    public function labelFile(array $shipment): ?array
    {
        $l = (string) $shipment['label_url'];
        if (!str_starts_with($l, 'file:') || !preg_match('/^etiket-[A-Za-z0-9]+-[a-f0-9]{8}\.(pdf|zpl|png)$/', substr($l, 5), $m)) {
            return null;
        }
        $path = $this->labelsDir() . '/' . substr($l, 5);
        return is_file($path) ? ['path' => $path, 'format' => $m[1]] : null;
    }
}
