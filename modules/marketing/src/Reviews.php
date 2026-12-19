<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;

final class Reviews
{
    public function __construct(private App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function approved(int $productId, int $limit = 50): array
    {
        return $this->app->db()->all("SELECT * FROM product_reviews WHERE product_id = ? AND status = 'approved' ORDER BY verified DESC, id DESC LIMIT " . (int) $limit, [$productId]);
    }

    /** @return string|null hata */
    public function add(int $productId, ?array $customer, array $d, string $ip = ''): ?string
    {
        $rating = (int) ($d['rating'] ?? 0);
        $body = trim(strip_tags((string) ($d['body'] ?? '')));
        $name = trim(strip_tags((string) ($d['name'] ?? ($customer['name'] ?? ''))));
        if ($rating < 1 || $rating > 5) {
            return 'Lütfen 1 ile 5 arasında puan verin.';
        }
        if (mb_strlen($body) < 10) {
            return 'Yorumunuz en az 10 karakter olmalı.';
        }
        if (!$customer && setting('marketing.reviews_guest', '0') !== '1') {
            return 'Yorum yazmak için giriş yapın.';
        }
        $db = $this->app->db();
        if ($customer && $db->value('SELECT id FROM product_reviews WHERE product_id = ? AND customer_id = ?', [$productId, (int) $customer['id']])) {
            return 'Bu ürüne daha önce yorum yazdınız.';
        }
        $verified = $customer ? (bool) $db->value("SELECT oi.id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = ? AND o.customer_id = ?
            AND o.payment_status = 'paid' AND o.status NOT IN ('cancelled', 'refunded') LIMIT 1", [$productId, (int) $customer['id']]) : false;
        $auto = setting('marketing.reviews_auto_approve', '0') === '1' && $verified;
        $now = $db->now();
        $db->insert('product_reviews', ['product_id' => $productId, 'customer_id' => (int) ($customer['id'] ?? 0), 'name' => mb_substr($name !== '' ? $name : 'Müşteri', 0, 120),
            'rating' => $rating, 'title' => mb_substr(trim(strip_tags((string) ($d['title'] ?? ''))), 0, 150), 'body' => mb_substr($body, 0, 3000),
            'status' => $auto ? 'approved' : 'pending', 'verified' => $verified ? 1 : 0, 'reply' => '', 'ip' => mb_substr($ip, 0, 45), 'created_at' => $now, 'updated_at' => $now]);
        if ($auto) {
            $this->refresh($productId);
        }
        return null;
    }

    public function setStatus(int $id, string $status, string $reply = ''): void
    {
        $db = $this->app->db();
        $r = $db->first('SELECT * FROM product_reviews WHERE id = ?', [$id]);
        if (!$r || !in_array($status, ['approved', 'rejected', 'pending'], true)) {
            return;
        }
        $db->update('product_reviews', ['status' => $status, 'reply' => mb_substr(trim($reply), 0, 2000), 'updated_at' => $db->now()], ['id' => $id]);
        $this->refresh((int) $r['product_id']);
    }

    /** Ürünün yıldız ortalaması ve yorum sayısı */
    public function refresh(int $productId): void
    {
        $db = $this->app->db();
        $row = $db->first("SELECT COUNT(*) AS n, COALESCE(AVG(rating), 0) AS avg FROM product_reviews WHERE product_id = ? AND status = 'approved'", [$productId]);
        $db->query('UPDATE products SET review_count = ?, rating = ? WHERE id = ?', [(int) $row['n'], round((float) $row['avg'], 2), $productId]);
        $this->app->container->get('catalog')->flush();
    }
}
