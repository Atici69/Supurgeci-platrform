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
    /** Otomatik sıra (fırsat alanı hiç boş kalmasın) ayarları ve varsayılanları. Panelden değişir. */
    public const AUTO_DEFAULTS = [
        'marketing.auto_deals' => '1',                // 1: açık
        'marketing.auto_deals_parallel' => '10',      // aynı anda kaç ürün (ana sayfa fırsat şeridi hepsini gösterir)
        'marketing.auto_deals_minutes' => '120',      // her ürün kaç dakika fırsatta kalır (Yakup 2026-12-23: 2 saat)
        'marketing.auto_deals_min_pct' => '3',
        'marketing.auto_deals_max_pct' => '5',
        'marketing.auto_deals_min_margin' => '10',    // fırsat fiyatı alış fiyatının en az % kaç üstünde kalsın
        'marketing.auto_deals_stock' => '10',         // fırsat stoğu (0: ürün stoğu kadar)
        'marketing.auto_deals_title' => '2 Saatlik Fırsat',
        'marketing.auto_deals_exclude' => '',         // virgüllü kategori numaraları (alt kategoriler de çıkar)
        'marketing.auto_deals_no_cost' => '1',        // 1: alış fiyatı girilmemiş ürünler de sıraya girsin (Yakup 2026-12-23: girsin)
    ];

    private bool $ticking = false;
    private ?bool $upgraded = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, string> kısa ad => değer (parallel, minutes, min_pct, ...) */
    public function autoConfig(): array
    {
        $out = [];
        foreach (self::AUTO_DEFAULTS as $key => $def) {
            $short = $key === 'marketing.auto_deals' ? 'enabled' : substr($key, strlen('marketing.auto_deals_'));
            $out[$short] = $this->app->settings()->get($key, $def);
        }
        return $out;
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
            $extra = $this->upgraded() ? ['source' => ($d['source'] ?? '') === 'auto' ? 'auto' : 'manual', 'parent_id' => (int) ($d['parent_id'] ?? 0)] : [];
            $id = $db->insert('deals', $row + $extra + ['original_price' => 0, 'original_compare' => 0, 'sold' => 0, 'status' => 'scheduled', 'end_reason' => '',
                'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        if (($d['source'] ?? '') !== 'auto') {
            Activity::log('deal.saved', 'deals', $id, ['product' => $p['name'], 'price' => $price]);
        }
        $this->tick(true);
        return null;
    }

    /**
     * Biten ya da iptal edilen fırsatı aynı süre, aynı indirim oranı, aynı fırsat stoğu ve başlıkla şimdi yeniden başlatır.
     * Ürünün fiyatı bu arada değiştiyse indirim oranı korunur.
     */
    public function restart(int $id): ?string
    {
        $d = $this->find($id);
        if (!$d) {
            return 'Fırsat bulunamadı.';
        }
        if (!in_array($d['status'], ['ended', 'cancelled'], true)) {
            return 'Bu fırsat zaten planlı ya da yayında.';
        }
        $p = $this->app->db()->first('SELECT id, price FROM products WHERE id = ?', [(int) $d['product_id']]);
        if (!$p) {
            return 'Ürün silinmiş.';
        }
        $len = min(7 * 86400, max(600, strtotime((string) $d['ends_at']) - strtotime((string) $d['starts_at'])));
        $price = (float) $d['original_price'] > 0 ? round((float) $p['price'] * (float) $d['deal_price'] / (float) $d['original_price'], 2) : (float) $d['deal_price'];
        $start = time();
        $err = $this->save(['product_id' => (int) $p['id'], 'deal_price' => $price, 'starts_at' => date('Y-m-d H:i:s', $start), 'ends_at' => date('Y-m-d H:i:s', $start + $len),
            'stock_limit' => (int) $d['stock_limit'], 'title' => (string) $d['title'], 'source' => 'manual', 'parent_id' => (int) $d['id']]);
        if ($err === null) {
            Activity::log('deal.restarted', 'deals', $id);
        }
        return $err;
    }

    /**
     * Otomatik sıra: aynı anda "parallel" kadar otomatik fırsat yayında olsun diye eksik kalanı doldurur.
     * Ürünler sırayla gelir: hiç fırsata girmemiş olanlar önce, sonra en uzun süredir girmeyen. Liste bitince baştan döner.
     * Fırsat fiyatı %min–%max indirimli ve ,90 ile biter; alış fiyatının "min_margin" üstünde kalmayan ürün atlanır.
     */
    public function fillAuto(?int $now = null): int
    {
        $cfg = $this->autoConfig();
        if ($cfg['enabled'] !== '1' || !$this->upgraded()) {
            return 0;
        }
        $db = $this->app->db();
        $now ??= time();
        $stamp = date('Y-m-d H:i:s', $now);
        $parallel = max(1, min(30, (int) $cfg['parallel']));
        $active = (int) $db->value("SELECT COUNT(*) FROM deals WHERE source = 'auto' AND status IN ('scheduled', 'running') AND starts_at <= ? AND ends_at > ?", [$stamp, $stamp]);
        $need = $parallel - $active;
        if ($need <= 0) {
            return 0;
        }
        $minutes = max(10, min(24 * 60, (int) $cfg['minutes']));
        $end = date('Y-m-d H:i:s', $now + $minutes * 60);
        $n = 0;
        $outer = !$this->ticking;   // tick dışından çağrıldıysa eklenenleri sonda başlat
        $this->ticking = true;      // save() her kayıtta tick çağırmasın
        try {
            $n = $this->fillFrom($cfg, $need, $stamp, $end);
        } finally {
            $this->ticking = !$outer;
        }
        if ($outer && $n) {
            $this->tick(true);
        }
        return $n;
    }

    /** @param array<string, string> $cfg */
    private function fillFrom(array $cfg, int $need, string $stamp, string $end): int
    {
        $db = $this->app->db();
        $n = 0;
        foreach ($this->autoCandidates($cfg) as $c) {
            if ($need <= 0) {
                break;
            }
            $busy = (int) $db->value("SELECT COUNT(*) FROM deals WHERE product_id = ? AND status IN ('scheduled', 'running') AND starts_at < ? AND ends_at > ?", [(int) $c['id'], $end, $stamp]);
            if ($busy) {
                continue;
            }
            $price = self::autoPrice((float) $c['price'], (float) $c['cost'], $cfg);
            if ($price === null) {
                continue;
            }
            $err = $this->save(['product_id' => (int) $c['id'], 'deal_price' => $price, 'starts_at' => $stamp, 'ends_at' => $end,
                'stock_limit' => max(0, (int) $cfg['stock']), 'title' => (string) $cfg['title'], 'source' => 'auto']);
            if ($err === null) {
                $n++;
                $need--;
            }
        }
        return $n;
    }

    /** Sıradaki ürünler (en fazla 500). @param array<string, string> $cfg @return list<array<string, mixed>> */
    public function autoCandidates(array $cfg, int $limit = 500): array
    {
        $where = ['p.active = 1', 'p.price > 0', '(p.track_stock = 0 OR p.stock > 0)',
            'NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.price > 0)'];
        $vars = [];
        if ($cfg['no_cost'] !== '1') {
            $where[] = 'p.cost > 0';
        }
        $ex = $this->excludedCategories((string) $cfg['exclude']);
        if ($ex) {
            $in = implode(',', $ex);
            $where[] = "p.category_id NOT IN ($in)";
            $where[] = "NOT EXISTS (SELECT 1 FROM product_categories pc WHERE pc.product_id = p.id AND pc.category_id IN ($in))";
        }
        $last = $this->upgraded() ? "(SELECT MAX(d.starts_at) FROM deals d WHERE d.product_id = p.id AND d.source = 'auto')" : 'NULL';
        // MySQL ve SQLite'ta aynı çalışsın diye sıralama dış sorguda
        return $this->app->db()->all("SELECT x.* FROM (SELECT p.id, p.name, p.price, p.cost, p.sort, $last AS last_auto FROM products p WHERE " . implode(' AND ', $where)
            . ') x ORDER BY CASE WHEN x.last_auto IS NULL THEN 0 ELSE 1 END, x.last_auto, x.sort, x.id LIMIT ' . max(1, $limit), $vars);
    }

    /** Panel özeti: sıradaki ürün sayısı, alış fiyatı eksik olduğu için dışarıda kalanlar. @return array<string, int> */
    public function autoStats(): array
    {
        $cfg = $this->autoConfig();
        $db = $this->app->db();
        $eligible = count($this->autoCandidates($cfg, 100000));
        $noCost = (int) $db->value('SELECT COUNT(*) FROM products p WHERE p.active = 1 AND p.price > 0 AND (p.track_stock = 0 OR p.stock > 0) AND p.cost <= 0');
        $running = $this->upgraded() ? (int) $db->value("SELECT COUNT(*) FROM deals WHERE source = 'auto' AND status = 'running'") : 0;
        return ['eligible' => $eligible, 'no_cost' => $cfg['no_cost'] === '1' ? 0 : $noCost, 'running' => $running, 'ready' => $this->upgraded() ? 1 : 0];
    }

    /** Otomatik fırsat fiyatı; uygun fiyat yoksa null. @param array<string, string> $cfg */
    public static function autoPrice(float $price, float $cost, array $cfg): ?float
    {
        $min = max(1, (int) $cfg['min_pct']);
        $max = max($min, min(50, (int) $cfg['max_pct']));
        $margin = max(0.0, (float) str_replace(',', '.', (string) $cfg['min_margin']));
        for ($pct = random_int($min, $max); $pct >= $min; $pct--) {
            $target = $price * (1 - $pct / 100);
            $p = floor($target) + 0.9;
            if ($p > $target + 0.001) {
                $p -= 1;
            }
            if ((1 - $p / $price) * 100 > $max + 0.5) {   // ucuz üründe ,90 yuvarlaması indirimi büyütmesin
                $p = floor($target * 100) / 100;
            }
            $p = round($p, 2);
            if ($p <= 0 || $p >= $price) {
                continue;
            }
            if ($cost > 0 && $p < $cost * (1 + $margin / 100)) {
                continue;
            }
            return $p;
        }
        return null;
    }

    /** @return list<int> seçilen kategoriler ve tüm alt kategorileri */
    private function excludedCategories(string $csv): array
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', $csv))));
        if (!$ids || !$this->app->container->has('catalog')) {
            return $ids;
        }
        $all = $this->app->container->get('catalog')->categories();
        $out = [];
        $walk = function (int $id) use (&$walk, &$out, $all) {
            if (isset($out[$id])) {
                return;
            }
            $out[$id] = $id;
            foreach ($all[$id]['children'] ?? [] as $ch) {
                $walk((int) $ch);
            }
        };
        foreach ($ids as $id) {
            $walk($id);
        }
        return array_values($out);
    }

    /** Veritabanı güncellemesi (source sütunu) uygulandı mı? Uygulanmadan otomatik sıra çalışmaz, eski davranış sürer. */
    private function upgraded(): bool
    {
        if ($this->upgraded === null) {
            try {
                $this->app->db()->value('SELECT source FROM deals WHERE 1 = 0');
                $this->upgraded = true;
            } catch (\Throwable) {
                $this->upgraded = false;
            }
        }
        return $this->upgraded;
    }

    /** Zamanı gelenleri başlatır, bitenleri kapatır. Aynı dakikada tekrar çalışmaz (force hariç). */
    public function tick(bool $force = false): int
    {
        $cache = $this->app->cache();
        if (!$force && $cache->get('marketing.deals.tick')) {
            return 0;
        }
        if ($this->ticking) {
            return 0;
        }
        $cache->set('marketing.deals.tick', 1, 30);
        $this->ticking = true;
        try {
            return $this->runTick();
        } finally {
            $this->ticking = false;
        }
    }

    private function runTick(): int
    {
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
        $this->fillAuto();          // eklenen otomatik fırsatları aşağıdaki döngü başlatır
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

    /** Ana sayfa fırsat bölümünde kaç ürün gösterilsin: bölüm ayarı ya da otomatik sıradaki ürün sayısı, hangisi büyükse (en çok 30). */
    public function showcaseLimit(int $configured): int
    {
        $cfg = $this->autoConfig();
        $auto = $cfg['enabled'] === '1' ? (int) $cfg['parallel'] : 0;
        return max(1, min(30, max($configured, $auto)));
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
