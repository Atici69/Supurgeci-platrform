<?php
declare(strict_types=1);

namespace Sp\Modules\Growth;

use Sp\Core\App;
use Sp\Core\Http\Request;

/**
 * Satış ortaklığı. Ortak, sitenin herhangi bir adresine ?ref=KOD ekleyerek paylaşır.
 * Ziyaretçi belirlenen gün sayısı içinde sipariş verirse sipariş ortağa yazılır.
 * Komisyon KDV, kargo ve indirimler düşüldükten sonraki ürün tutarından hesaplanır, sipariş teslim edilince onaylanır,
 * iptal ya da iade olursa düşer. Ödemeyi yönetici kendisi yapar ve panelden "ödendi" işaretler.
 */
final class Affiliates
{
    public const COOKIE = 'sp_ref';
    public const STATUSES = ['pending' => 'Teslim bekleniyor', 'approved' => 'Onaylandı', 'paid' => 'Ödendi', 'cancelled' => 'İptal'];

    public function __construct(private App $app)
    {
    }

    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $code) ?? '');
    }

    /** @return array<string, mixed>|null */
    public function byCode(string $code): ?array
    {
        $code = self::normalize($code);
        return $code === '' ? null : $this->app->db()->first('SELECT * FROM affiliates WHERE code = ? AND active = 1', [$code]);
    }

    /** ?ref=KOD ile gelen ziyaretçiyi işaretler (oturum + çerez). */
    public function track(Request $r): void
    {
        $code = (string) ($r->query['ref'] ?? '');
        if ($code === '' || !($a = $this->byCode($code))) {
            return;
        }
        $session = $this->app->session();
        $current = (array) ($session->get('growth.ref') ?? []);
        if (($current['code'] ?? '') !== $a['code']) {
            $this->app->db()->query('UPDATE affiliates SET clicks = clicks + 1 WHERE id = ?', [$a['id']]);
        }
        $until = time() + max(1, (int) $a['cookie_days']) * 86400;
        $session->set('growth.ref', ['code' => $a['code'], 'until' => $until]);
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, $a['code'] . '.' . $until . '.' . $this->sign($a['code'] . '.' . $until),
                ['expires' => $until, 'path' => '/', 'secure' => $r->isSecure(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    /** Geçerli yönlendirme kodu (oturum, yoksa imzalı çerez). */
    public function currentCode(): string
    {
        $s = (array) ($this->app->session()->get('growth.ref') ?? []);
        if (!empty($s['code']) && (int) ($s['until'] ?? 0) > time()) {
            return (string) $s['code'];
        }
        $raw = (string) ($_COOKIE[self::COOKIE] ?? '');
        $parts = explode('.', $raw);
        if (count($parts) === 3 && (int) $parts[1] > time() && hash_equals($this->sign($parts[0] . '.' . $parts[1]), $parts[2])) {
            return self::normalize($parts[0]);
        }
        return '';
    }

    /** Sipariş oluşunca ortağa yazar. Ortak kendi siparişini kendine yazdıramaz (aynı e-posta). */
    public function attribute(int $orderId): void
    {
        $code = $this->currentCode();
        if ($code === '' || !($a = $this->byCode($code))) {
            return;
        }
        $db = $this->app->db();
        if ($db->value('SELECT id FROM affiliate_orders WHERE order_id = ?', [$orderId])) {
            return;
        }
        $o = $db->first('SELECT id, email, subtotal, discount_total, points_used FROM orders WHERE id = ?', [$orderId]);
        if (!$o || mb_strtolower((string) $o['email']) === mb_strtolower((string) $a['email'])) {
            return;
        }
        $base = $this->baseAmount($orderId, (float) $o['subtotal'], (float) $o['discount_total'] + (float) $o['points_used']);
        $db->insert('affiliate_orders', ['affiliate_id' => $a['id'], 'order_id' => $orderId, 'base_amount' => $base,
            'commission' => round($base * (float) $a['commission_percent'] / 100, 2), 'status' => 'pending', 'created_at' => $db->now(), 'updated_at' => $db->now()]);
    }

    /** Sipariş durumu değişince komisyon durumunu günceller. */
    public function orderStatus(int $orderId, string $status): void
    {
        $map = ['delivered' => 'approved', 'cancelled' => 'cancelled', 'refunded' => 'cancelled'];
        if (!isset($map[$status])) {
            return;
        }
        $db = $this->app->db();
        $db->query("UPDATE affiliate_orders SET status = ?, updated_at = ? WHERE order_id = ? AND status IN ('pending', 'approved')", [$map[$status], $db->now(), $orderId]);
    }

    /** @return array{orders: int, sales: float, pending: float, approved: float, paid: float} */
    public function stats(int $affiliateId): array
    {
        $out = ['orders' => 0, 'sales' => 0.0, 'pending' => 0.0, 'approved' => 0.0, 'paid' => 0.0];
        foreach ($this->app->db()->all("SELECT status, COUNT(*) AS n, SUM(base_amount) AS s, SUM(commission) AS c FROM affiliate_orders WHERE affiliate_id = ? GROUP BY status", [$affiliateId]) as $r) {
            if ($r['status'] !== 'cancelled') {
                $out['orders'] += (int) $r['n'];
                $out['sales'] += (float) $r['s'];
            }
            if (isset($out[$r['status']])) {
                $out[$r['status']] += (float) $r['c'];
            }
        }
        return $out;
    }

    /** KDV hariç, indirimler oransal düşülmüş ürün tutarı. */
    private function baseAmount(int $orderId, float $subtotal, float $discount): float
    {
        $net = 0.0;
        foreach ($this->app->db()->all('SELECT line_total, vat_rate FROM order_items WHERE order_id = ?', [$orderId]) as $i) {
            $net += (float) $i['line_total'] / (1 + (int) $i['vat_rate'] / 100);
        }
        $ratio = $subtotal > 0 ? max(0.0, ($subtotal - $discount) / $subtotal) : 0.0;
        return round($net * $ratio, 2);
    }

    private function sign(string $v): string
    {
        return substr(hash_hmac('sha256', $v, (string) $this->app->config->get('app.key', 'sp') . '|ref'), 0, 20);
    }
}
