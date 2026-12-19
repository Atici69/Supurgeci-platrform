<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;

final class Coupons
{
    public const TYPES = ['percent' => 'Yüzde indirim', 'fixed' => 'Tutar indirimi', 'free_shipping' => 'Ücretsiz kargo'];

    public function __construct(private App $app)
    {
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/', '', $code)), 'UTF-8');
    }

    public function find(string $code): ?array
    {
        $code = self::normalize($code);
        return $code === '' ? null : $this->app->db()->first('SELECT * FROM coupons WHERE code = ?', [$code]);
    }

    /**
     * Kupon sepete uygulanabilir mi, ne kadar indirim yapar?
     * @param list<array<string, mixed>> $items sepet satırları (product, qty, line)
     * @return array{ok: bool, amount: float, free_shipping: bool, message: string, coupon?: array}
     */
    public function evaluate(?array $c, array $items, float $subtotal, ?array $customer, string $email = ''): array
    {
        $no = fn(string $m) => ['ok' => false, 'amount' => 0.0, 'free_shipping' => false, 'message' => $m];
        if (!$c || !$c['active']) {
            return $no('Kupon kodu geçerli değil.');
        }
        $now = date('Y-m-d H:i:s');
        if ($c['starts_at'] && $c['starts_at'] > $now) {
            return $no('Bu kupon henüz başlamadı.');
        }
        if ($c['ends_at'] && $c['ends_at'] < $now) {
            return $no('Bu kuponun süresi doldu.');
        }
        if ((int) $c['usage_limit'] > 0 && (int) $c['used_count'] >= (int) $c['usage_limit']) {
            return $no('Bu kuponun kullanım hakkı doldu.');
        }
        $db = $this->app->db();
        $email = mb_strtolower(trim($email !== '' ? $email : (string) ($customer['email'] ?? '')));
        if ((int) $c['per_customer'] > 0 && ($customer || $email !== '')) {
            $used = (int) $db->value('SELECT COUNT(*) FROM coupon_uses WHERE coupon_id = ? AND (customer_id = ? OR email = ?)', [$c['id'], (int) ($customer['id'] ?? -1), $email]);
            if ($used >= (int) $c['per_customer']) {
                return $no('Bu kuponu daha önce kullandınız.');
            }
        }
        if ($c['first_order_only']) {
            if (!$customer && $email === '') {
                return $no('Bu kupon ilk siparişe özel; giriş yapın ya da e-posta adresinizi yazın.');
            }
            $prev = (int) $db->value("SELECT COUNT(*) FROM orders WHERE (customer_id = ? OR email = ?) AND payment_status = 'paid'", [(int) ($customer['id'] ?? -1), $email]);
            if ($prev > 0) {
                return $no('Bu kupon yalnızca ilk siparişte geçerli.');
            }
        }
        // kapsam: kategori / marka
        $cats = array_filter(array_map('intval', explode(',', (string) $c['category_ids'])));
        $brands = array_filter(array_map('intval', explode(',', (string) $c['brand_ids'])));
        $base = 0.0;
        $catalog = $this->app->container->get('catalog');
        foreach ($items as $i) {
            $p = $i['product'];
            $ok = true;
            if ($cats) {
                $ids = array_merge([(int) $p['category_id']], array_map('intval', array_column($catalog->categoryPath((int) $p['category_id']), 'id')));
                $ok = (bool) array_intersect($cats, $ids);
            }
            if ($ok && $brands) {
                $ok = in_array((int) $p['brand_id'], $brands, true);
            }
            if ($ok) {
                $base += (float) $i['line'];
            }
        }
        if ($base <= 0) {
            return $no('Sepetinizde bu kuponun geçerli olduğu ürün yok.');
        }
        if ((float) $c['min_total'] > 0 && $subtotal < (float) $c['min_total']) {
            return $no('Bu kupon ' . money((float) $c['min_total']) . ' ve üzeri alışverişte geçerli.');
        }
        $amount = match ($c['type']) {
            'percent' => $base * min(100, (float) $c['value']) / 100,
            'fixed' => min($base, (float) $c['value']),
            default => 0.0,
        };
        if ((float) $c['max_discount'] > 0) {
            $amount = min($amount, (float) $c['max_discount']);
        }
        return ['ok' => true, 'amount' => round($amount, 2), 'free_shipping' => $c['type'] === 'free_shipping', 'message' => '', 'coupon' => $c];
    }

    /** Sipariş oluşunca kullanımı kaydeder. */
    public function recordUse(int $orderId): void
    {
        $db = $this->app->db();
        $o = $db->first('SELECT id, coupon_code, customer_id, email, discount_total FROM orders WHERE id = ?', [$orderId]);
        if (!$o || $o['coupon_code'] === '') {
            return;
        }
        $c = $this->find((string) $o['coupon_code']);
        if (!$c || $db->value('SELECT id FROM coupon_uses WHERE order_id = ?', [$orderId])) {
            return;
        }
        $db->insert('coupon_uses', ['coupon_id' => $c['id'], 'order_id' => $orderId, 'customer_id' => (int) $o['customer_id'], 'email' => mb_strtolower((string) $o['email']),
            'amount' => (float) $o['discount_total'], 'created_at' => $db->now()]);
        $db->query('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?', [$c['id']]);
    }

    /** İptal edilen siparişin kullanımını geri alır. */
    public function releaseUse(int $orderId): void
    {
        $db = $this->app->db();
        $u = $db->first('SELECT * FROM coupon_uses WHERE order_id = ?', [$orderId]);
        if ($u) {
            $db->delete('coupon_uses', ['id' => $u['id']]);
            $db->query('UPDATE coupons SET used_count = CASE WHEN used_count > 0 THEN used_count - 1 ELSE 0 END WHERE id = ?', [$u['coupon_id']]);
        }
    }
}
