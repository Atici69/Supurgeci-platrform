<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Core\Support\Activity;
use Sp\Modules\Shop\Payment\PaymentResult;

/** Sipariş oluşturma, durum geçişleri, stok ve puan hareketleri, bildirimler. */
final class Orders
{
    public const STATUSES = [
        'pending' => 'Ödeme bekleniyor', 'processing' => 'Hazırlanıyor', 'shipped' => 'Kargoya verildi', 'delivered' => 'Teslim edildi',
        'completed' => 'Tamamlandı', 'cancelled' => 'İptal edildi', 'refunded' => 'İade edildi',
    ];
    public const PAYMENT_STATUSES = ['unpaid' => 'Ödenmedi', 'paid' => 'Ödendi', 'failed' => 'Başarısız', 'refunded' => 'İade edildi', 'partially_refunded' => 'Kısmi iade'];
    /** Müşteriye e-posta giden durumlar */
    public const NOTIFY = ['processing', 'shipped', 'delivered', 'cancelled', 'refunded'];

    public function __construct(private App $app)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->hydrate($this->app->db()->first('SELECT * FROM orders WHERE id = ?', [$id]));
    }

    /** @return array<string, mixed>|null */
    public function findByNumber(string $number): ?array
    {
        return $this->hydrate($this->app->db()->first('SELECT * FROM orders WHERE number = ?', [strtoupper(trim($number))]));
    }

    /** @return array<string, mixed>|null */
    public function findByToken(string $token): ?array
    {
        return preg_match('/^[a-f0-9]{40}$/', $token) ? $this->hydrate($this->app->db()->first('SELECT * FROM orders WHERE track_token = ?', [$token])) : null;
    }

    /** @param array<string, mixed>|null $o @return array<string, mixed>|null */
    private function hydrate(?array $o): ?array
    {
        if (!$o) {
            return null;
        }
        $o['items'] = $this->app->db()->all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']]);
        $o['history'] = $this->app->db()->all('SELECT h.*, u.name AS user_name FROM order_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.order_id = ? ORDER BY h.id', [$o['id']]);
        $o['shipping'] = json_decode((string) $o['shipping_address'], true) ?: [];
        $o['billing'] = json_decode((string) $o['billing_address'], true) ?: [];
        $o['status_label'] = self::STATUSES[$o['status']] ?? $o['status'];
        $o['payment_label'] = self::PAYMENT_STATUSES[$o['payment_status']] ?? $o['payment_status'];
        $g = $this->app->container->get('payments')->get((string) $o['payment_method']);
        $o['payment_method_label'] = $g ? $g->label() : (string) $o['payment_method'];
        $o['tracking_url'] = (string) $this->app->events()->filter('shop.tracking_url', '', ['order' => $o]);
        $o['carrier_label'] = (string) $this->app->events()->filter('shop.carrier_label', (string) $o['carrier'], ['code' => (string) $o['carrier']]);
        return $o;
    }

    /**
     * Sepetten sipariş oluştur. Stok bu anda düşülür; ödenmeyen kartlı siparişler süre sonunda iptal edilip stok geri eklenir.
     * @param array<string, mixed> $data email, phone, shipping (adres), billing (adres), note, payment, ip, user_agent
     * @return array<string, mixed>|string sipariş ya da hata
     */
    public function createFromCart(Cart $cart, array $data, ?array $customer): array|string
    {
        $items = $cart->items();
        if (!$items) {
            return 'Sepetiniz boş.';
        }
        foreach ($items as $i) {
            if ($i['problem'] !== '') {
                return $i['name'] . ': ' . $i['problem'] . ' Sepetinizi güncelleyip tekrar deneyin.';
            }
        }
        $gateway = $this->app->container->get('payments')->get((string) $data['payment']);
        if (!$gateway || !$gateway->enabled($this->app)) {
            return 'Lütfen bir ödeme yöntemi seçin.';
        }
        $t = $cart->totals($items, $gateway->code(), $customer);
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        try {
            $order = $db->transaction(function () use ($db, $catalog, $items, $t, $data, $customer, $gateway, $cart) {
                // stok son kontrol ve düşüm (aynı anda iki sipariş aynı son ürünü alamasın)
                foreach ($items as $i) {
                    $p = $catalog->find((int) $i['product']['id']);
                    $v = null;
                    foreach ($p['variants'] as $vv) {
                        if ((int) $vv['id'] === (int) ($i['variant']['id'] ?? 0)) {
                            $v = $vv;
                        }
                    }
                    if (!\Sp\Modules\Catalog\Catalog::inStock($p, $v, $i['qty'])) {
                        throw new \RuntimeException($i['name'] . ' için yeterli stok kalmadı.');
                    }
                }
                $ship = $data['shipping'];
                $token = bin2hex(random_bytes(20));
                $id = $db->insert('orders', [
                    'number' => 'TMP' . bin2hex(random_bytes(6)), 'track_token' => $token, 'customer_id' => (int) ($customer['id'] ?? 0),
                    'email' => mb_strtolower(trim((string) $data['email'])), 'phone' => (string) $ship['phone'], 'customer_name' => (string) $ship['full_name'],
                    'status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => $gateway->code(), 'payment_ref' => '', 'payment_data' => '',
                    'installments' => 1, 'shipping_method' => 'standard', 'carrier' => '', 'tracking_number' => '',
                    'subtotal' => $t['subtotal'], 'discount_total' => $t['discount_total'], 'shipping_total' => $t['shipping'], 'fee_total' => $t['payment_fee'],
                    'tax_total' => $t['tax'], 'grand_total' => $t['grand'], 'currency' => 'TRY',
                    'coupon_code' => (string) ($cart->row()['coupon_code'] ?? ''), 'points_used' => $t['points'], 'points_earned' => 0,
                    'shipping_address' => json_encode($ship, JSON_UNESCAPED_UNICODE), 'billing_address' => json_encode($data['billing'] ?? $ship, JSON_UNESCAPED_UNICODE),
                    'customer_note' => mb_substr((string) ($data['note'] ?? ''), 0, 1000), 'admin_note' => '',
                    'ip' => (string) ($data['ip'] ?? ''), 'user_agent' => mb_substr((string) ($data['user_agent'] ?? ''), 0, 255), 'stock_restored' => 0,
                    'created_at' => $db->now(), 'updated_at' => $db->now(),
                ]);
                $number = strtoupper(setting('shop.order_prefix', 'SPG')) . (100000 + $id);
                $db->update('orders', ['number' => $number], ['id' => $id]);
                foreach ($items as $i) {
                    $db->insert('order_items', ['order_id' => $id, 'product_id' => (int) $i['product']['id'], 'variant_id' => (int) ($i['variant']['id'] ?? 0),
                        'sku' => (string) $i['sku'], 'name' => (string) $i['name'], 'variant_label' => (string) $i['variant_label'], 'unit_price' => $i['price'],
                        'qty' => $i['qty'], 'vat_rate' => $i['vat_rate'], 'line_total' => $i['line'], 'image' => (string) $i['image'],
                        'unit_cost' => (float) ($i['product']['cost'] ?? 0)] + (!empty($i['custom']) ? ['custom' => (string) json_encode($i['custom'], JSON_UNESCAPED_UNICODE)] : []));
                    $catalog->adjustStock((int) $i['product']['id'], -$i['qty'], ((int) ($i['variant']['id'] ?? 0)) ?: null, "Sipariş $number");
                    $db->query('UPDATE products SET sold_count = sold_count + ? WHERE id = ?', [$i['qty'], (int) $i['product']['id']]);
                }
                if ($t['points'] > 0 && $customer) {
                    $this->app->container->get('customers')->addPoints((int) $customer['id'], -$t['points'], "$number siparişinde kullanıldı", $id);
                }
                $this->history($id, 'pending', 'Sipariş oluşturuldu (' . $gateway->label() . ').');
                return $this->find($id);
            });
        } catch (\RuntimeException $e) {
            return $e->getMessage() . ' Sepetinizi kontrol edin.';
        }
        $cart->clear();
        $this->app->events()->dispatch('order.created', ['id' => $order['id'], 'number' => $order['number'], 'total' => $order['grand_total']]);
        if (!$gateway->online()) {
            // çevrim dışı yöntemler: sipariş alındı e-postası şimdi; kartlı ödemede ödeme onayında gider
            $this->notifyPlaced($order);
        }
        return $order;
    }

    public function history(int $orderId, string $status, string $note, bool $notified = false, int $userId = 0): void
    {
        $this->app->db()->insert('order_history', ['order_id' => $orderId, 'status' => $status, 'note' => mb_substr($note, 0, 2000),
            'notified' => $notified ? 1 : 0, 'user_id' => $userId, 'created_at' => $this->app->db()->now()]);
    }

    /**
     * Sağlayıcıdan gelen doğrulanmış sonucu uygula (aynı sonuç ikinci kez gelirse yok sayılır).
     * Tutar sipariş tutarıyla uyuşmazsa sipariş onaylanmaz, yönetime not düşülür.
     */
    public function applyPayment(PaymentResult $res): ?array
    {
        $o = $this->findByNumber($res->orderNumber);
        if (!$o) {
            $this->app->logger()->log('warning', 'Ödeme bildirimi: sipariş bulunamadı', ['number' => $res->orderNumber], 'payment');
            return null;
        }
        if ($o['payment_status'] === 'paid') {
            return $o;
        }
        $db = $this->app->db();
        if (!$res->success) {
            $db->update('orders', ['payment_status' => 'failed', 'updated_at' => $db->now()], ['id' => $o['id']]);
            $this->history((int) $o['id'], $o['status'], 'Ödeme başarısız: ' . ($res->message ?: 'sağlayıcı reddetti') . '.');
            return $this->find((int) $o['id']);
        }
        if ($res->amount > 0 && abs($res->amount - (float) $o['grand_total']) > 0.05) {
            $this->history((int) $o['id'], $o['status'], sprintf('Ödeme tutarı uyuşmuyor: sağlayıcı %s, sipariş %s. Sipariş onaylanmadı, kontrol edin.',
                money($res->amount), money((float) $o['grand_total'])));
            $this->app->logger()->log('error', 'Ödeme tutarı uyuşmuyor', ['number' => $o['number'], 'paid' => $res->amount, 'total' => $o['grand_total']], 'payment');
            return $this->find((int) $o['id']);
        }
        $db->update('orders', ['payment_status' => 'paid', 'status' => $o['status'] === 'pending' ? 'processing' : $o['status'],
            'payment_ref' => mb_substr($res->ref, 0, 120), 'payment_data' => json_encode($res->data, JSON_UNESCAPED_UNICODE),
            'installments' => max(1, $res->installments), 'paid_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $o['id']]);
        $this->history((int) $o['id'], 'processing', 'Ödeme alındı' . ($res->ref !== '' ? ' (işlem no: ' . $res->ref . ')' : '') . '.');
        $o = $this->find((int) $o['id']);
        $this->app->events()->dispatch('order.paid', ['id' => $o['id'], 'number' => $o['number'], 'total' => $o['grand_total']]);
        $this->notifyPlaced($o);
        return $o;
    }

    /** Yönetimden ödeme onayı (ör. sağlayıcı panelinden kontrol edilen ödeme). */
    public function markPaid(int $id, int $userId, string $ref = ''): void
    {
        $o = $this->find($id);
        if (!$o || $o['payment_status'] === 'paid') {
            return;
        }
        $db = $this->app->db();
        $db->update('orders', ['payment_status' => 'paid', 'payment_ref' => mb_substr($ref, 0, 120), 'paid_at' => $db->now(), 'updated_at' => $db->now(),
            'status' => $o['status'] === 'pending' ? 'processing' : $o['status']], ['id' => $id]);
        $this->history($id, $o['status'] === 'pending' ? 'processing' : $o['status'], 'Ödeme yönetimden onaylandı.' . ($ref ? " ($ref)" : ''), false, $userId);
        $this->app->events()->dispatch('order.paid', ['id' => $id, 'number' => $o['number'], 'total' => $o['grand_total']]);
        Activity::log('order.paid', 'order', $id);
        if ($o['status'] === 'pending') {
            $this->notifyStatus($this->find($id), 'processing', '');
        }
    }

    /**
     * Durum değiştir. İptal ve iadede stok geri eklenir (bir kez), teslimde puan kazandırılır.
     */
    public function setStatus(int $id, string $status, string $note = '', bool $notify = true, int $userId = 0, array $extra = []): ?string
    {
        $o = $this->find($id);
        if (!$o || !isset(self::STATUSES[$status])) {
            return 'Geçersiz durum.';
        }
        $db = $this->app->db();
        $upd = ['status' => $status, 'updated_at' => $db->now()];
        foreach (['carrier', 'tracking_number', 'admin_note'] as $k) {
            if (array_key_exists($k, $extra)) {
                $upd[$k] = mb_substr((string) $extra[$k], 0, $k === 'admin_note' ? 5000 : 80);
            }
        }
        if ($status === 'shipped' && !$o['shipped_at']) {
            $upd['shipped_at'] = $db->now();
        }
        if ($status === 'delivered' && !$o['delivered_at']) {
            $upd['delivered_at'] = $db->now();
        }
        if (in_array($status, ['cancelled', 'refunded'], true)) {
            $upd['cancelled_at'] = $o['cancelled_at'] ?: $db->now();
            if ($status === 'refunded' && $o['payment_status'] === 'paid') {
                $upd['payment_status'] = 'refunded';
            }
        }
        $db->update('orders', $upd, ['id' => $id]);
        if (in_array($status, ['cancelled', 'refunded'], true)) {
            $this->restoreStock($o);
        }
        if (in_array($status, ['delivered', 'completed'], true)) {
            $this->earnPoints($this->find($id));
        }
        $changed = $status !== $o['status'];
        $send = $notify && $changed && in_array($status, self::NOTIFY, true);
        if ($changed || $note !== '') {
            $this->history($id, $status, $note !== '' ? $note : 'Durum: ' . self::STATUSES[$status] . '.', $send, $userId);
        }
        if ($changed) {
            $this->app->events()->dispatch('order.status_changed', ['id' => $id, 'number' => $o['number'], 'from' => $o['status'], 'to' => $status]);
            if ($status === 'cancelled') {
                $this->app->events()->dispatch('order.cancelled', ['id' => $id, 'number' => $o['number']]);
            }
            if ($status === 'refunded') {
                $this->app->events()->dispatch('order.refunded', ['id' => $id, 'number' => $o['number']]);
            }
        }
        if ($send) {
            $this->notifyStatus($this->find($id), $status, $note);
        }
        return null;
    }

    /** @param array<string, mixed> $o */
    private function restoreStock(array $o): void
    {
        if ($o['stock_restored']) {
            return;
        }
        $catalog = $this->app->container->get('catalog');
        foreach ($o['items'] as $i) {
            if ((int) $i['product_id'] && $this->app->db()->value('SELECT id FROM products WHERE id = ?', [$i['product_id']])) {
                $catalog->adjustStock((int) $i['product_id'], (int) $i['qty'], ((int) $i['variant_id']) ?: null, 'İptal ' . $o['number']);
                $this->app->db()->query('UPDATE products SET sold_count = CASE WHEN sold_count >= ? THEN sold_count - ? ELSE 0 END WHERE id = ?', [$i['qty'], $i['qty'], $i['product_id']]);
            }
        }
        $this->app->db()->update('orders', ['stock_restored' => 1], ['id' => $o['id']]);
        // kullanılan puanı iade et
        if ((int) $o['points_used'] > 0 && (int) $o['customer_id']) {
            $this->app->container->get('customers')->addPoints((int) $o['customer_id'], (int) $o['points_used'], $o['number'] . ' iptal: kullanılan puan iade', (int) $o['id']);
        }
    }

    /** @param array<string, mixed>|null $o */
    private function earnPoints(?array $o): void
    {
        if (!$o || (int) $o['points_earned'] > 0 || !(int) $o['customer_id'] || setting('shop.points_enabled', '1') !== '1') {
            return;
        }
        $pct = (float) $this->app->events()->filter('shop.points_percent', (float) setting('shop.points_percent', '1'), ['customer_id' => (int) $o['customer_id'], 'order' => $o]);
        $base = (float) $o['subtotal'] - (float) $o['discount_total'] - (int) $o['points_used'];
        $earn = (int) floor(max(0, $base) * $pct / 100);
        if ($earn > 0) {
            $this->app->db()->update('orders', ['points_earned' => $earn], ['id' => $o['id']]);
            $this->app->container->get('customers')->addPoints((int) $o['customer_id'], $earn, $o['number'] . ' siparişinden kazanıldı', (int) $o['id']);
        }
    }

    /** @param array<string, mixed> $o */
    public function notifyPlaced(array $o): void
    {
        $mail = $this->app->container->get('shop.mail');
        $mail->send($o['email'], 'Siparişiniz alındı: ' . $o['number'], 'order-placed', ['o' => $o]);
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $mail->send($admin, 'Yeni sipariş: ' . $o['number'] . ' · ' . money((float) $o['grand_total']), 'admin-new-order', ['o' => $o]);
        }
    }

    /** @param array<string, mixed>|null $o */
    public function notifyStatus(?array $o, string $status, string $note): void
    {
        if ($o) {
            $this->app->container->get('shop.mail')->send($o['email'], 'Siparişiniz ' . mb_strtolower(self::STATUSES[$status]) . ': ' . $o['number'], 'order-status',
                ['o' => $o, 'status' => $status, 'note' => $note]);
        }
    }

    /** Süresi dolan ödenmemiş kartlı siparişleri iptal et (zamanlanmış görev). */
    public function cancelExpired(): int
    {
        $hours = max(1, (int) setting('shop.unpaid_cancel_hours', '2'));
        $online = array_keys(array_filter($this->app->container->get('payments')->all(), fn($g) => $g->online()));
        if (!$online) {
            return 0;
        }
        $in = implode(',', array_map(fn($c) => $this->app->db()->pdo()->quote($c), $online));
        $rows = $this->app->db()->all("SELECT id FROM orders WHERE status = 'pending' AND payment_status != 'paid' AND payment_method IN ($in) AND created_at < ?",
            [date('Y-m-d H:i:s', time() - $hours * 3600)]);
        foreach ($rows as $r) {
            $this->setStatus((int) $r['id'], 'cancelled', "Ödeme $hours saat içinde tamamlanmadığı için iptal edildi, stok geri eklendi.", false);
        }
        return count($rows);
    }
}
