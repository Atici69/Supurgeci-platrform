<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;

/** Stok ve fiyat alarmı: müşteri e-postasını bırakır, ürün stoğa girince ya da fiyatı düşünce bir kez haber verilir. */
final class Alerts
{
    public function __construct(private App $app)
    {
    }

    /** @return string|null hata */
    public function subscribe(int $productId, string $email, string $type): ?string
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Geçerli bir e-posta adresi yazın.';
        }
        if (!in_array($type, ['stock', 'price'], true)) {
            return 'Geçersiz istek.';
        }
        $db = $this->app->db();
        $p = $db->first('SELECT id, price FROM products WHERE id = ? AND active = 1', [$productId]);
        if (!$p) {
            return 'Ürün bulunamadı.';
        }
        $existing = $db->value('SELECT id FROM product_alerts WHERE product_id = ? AND email = ? AND type = ? AND notified_at IS NULL', [$productId, $email, $type]);
        if (!$existing) {
            $db->insert('product_alerts', ['product_id' => $productId, 'email' => $email, 'type' => $type, 'price_at' => (float) $p['price'],
                'token' => bin2hex(random_bytes(20)), 'created_at' => $db->now()]);
        }
        return null;
    }

    public function unsubscribe(string $token): bool
    {
        return $this->app->db()->query('DELETE FROM product_alerts WHERE token = ?', [$token])->rowCount() > 0;
    }

    /** Ürün değişince bekleyen alarmları kontrol eder. @return int gönderilen */
    public function check(int $productId): int
    {
        $db = $this->app->db();
        $p = $db->first('SELECT * FROM products WHERE id = ? AND active = 1', [$productId]);
        if (!$p) {
            return 0;
        }
        $inStock = !$p['track_stock'] || (int) $p['stock'] > 0;
        $sent = 0;
        foreach ($db->all('SELECT * FROM product_alerts WHERE product_id = ? AND notified_at IS NULL LIMIT 500', [$productId]) as $a) {
            $fire = ($a['type'] === 'stock' && $inStock) || ($a['type'] === 'price' && (float) $p['price'] < (float) $a['price_at'] - 0.009 && $inStock);
            if (!$fire) {
                continue;
            }
            $subject = $a['type'] === 'stock' ? 'Beklediğiniz ürün stokta: ' . $p['name'] : 'Fiyatı düştü: ' . $p['name'];
            try {
                $view = $this->app->view();
                $body = $view->render('marketing::mail/alert', ['a' => $a, 'p' => $p, 'url' => \Sp\Modules\Catalog\Catalog::productUrl($p)]);
                $html = $view->render('shop::mail/layout', ['subject' => $subject, 'body' => $body]);
                $this->app->mailer()->send((string) $a['email'], $subject . ' | ' . setting('site.name', 'Süpürgeci'), $html, setting('site.email'));
                $db->update('product_alerts', ['notified_at' => $db->now()], ['id' => $a['id']]);
                $sent++;
            } catch (\Throwable $e) {
                $this->app->logger()->log('error', 'Alarm e-postası gönderilemedi: ' . $e->getMessage(), ['alert' => $a['id']], 'mail');
            }
        }
        return $sent;
    }
}
