<?php
declare(strict_types=1);

namespace Sp\Modules\Crm;

use Sp\Core\App;

/**
 * Müşteri segmentleri: son sipariş zamanı, sipariş sayısı ve harcamaya (RFM) göre, her açılışta güncel hesaplanır.
 * Yalnızca tamamlanmış sayılabilecek siparişler hesaba girer (bekleyen, iptal, iade hariç).
 */
final class Segments
{
    public const LIST = [
        'all' => ['Tüm üyeler', 'Aktif bütün üye müşteriler'],
        'new' => ['Yeni müşteriler', 'İlk siparişini son 30 günde veren'],
        'loyal' => ['Sadık müşteriler', 'Son 12 ayda 3 ya da daha fazla sipariş veren'],
        'top' => ['En çok harcayanlar', 'Son 12 ayda harcaması eşiğin üstünde olan (ayar: crm.top_spend, varsayılan 10.000 TL)'],
        'at_risk' => ['Kaybedilmek üzere', 'En az 2 siparişi olan, son siparişinin üzerinden 90-180 gün geçmiş'],
        'lost' => ['Kayıp müşteriler', 'Son siparişinin üzerinden 180 günden fazla geçmiş'],
        'never' => ['Hiç sipariş vermeyenler', 'Üye olmuş ama hiç sipariş vermemiş'],
    ];

    private const DONE = "('processing', 'shipped', 'delivered', 'completed')";

    public function __construct(private App $app)
    {
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $out = [];
        foreach (array_keys(self::LIST) as $code) {
            $out[$code] = count($this->ids($code));
        }
        return $out;
    }

    /** @return list<int> müşteri numaraları */
    public function ids(string $code): array
    {
        $db = $this->app->db();
        $now = time();
        $d = fn(int $days) => date('Y-m-d H:i:s', $now - $days * 86400);
        $stats = "SELECT customer_id, COUNT(*) AS n, MIN(created_at) AS first_at, MAX(created_at) AS last_at,
                SUM(CASE WHEN created_at >= :y THEN grand_total ELSE 0 END) AS spend_y,
                SUM(CASE WHEN created_at >= :y2 THEN 1 ELSE 0 END) AS n_y
            FROM orders WHERE customer_id > 0 AND status IN " . self::DONE . " GROUP BY customer_id";
        $p = ['y' => $d(365), 'y2' => $d(365)];
        $sql = match ($code) {
            'all' => 'SELECT id AS customer_id FROM customers WHERE active = 1',
            'new' => "SELECT customer_id FROM ($stats) s WHERE n = 1 AND first_at >= :a",
            'loyal' => "SELECT customer_id FROM ($stats) s WHERE n_y >= 3",
            'top' => "SELECT customer_id FROM ($stats) s WHERE spend_y >= CAST(:a AS DECIMAL(12,2))",
            'at_risk' => "SELECT customer_id FROM ($stats) s WHERE n >= 2 AND last_at < :a AND last_at >= :b",
            'lost' => "SELECT customer_id FROM ($stats) s WHERE last_at < :a",
            'never' => 'SELECT c.id AS customer_id FROM customers c WHERE c.active = 1 AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.customer_id = c.id AND o.status IN ' . self::DONE . ')',
            default => null,
        };
        if ($sql === null) {
            return [];
        }
        $params = match ($code) {
            'all', 'never' => [],
            'new' => $p + ['a' => $d(30)],
            'loyal' => $p,
            'top' => $p + ['a' => (float) setting('crm.top_spend', '10000')],
            'at_risk' => $p + ['a' => $d(90), 'b' => $d(180)],
            'lost' => $p + ['a' => $d(180)],
        };
        $ids = array_map('intval', array_column($db->all($sql, $params), 'customer_id'));
        if ($code !== 'all' && $code !== 'never' && $ids) {
            // pasif üyeleri çıkar
            $ids = array_map('intval', array_column($db->all('SELECT id FROM customers WHERE active = 1 AND id IN (' . implode(',', $ids) . ')'), 'id'));
        }
        return $ids;
    }

    /** @return list<array<string, mixed>> */
    public function members(string $code, int $limit = 500): array
    {
        $ids = array_slice($this->ids($code), 0, max(1, $limit));
        if (!$ids) {
            return [];
        }
        return $this->app->db()->all('SELECT c.id, c.first_name, c.last_name, c.email, c.phone, c.points, c.created_at,
                (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status IN ' . self::DONE . ') AS orders,
                (SELECT COALESCE(SUM(grand_total), 0) FROM orders o WHERE o.customer_id = c.id AND o.status IN ' . self::DONE . ') AS spend,
                (SELECT MAX(created_at) FROM orders o WHERE o.customer_id = c.id AND o.status IN ' . self::DONE . ') AS last_order
            FROM customers c WHERE c.id IN (' . implode(',', $ids) . ') ORDER BY spend DESC, c.id DESC');
    }
}
