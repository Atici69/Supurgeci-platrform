<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;
use Sp\Core\Support\Activity;

/**
 * Saatlik fırsat ürünü.
 *
 * Fırsat başlayınca ürünün fiyatı fırsat fiyatına çekilir, eski fiyat üstü çizili gösterilir.
 * Süre dolunca, stok sınırı bitince ya da fırsat iptal edilince eski fiyat geri yüklenir.
 * Fiyat, sepet ve sipariş zaten ürün fiyatını kullandığı için başka bir yere dokunmak gerekmez.
 * Pazaryerlerine fırsat fiyatı gitmez (marketplace.base_price süzgeci).
 */
final class Deals
{
    public function __construct(private App $app)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->app->db()->first('SELECT * FROM deals WHERE id = ?', [$id]);
    }

    /** Ürünün şu an çalışan fırsatı. @return array<string, mixed>|null */
    public function runningFor(int $productId): ?array
    {
        return $this->app->db()->first("SELECT * FROM deals WHERE product_id = ? AND status = 'running' ORDER BY id DESC LIMIT 1", [$productId]);
    }

    /**
     * Yeni fırsat ya da düzenleme. Hata varsa açıklama döner.
     * @param array<string, mixed> $d product_id, deal_price, starts_at, ends_at, stock_limit, title
     */
    public function save(array $d, int $id = 0): ?string
    {
        $db = $this->app->db();
        $p = $db->first('SELECT id, name, price, compare_price FROM products WHERE id = ?', [(int) $d['product_id']]);
        if (!$p) {
            return 'Ürün bulunamadı.';
        }
        if ((int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND price > 0', [(int) $p['id']]) > 0) {
            return 'Bu ürünün varyantlarının kendi fiyatı var. Fırsat yalnızca tek fiyatlı ürünlerde kullanılabilir.';
        }
        $price = round((float) $d['deal_price'], 2);
        $start = strtotime((string) $d['starts_at']);
        $end = strtotime((string) $d['ends_at']);
        if (!$start || !$end || $end <= $start) {
            return 'Bitiş zamanı başlangıçtan sonra olmalı.';
        }
        if ($end - $start > 7 * 86400) {
            return 'Bir fırsat en fazla 7 gün sürebilir.';
        }
        $row = [
            'product_id' => (int) $p['id'], 'deal_price' => $price, 'starts_at' => date('Y-m-d H:i:s', $start), 'ends_at' => date('Y-m-d H:i:s', $end),
            'stock_limit' => max(0, (int) ($d['stock_limit'] ?? 0)), 'title' => mb_substr(trim((string) ($d['title'] ?? '')), 0, 120),
        ];
        $existing = $id ? $this->find($id) : null;
        if ($existing && in_array($existing['status'], ['ended', 'cancelled'], true)) {
            return 'Biten fırsat düzenlenemez, yenisini ekleyin.';
        }
        $running = $existing && $existing['status'] === 'running' ? $existing : $this->runningFor((int) $p['id']);
        $base = $running ? (float) $running['original_price'] : (float) $p['price'];
        if ($price <= 0 || $price >= $base) {
            return 'Fırsat fiyatı ürünün normal fiyatından (' . money($base) . ') düşük olmalı.';
        }
        $overlap = (int) $db->value("SELECT COUNT(*) FROM deals WHERE product_id = ? AND id <> ? AND status IN ('scheduled', 'running') AND starts_at < ? AND ends_at > ?",
            [(int) $p['id'], $id, $row['ends_at'], $row['starts_at']]);
        if ($overlap) {
            return 'Bu ürünün aynı saatlerde başka bir fırsatı var.';
        }
        if ($existing) {
            $db->update('deals', $row + ['updated_at' => $db->now()], ['id' => $id]);
            if ($existing['status'] === 'running') {
                $db->update('products', ['price' => $price, 'updated_at' => $db->now()], ['id' => (int) $p['id']]);
                $this->changed((int) $p['id']);
            }
        } else {
            $id = $db->insert('deals', $row + ['original_price' => 0, 'original_compare' => 0, 'sold' => 0, 'status' => 'scheduled', 'end_reason' => '',
                'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        Activity::log('deal.saved', 'deals', $id, ['product' => $p['name'], 'price' => $price]);
        $this->tick(true);
        return null;
    }

    /** Zamanı gelenleri başlatır, bitenleri kapatır. Aynı dakikada tekrar çalışmaz (force hariç). */
    public function tick(bool $force = false): int
    {
        $cache = $this->app->cache();
        if (!$force && $cache->get('marketing.deals.tick')) {
            return 0;
        }
        $cache->set('marketing.deals.tick', 1, 30);
        $db = $this->app->db();
        $now = date('Y-m-d H:i:s');
        $n = 0;
        foreach ($db->all("SELECT * FROM deals WHERE status = 'running' AND ends_at <= ?", [$now]) as $d) {
            $this->finish($d, 'süre doldu');
            $n++;
        }
        foreach ($db->all("SELECT * FROM deals WHERE status = 'scheduled' AND ends_at <= ?", [$now]) as $d) {
            $db->update('deals', ['status' => 'ended', 'end_reason' => 'başlamadan süresi geçti', 'updated_at' => $db->now()], ['id' => $d['id']]);
        }
        foreach ($db->all("SELECT * FROM deals WHERE status = 'scheduled' AND starts_at <= ? AND ends_at > ? ORDER BY starts_at", [$now, $now]) as $d) {
            if ($this->runningFor((int) $d['product_id'])) {
                continue;
            }
            $p = $db->first('SELECT id, price, compare_price, active FROM products WHERE id = ?', [(int) $d['product_id']]);
            if (!$p || (float) $d['deal_price'] >= (float) $p['price']) {
                $db->update('deals', ['status' => 'cancelled', 'end_reason' => $p ? 'ürün fiyatı fırsat fiyatının altında' : 'ürün silinmiş', 'updated_at' => $db->now()], ['id' => $d['id']]);
                continue;
            }
            $db->transaction(function () use ($db, $d, $p) {
                $db->update('deals', ['status' => 'running', 'original_price' => (float) $p['price'], 'original_compare' => (float) $p['compare_price'], 'updated_at' => $db->now()], ['id' => $d['id']]);
                $db->update('products', ['price' => (float) $d['deal_price'], 'compare_price' => max((float) $p['price'], (float) $p['compare_price']), 'updated_at' => $db->now()], ['id' => $p['id']]);
            });
            $this->changed((int) $p['id']);
            $n++;
        }
        return $n;
    }

    /** Fırsatı kapatıp eski fiyatı geri yükler. Yönetici bu arada fiyatı elle değiştirdiyse onun fiyatına dokunmaz. @param array<string, mixed> $d */
    public function finish(array $d, string $reason, string $status = 'ended'): void
    {
        $db = $this->app->db();
        if ($d['status'] === 'running') {
            $p = $db->first('SELECT id, price, compare_price FROM products WHERE id = ?', [(int) $d['product_id']]);
            if ($p && abs((float) $p['price'] - (float) $d['deal_price']) < 0.005) {
                $db->update('products', ['price' => (float) $d['original_price'], 'compare_price' => (float) $d['original_compare'], 'updated_at' => $db->now()], ['id' => $p['id']]);
            }
        }
        $db->update('deals', ['status' => $status, 'end_reason' => $reason, 'updated_at' => $db->now()], ['id' => $d['id']]);
        $this->changed((int) $d['product_id']);
    }

    public function cancel(int $id): void
    {
        $d = $this->find($id);
        if ($d && in_array($d['status'], ['scheduled', 'running'], true)) {
            $this->finish($d, 'iptal edildi', 'cancelled');
            Activity::log('deal.cancelled', 'deals', $id);
        }
    }

    /** Sipariş oluşunca satılan adedi işler, sınır dolduysa fırsatı kapatır. */
    public function recordOrder(int $orderId): void
    {
        $db = $this->app->db();
        foreach ($db->all("SELECT d.*, SUM(i.qty) AS q FROM order_items i JOIN deals d ON d.product_id = i.product_id AND d.status = 'running'
            WHERE i.order_id = ? AND ABS(i.unit_price - d.deal_price) < 0.005 GROUP BY d.id", [$orderId]) as $d) {
            $sold = (int) $d['sold'] + (int) $d['q'];
            $db->update('deals', ['sold' => $sold, 'updated_at' => $db->now()], ['id' => $d['id']]);
            if ((int) $d['stock_limit'] > 0 && $sold >= (int) $d['stock_limit']) {
                $d['sold'] = $sold;
                $this->finish($d, 'fırsat stoğu bitti');
            }
        }
    }

    /** Pazaryerine fırsat fiyatı değil normal fiyat gitsin. */
    public function basePrice(float $price, int $productId, int $variantId): float
    {
        if ($productId <= 0) {
            return $price;
        }
        $d = $this->runningFor($productId);
        return $d && abs($price - (float) $d['deal_price']) < 0.005 ? (float) $d['original_price'] : $price;
    }

    /** Vitrinde gösterilecek fırsatlar (çalışan, bitişi en yakın önce). @return list<array<string, mixed>> */
    public function showcase(int $limit = 3): array
    {
        $this->tick();
        $rows = $this->app->db()->all("SELECT d.*, p.name, p.slug, p.price, p.compare_price, p.stock, p.track_stock, p.item_condition, p.active,
                b.name AS brand_name, (SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = p.id ORDER BY pi.sort, pi.id LIMIT 1) AS image
            FROM deals d JOIN products p ON p.id = d.product_id LEFT JOIN brands b ON b.id = p.brand_id
            WHERE d.status = 'running' AND p.active = 1 ORDER BY d.ends_at LIMIT " . max(1, $limit));
        foreach ($rows as &$r) {
            $stockLeft = (int) $r['track_stock'] ? (int) $r['stock'] : PHP_INT_MAX;
            $limitLeft = (int) $r['stock_limit'] > 0 ? (int) $r['stock_limit'] - (int) $r['sold'] : PHP_INT_MAX;
            $r['left'] = min($stockLeft, $limitLeft) === PHP_INT_MAX ? null : max(0, min($stockLeft, $limitLeft));
            $r['ends_ts'] = strtotime((string) $r['ends_at']);
        }
        return $rows;
    }

    /** Sıradaki planlı fırsat (vitrinde "yakında" için). @return array<string, mixed>|null */
    public function next(): ?array
    {
        return $this->app->db()->first("SELECT d.*, p.name FROM deals d JOIN products p ON p.id = d.product_id WHERE d.status = 'scheduled' ORDER BY d.starts_at LIMIT 1");
    }

    private function changed(int $productId): void
    {
        $this->app->events()->dispatch('product.updated', ['id' => $productId, 'reason' => 'deal']);
    }
}
