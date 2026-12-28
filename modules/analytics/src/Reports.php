<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

use Sp\Core\App;

/** Panel raporları. Tarih aralığı gün olarak verilir (her iki uç dahil). */
final class Reports
{
    /** Gruplanabilir alanlar => panel adı */
    public const DIMENSIONS = [
        'medium' => 'Kanal', 'source' => 'Kaynak', 'campaign' => 'Kampanya (UTM)', 'region' => 'İl', 'city' => 'İlçe / şehir', 'country' => 'Ülke',
        'device' => 'Cihaz', 'os' => 'İşletim sistemi', 'browser' => 'Tarayıcı', 'landing_path' => 'Giriş sayfası', 'exit_path' => 'Çıkış sayfası',
        'referrer_host' => 'Yönlendiren site', 'term' => 'Anahtar kelime (UTM)',
    ];

    public function __construct(private App $app)
    {
    }

    /** @return array{0: string, 1: list<string>} WHERE parçası ve parametreleri */
    private function where(string $from, string $to, array $filters = [], string $alias = 's'): array
    {
        $sql = "$alias.started_at >= ? AND $alias.started_at <= ?";
        $p = [$from . ' 00:00:00', $to . ' 23:59:59'];
        foreach ($filters as $col => $val) {
            if (isset(self::DIMENSIONS[$col]) && $val !== '') {
                $sql .= " AND $alias.$col = ?";
                $p[] = (string) $val;
            }
        }
        if (!empty($filters['_cart'])) {
            $sql .= " AND $alias.cart_adds > 0";
        }
        if (!empty($filters['_order'])) {
            $sql .= " AND $alias.order_id > 0";
        }
        if (!empty($filters['_abandoned'])) {
            $sql .= " AND $alias.cart_adds > 0 AND $alias.order_id = 0";
        }
        return [$sql, $p];
    }

    private function duration(string $a = 's'): string
    {
        return $this->app->db()->driver() === 'sqlite'
            ? "(CAST(strftime('%s', $a.last_seen_at) AS INTEGER) - CAST(strftime('%s', $a.started_at) AS INTEGER))"
            : "TIMESTAMPDIFF(SECOND, $a.started_at, $a.last_seen_at)";
    }

    /** Ödemesi alınmış, iptal / iade edilmemiş siparişler. */
    private const PAID = "o.payment_status = 'paid' AND o.status NOT IN ('cancelled', 'refunded')";

    /** @return array<string, float|int> */
    public function totals(string $from, string $to, array $filters = []): array
    {
        [$w, $p] = $this->where($from, $to, $filters);
        $db = $this->app->db();
        $t = $db->first("SELECT COUNT(*) AS sessions, COUNT(DISTINCT s.visitor_id) AS visitors, SUM(s.is_new) AS new_visitors, SUM(s.pageviews) AS pageviews,
                SUM(CASE WHEN s.pageviews <= 1 THEN 1 ELSE 0 END) AS bounces, AVG({$this->duration()}) AS avg_duration,
                SUM(CASE WHEN s.product_views > 0 THEN 1 ELSE 0 END) AS viewed, SUM(CASE WHEN s.cart_adds > 0 THEN 1 ELSE 0 END) AS carted,
                SUM(CASE WHEN s.favorites > 0 THEN 1 ELSE 0 END) AS favorited, SUM(s.checkout) AS checkout, SUM(CASE WHEN s.order_id > 0 THEN 1 ELSE 0 END) AS ordered,
                SUM(CASE WHEN s.device = 'mobil' THEN 1 ELSE 0 END) AS mobile
            FROM visitor_sessions s WHERE $w", $p) ?? [];
        $paid = $db->first("SELECT COUNT(*) AS n, COALESCE(SUM(o.grand_total), 0) AS revenue FROM visitor_sessions s JOIN orders o ON o.id = s.order_id WHERE $w AND " . self::PAID, $p) ?? [];
        $out = array_map(fn($v) => is_numeric($v) ? $v + 0 : 0, $t);
        $out['paid'] = (int) ($paid['n'] ?? 0);
        $out['revenue'] = (float) ($paid['revenue'] ?? 0);
        $s = max(1, (int) ($out['sessions'] ?? 0));
        $out['bounce_rate'] = round(($out['bounces'] ?? 0) / $s * 100, 1);
        $out['conversion'] = round($out['paid'] / $s * 100, 2);
        $out['mobile_rate'] = round(($out['mobile'] ?? 0) / $s * 100, 1);
        $out['pages_per_session'] = round(($out['pageviews'] ?? 0) / $s, 1);
        return $out;
    }

    /** Ziyaretten siparişe adım adım. @return list<array{label: string, n: int, rate: float, step: float}> */
    public function funnel(array $t): array
    {
        $steps = [['Siteye giren', (int) $t['sessions']], ['Ürün inceleyen', (int) $t['viewed']], ['Sepete ekleyen', (int) $t['carted']],
            ['Ödeme sayfasına geçen', (int) $t['checkout']], ['Sipariş oluşturan', (int) $t['ordered']], ['Ödemesi alınan', (int) $t['paid']]];
        $out = [];
        $first = max(1, $steps[0][1]);
        $prev = $first;
        foreach ($steps as [$label, $n]) {
            $out[] = ['label' => $label, 'n' => $n, 'rate' => round($n / $first * 100, 1), 'step' => round($n / max(1, $prev) * 100, 1)];
            $prev = $n;
        }
        return $out;
    }

    /** Günlük ziyaret / ziyaretçi / sipariş. @return list<array{day: string, sessions: int, visitors: int, ordered: int, carted: int}> */
    public function daily(string $from, string $to, array $filters = []): array
    {
        [$w, $p] = $this->where($from, $to, $filters);
        $rows = $this->app->db()->all("SELECT substr(s.started_at, 1, 10) AS day, COUNT(*) AS sessions, COUNT(DISTINCT s.visitor_id) AS visitors,
                SUM(CASE WHEN s.cart_adds > 0 THEN 1 ELSE 0 END) AS carted, SUM(CASE WHEN s.order_id > 0 THEN 1 ELSE 0 END) AS ordered
            FROM visitor_sessions s WHERE $w GROUP BY substr(s.started_at, 1, 10) ORDER BY day", $p);
        $by = array_column($rows, null, 'day');
        $out = [];
        for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
            $k = date('Y-m-d', $d);
            $r = $by[$k] ?? [];
            $out[] = ['day' => $k, 'sessions' => (int) ($r['sessions'] ?? 0), 'visitors' => (int) ($r['visitors'] ?? 0), 'carted' => (int) ($r['carted'] ?? 0), 'ordered' => (int) ($r['ordered'] ?? 0)];
        }
        return $out;
    }

    /** Saat ve haftanın günü dağılımı (reklam saatlerini ayarlamak için). @return array{hours: array<int, int>, weekdays: array<int, int>} */
    public function timing(string $from, string $to, array $filters = []): array
    {
        [$w, $p] = $this->where($from, $to, $filters);
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(1, 7, 0);
        foreach ($this->app->db()->all("SELECT s.started_at FROM visitor_sessions s WHERE $w", $p) as $r) {
            $ts = strtotime((string) $r['started_at']);
            $hours[(int) date('G', $ts)]++;
            $weekdays[(int) date('N', $ts)]++;
        }
        return ['hours' => $hours, 'weekdays' => $weekdays];
    }

    /**
     * Bir alana göre gruplanmış tablo.
     * @return list<array<string, mixed>>
     */
    public function breakdown(string $dim, string $from, string $to, array $filters = [], int $limit = 50): array
    {
        if (!isset(self::DIMENSIONS[$dim])) {
            return [];
        }
        [$w, $p] = $this->where($from, $to, $filters);
        $extra = $dim === 'source' ? ', MAX(s.medium) AS medium' : '';
        $rows = $this->app->db()->all("SELECT s.$dim AS label$extra, COUNT(*) AS sessions, COUNT(DISTINCT s.visitor_id) AS visitors, SUM(s.pageviews) AS pageviews,
                SUM(CASE WHEN s.pageviews <= 1 THEN 1 ELSE 0 END) AS bounces, AVG({$this->duration()}) AS avg_duration,
                SUM(CASE WHEN s.cart_adds > 0 THEN 1 ELSE 0 END) AS carted, SUM(CASE WHEN s.favorites > 0 THEN 1 ELSE 0 END) AS favorited,
                SUM(s.checkout) AS checkout, SUM(CASE WHEN s.order_id > 0 THEN 1 ELSE 0 END) AS ordered,
                SUM(CASE WHEN o.id IS NOT NULL THEN 1 ELSE 0 END) AS paid, COALESCE(SUM(o.grand_total), 0) AS revenue
            FROM visitor_sessions s LEFT JOIN orders o ON o.id = s.order_id AND " . self::PAID . "
            WHERE $w GROUP BY s.$dim ORDER BY sessions DESC LIMIT " . max(1, min(500, $limit)), $p);
        foreach ($rows as &$r) {
            $n = max(1, (int) $r['sessions']);
            $r['bounce_rate'] = round((int) $r['bounces'] / $n * 100, 1);
            $r['cart_rate'] = round((int) $r['carted'] / $n * 100, 1);
            $r['conversion'] = round((int) $r['paid'] / $n * 100, 2);
            $r['avg_duration'] = (int) round((float) $r['avg_duration']);
            if ($dim === 'medium') {
                $r['display'] = Classifier::mediumLabel((string) $r['label']);
            }
        }
        return $rows;
    }

    /**
     * Ürünler: görüntülenme, sepete ekleme, favori, sipariş.
     * @return list<array<string, mixed>>
     */
    public function products(string $from, string $to, string $sort = 'views', int $limit = 100): array
    {
        $p = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $rows = $this->app->db()->all("SELECT e.product_id,
                SUM(CASE WHEN e.type = 'view_item' THEN 1 ELSE 0 END) AS views,
                COUNT(DISTINCT CASE WHEN e.type = 'view_item' THEN e.session_id END) AS viewers,
                SUM(CASE WHEN e.type = 'add_to_cart' THEN e.qty ELSE 0 END) AS cart_qty,
                COUNT(DISTINCT CASE WHEN e.type = 'add_to_cart' THEN e.session_id END) AS carters,
                SUM(CASE WHEN e.type = 'remove_from_cart' THEN 1 ELSE 0 END) AS removed,
                SUM(CASE WHEN e.type = 'favorite_add' THEN 1 ELSE 0 END) AS favorites,
                SUM(CASE WHEN e.type = 'favorite_login' THEN 1 ELSE 0 END) AS favorite_login
            FROM visitor_events e WHERE e.created_at >= ? AND e.created_at <= ? AND e.product_id > 0
            GROUP BY e.product_id", $p);
        if (!$rows) {
            return [];
        }
        $ids = array_map(fn($r) => (int) $r['product_id'], $rows);
        $place = implode(',', array_fill(0, count($ids), '?'));
        $db = $this->app->db();
        $names = [];
        foreach ($db->all("SELECT id, name, slug, price, stock FROM products WHERE id IN ($place)", $ids) as $pr) {
            $names[(int) $pr['id']] = $pr;
        }
        // Bu ziyaretlerden gelen ödenmiş siparişlerdeki adet
        $sold = [];
        if ($db->tableExists('order_items')) {
            foreach ($db->all("SELECT oi.product_id, SUM(oi.qty) AS qty FROM visitor_sessions s JOIN orders o ON o.id = s.order_id AND " . self::PAID . "
                    JOIN order_items oi ON oi.order_id = o.id WHERE s.started_at >= ? AND s.started_at <= ? GROUP BY oi.product_id", $p) as $x) {
                $sold[(int) $x['product_id']] = (int) $x['qty'];
            }
        }
        foreach ($rows as &$r) {
            $id = (int) $r['product_id'];
            $r['name'] = (string) ($names[$id]['name'] ?? ('#' . $id . ' (silinmiş ürün)'));
            $r['slug'] = (string) ($names[$id]['slug'] ?? '');
            $r['price'] = (float) ($names[$id]['price'] ?? 0);
            $r['stock'] = (int) ($names[$id]['stock'] ?? 0);
            $r['sold'] = $sold[$id] ?? 0;
            $r['cart_rate'] = (int) $r['viewers'] > 0 ? round((int) $r['carters'] / (int) $r['viewers'] * 100, 1) : 0.0;
        }
        unset($r);
        $key = in_array($sort, ['views', 'cart_qty', 'favorites', 'sold', 'removed'], true) ? $sort : 'views';
        usort($rows, fn($a, $b) => [(int) $b[$key], (int) $b['views']] <=> [(int) $a[$key], (int) $a['views']]);
        return array_slice($rows, 0, $limit);
    }

    /** Çok bakılıp az sepete eklenen ürünler (fiyat, fotoğraf ya da açıklama gözden geçirilmeli). @return list<array<string, mixed>> */
    public function weakProducts(array $products, int $minViewers = 10): array
    {
        $out = array_values(array_filter($products, fn($r) => (int) $r['viewers'] >= $minViewers && $r['cart_rate'] < 3));
        usort($out, fn($a, $b) => (int) $b['viewers'] <=> (int) $a['viewers']);
        return array_slice($out, 0, 20);
    }

    /** En çok görüntülenen sayfalar. @return list<array{path: string, views: int, sessions: int}> */
    public function pages(string $from, string $to, int $limit = 50): array
    {
        return $this->app->db()->all("SELECT e.path, COUNT(*) AS views, COUNT(DISTINCT e.session_id) AS sessions FROM visitor_events e
            WHERE e.type = 'page_view' AND e.created_at >= ? AND e.created_at <= ? GROUP BY e.path ORDER BY views DESC LIMIT " . max(1, min(500, $limit)),
            [$from . ' 00:00:00', $to . ' 23:59:59']);
    }

    /** Sitede yapılan aramalar. @return list<array{term: string, n: int}> */
    public function searches(string $from, string $to, int $limit = 50): array
    {
        return $this->app->db()->all("SELECT e.meta AS term, COUNT(*) AS n, COUNT(DISTINCT e.session_id) AS sessions FROM visitor_events e
            WHERE e.type = 'search' AND e.meta <> '' AND e.created_at >= ? AND e.created_at <= ? GROUP BY e.meta ORDER BY n DESC LIMIT " . max(1, min(500, $limit)),
            [$from . ' 00:00:00', $to . ' 23:59:59']);
    }

    /** Ziyaret listesi (en yeni önce). @return array{rows: list<array<string, mixed>>, total: int} */
    public function sessions(string $from, string $to, array $filters = [], int $page = 1, int $per = 50): array
    {
        [$w, $p] = $this->where($from, $to, $filters);
        $db = $this->app->db();
        $total = (int) $db->value("SELECT COUNT(*) FROM visitor_sessions s WHERE $w", $p);
        $rows = $db->all("SELECT s.*, {$this->duration()} AS duration, o.number AS order_number, o.payment_status, c.first_name, c.last_name
            FROM visitor_sessions s LEFT JOIN orders o ON o.id = s.order_id LEFT JOIN customers c ON c.id = s.customer_id
            WHERE $w ORDER BY s.id DESC LIMIT " . $per . ' OFFSET ' . (max(1, $page) - 1) * $per, $p);
        return ['rows' => $rows, 'total' => $total];
    }

    /** Tek ziyaretin ayrıntısı ve aynı ziyaretçinin önceki ziyaretleri. @return array<string, mixed>|null */
    public function session(int $id): ?array
    {
        $db = $this->app->db();
        $s = $db->first("SELECT s.*, {$this->duration()} AS duration, o.number AS order_number, o.payment_status, o.status AS order_status, o.grand_total,
                c.first_name, c.last_name, c.email
            FROM visitor_sessions s LEFT JOIN orders o ON o.id = s.order_id LEFT JOIN customers c ON c.id = s.customer_id WHERE s.id = ?", [$id]);
        if (!$s) {
            return null;
        }
        $s['events'] = $db->all('SELECT e.*, p.name AS product_name, p.slug AS product_slug FROM visitor_events e LEFT JOIN products p ON p.id = e.product_id
            WHERE e.session_id = ? ORDER BY e.id', [$id]);
        $s['history'] = $db->all('SELECT id, started_at, source, medium, pageviews, cart_adds, order_id FROM visitor_sessions WHERE visitor_id = ? AND id <> ? ORDER BY id DESC LIMIT 20',
            [$s['visitor_id'], $id]);
        return $s;
    }

    /** Sepete ekleyip sipariş vermeden çıkan ziyaretlerde bırakılan ürünler. @return list<array<string, mixed>> */
    public function abandoned(string $from, string $to, int $limit = 30): array
    {
        return $this->app->db()->all("SELECT e.product_id, p.name, p.slug, COUNT(DISTINCT e.session_id) AS sessions, SUM(e.qty) AS qty, SUM(e.value) AS value
            FROM visitor_events e JOIN visitor_sessions s ON s.id = e.session_id LEFT JOIN products p ON p.id = e.product_id
            WHERE e.type = 'add_to_cart' AND s.order_id = 0 AND s.started_at >= ? AND s.started_at <= ?
            GROUP BY e.product_id, p.name, p.slug ORDER BY sessions DESC LIMIT " . max(1, min(200, $limit)), [$from . ' 00:00:00', $to . ' 23:59:59']);
    }

    /** Şu an sitede olanlar (son 5 dakikada hareket). */
    public function online(): int
    {
        return (int) $this->app->db()->value('SELECT COUNT(*) FROM visitor_sessions WHERE last_seen_at >= ?', [date('Y-m-d H:i:s', time() - 300)]);
    }
}
