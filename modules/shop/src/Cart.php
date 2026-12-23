<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\App;
use Sp\Modules\Catalog\Catalog;

/**
 * Sepet. Oturuma bağlı bir anahtar (token) ile veritabanında tutulur; üye girişinde müşteriye bağlanır.
 * Tutarlar KDV dahildir.
 */
final class Cart
{
    private ?array $row = null;

    public function __construct(private App $app)
    {
    }

    private function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    /** Var olan sepet (yoksa null; boş sepet için kayıt açılmaz). @return array<string, mixed>|null */
    public function row(bool $create = false): ?array
    {
        if ($this->row !== null) {
            return $this->row;
        }
        $db = $this->app->db();
        $token = (string) $this->app->session()->get('shop.cart');
        if ($token !== '') {
            $this->row = $db->first('SELECT * FROM carts WHERE token = ?', [$token]);
        }
        if (!$this->row && ($cid = (int) $this->app->session()->get('shop.customer'))) {
            $this->row = $db->first('SELECT * FROM carts WHERE customer_id = ? ORDER BY updated_at DESC LIMIT 1', [$cid]);
            if ($this->row) {
                $this->app->session()->set('shop.cart', $this->row['token']);
            }
        }
        if (!$this->row && $create) {
            $token = bin2hex(random_bytes(20));
            $id = $db->insert('carts', ['token' => $token, 'customer_id' => (int) $this->app->session()->get('shop.customer'), 'coupon_code' => '',
                'points_to_use' => 0, 'email' => '', 'created_at' => $db->now(), 'updated_at' => $db->now()]);
            $this->app->session()->set('shop.cart', $token);
            $this->row = $db->first('SELECT * FROM carts WHERE id = ?', [$id]);
        }
        return $this->row;
    }

    /** Bellekteki sepeti unut (uygulama API'si sepeti başlıktaki anahtarla bağlar). */
    public function reset(): void
    {
        $this->row = null;
    }

    private function touch(): void
    {
        if ($this->row) {
            $this->app->db()->update('carts', ['updated_at' => $this->app->db()->now()], ['id' => $this->row['id']]);
        }
    }

    /**
     * Ürünü sepete ekle. Varyantlı ürünlerde varyant zorunlu.
     * @return string|null hata mesajı
     */
    /** @param list<array<string, string>> $custom ürün özel alanları (not, dosya); aynı ürün farklı notla ayrı satır olur */
    public function add(int $productId, int $variantId, int $qty = 1, array $custom = []): ?string
    {
        $qty = max(1, min(99, $qty));
        $p = $this->catalog()->find($productId);
        if (!$p || !$p['active']) {
            return 'Ürün satışta değil.';
        }
        $activeVariants = array_values(array_filter($p['variants'], fn($v) => $v['active']));
        $variant = null;
        if ($activeVariants) {
            foreach ($activeVariants as $v) {
                if ((int) $v['id'] === $variantId) {
                    $variant = $v;
                }
            }
            if (!$variant) {
                return 'Lütfen seçenek seçin.';
            }
        } else {
            $variantId = 0;
        }
        $row = $this->row(true);
        $db = $this->app->db();
        $hasCustom = $this->customColumn();
        $customJson = $custom ? (string) json_encode(array_values($custom), JSON_UNESCAPED_UNICODE) : null;
        if ($custom && !$hasCustom) {
            $custom = [];
            $customJson = null;
        }
        $existing = $hasCustom
            ? $db->first('SELECT id, qty FROM cart_items WHERE cart_id = ? AND product_id = ? AND variant_id = ? AND ' . ($customJson === null ? "(custom IS NULL OR custom = '')" : 'custom = ?'),
                array_merge([$row['id'], $productId, $variantId], $customJson === null ? [] : [$customJson]))
            : $db->first('SELECT id, qty FROM cart_items WHERE cart_id = ? AND product_id = ? AND variant_id = ?', [$row['id'], $productId, $variantId]);
        $newQty = $qty + (int) ($existing['qty'] ?? 0);
        if (!Catalog::inStock($p, $variant, $newQty)) {
            $have = $variant ? (int) $variant['stock'] : (int) $p['stock'];
            return $have > 0 ? "Bu üründen en fazla $have adet alabilirsiniz." : 'Ürün stokta yok.';
        }
        if ($existing) {
            $db->update('cart_items', ['qty' => $newQty], ['id' => $existing['id']]);
        } else {
            $db->insert('cart_items', ['cart_id' => $row['id'], 'product_id' => $productId, 'variant_id' => $variantId, 'qty' => $qty, 'created_at' => $db->now()]
                + ($customJson !== null ? ['custom' => $customJson] : []));
        }
        $this->touch();
        $this->app->events()->dispatch('cart.added', ['product_id' => $productId, 'variant_id' => $variantId, 'qty' => $qty]);
        return null;
    }

    public function setQty(int $itemId, int $qty): ?string
    {
        $row = $this->row();
        if (!$row) {
            return null;
        }
        if ($qty <= 0) {
            $this->remove($itemId);
            return null;
        }
        $item = $this->app->db()->first('SELECT * FROM cart_items WHERE id = ? AND cart_id = ?', [$itemId, $row['id']]);
        if (!$item) {
            return null;
        }
        $p = $this->catalog()->find((int) $item['product_id']);
        $variant = $this->variant($p, (int) $item['variant_id']);
        $qty = min(99, $qty);
        if ($p && !Catalog::inStock($p, $variant, $qty)) {
            $qty = max(1, $variant ? (int) $variant['stock'] : (int) $p['stock']);
            $this->app->db()->update('cart_items', ['qty' => $qty], ['id' => $itemId]);
            return "Stokta $qty adet olduğu için adet güncellendi.";
        }
        $this->app->db()->update('cart_items', ['qty' => $qty], ['id' => $itemId]);
        $this->touch();
        return null;
    }

    private ?bool $customCol = null;

    /** Özel alan sütunu (müşteri ilişkileri modülü ekler) var mı? */
    private function customColumn(): bool
    {
        if ($this->customCol === null) {
            try {
                $this->app->db()->value('SELECT custom FROM cart_items WHERE 1 = 0');
                $this->customCol = true;
            } catch (\Throwable) {
                $this->customCol = false;
            }
        }
        return $this->customCol;
    }

    public function remove(int $itemId): void
    {
        if ($row = $this->row()) {
            $item = $this->app->db()->first('SELECT product_id, variant_id, qty FROM cart_items WHERE id = ? AND cart_id = ?', [$itemId, $row['id']]);
            $this->app->db()->delete('cart_items', ['id' => $itemId, 'cart_id' => $row['id']]);
            $this->touch();
            if ($item) {
                $this->app->events()->dispatch('cart.item_removed', ['product_id' => (int) $item['product_id'], 'variant_id' => (int) $item['variant_id'], 'qty' => (int) $item['qty']]);
            }
        }
    }

    public function clear(): void
    {
        if ($row = $this->row()) {
            $this->app->db()->delete('cart_items', ['cart_id' => $row['id']]);
            $this->app->db()->update('carts', ['coupon_code' => '', 'points_to_use' => 0, 'updated_at' => $this->app->db()->now()], ['id' => $row['id']]);
            $this->row = null;
        }
    }

    public function set(string $field, string|int $value): void
    {
        if (in_array($field, ['coupon_code', 'points_to_use', 'email'], true) && ($row = $this->row(true))) {
            $this->app->db()->update('carts', [$field => $value, 'updated_at' => $this->app->db()->now()], ['id' => $row['id']]);
            $this->row = null;
        }
    }

    public function count(): int
    {
        $row = $this->row();
        return $row ? (int) $this->app->db()->value('SELECT COALESCE(SUM(qty), 0) FROM cart_items WHERE cart_id = ?', [$row['id']]) : 0;
    }

    /** @param array<string, mixed>|null $p @return array<string, mixed>|null */
    private function variant(?array $p, int $variantId): ?array
    {
        foreach ($p['variants'] ?? [] as $v) {
            if ((int) $v['id'] === $variantId) {
                return $v;
            }
        }
        return null;
    }

    /**
     * Sepet satırları; satıştan kalkan ürünler 'problem' ile işaretlenir.
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        $row = $this->row();
        if (!$row) {
            return [];
        }
        $out = [];
        foreach ($this->app->db()->all('SELECT * FROM cart_items WHERE cart_id = ? ORDER BY id', [$row['id']]) as $it) {
            $p = $this->catalog()->find((int) $it['product_id']);
            $variant = $this->variant($p, (int) $it['variant_id']);
            $problem = '';
            if (!$p || !$p['active'] || ((int) $it['variant_id'] && (!$variant || !$variant['active']))) {
                $problem = 'Bu ürün artık satışta değil.';
            } elseif (!Catalog::inStock($p, $variant, (int) $it['qty'])) {
                $problem = 'Stokta yeterli ürün yok.';
            }
            $price = $p ? Catalog::price($p, $variant) : 0.0;
            $out[] = [
                'id' => (int) $it['id'], 'qty' => (int) $it['qty'], 'product' => $p, 'variant' => $variant,
                'name' => $p['name'] ?? 'Ürün', 'variant_label' => $variant ? ($variant['title'] ?: implode(' / ', array_values((array) $variant['options']))) : '',
                'sku' => $variant['sku'] ?? ($p['sku'] ?? ''), 'price' => $price, 'line' => round($price * (int) $it['qty'], 2),
                'vat_rate' => (int) ($p['vat_rate'] ?? 20), 'image' => $p['images'][0]['path'] ?? '', 'problem' => $problem,
                'custom' => isset($it['custom']) && $it['custom'] !== '' ? (array) json_decode((string) $it['custom'], true) : [],
            ];
        }
        return $out;
    }

    /**
     * Sepet tutarları. İndirimler modüllerden gelir (ör. kupon): filter('shop.cart.discounts').
     * @param list<array<string, mixed>>|null $items
     * @return array<string, mixed>
     */
    public function totals(?array $items = null, ?string $paymentCode = null, ?array $customer = null): array
    {
        $items ??= $this->items();
        $valid = array_values(array_filter($items, fn($i) => $i['problem'] === ''));
        $subtotal = round(array_sum(array_column($valid, 'line')), 2);
        $row = $this->row();
        $discounts = (array) $this->app->events()->filter('shop.cart.discounts', [], ['cart' => $row, 'items' => $valid, 'subtotal' => $subtotal, 'customer' => $customer]);
        $discountTotal = min($subtotal, round(array_sum(array_map(fn($d) => (float) $d['amount'], $discounts)), 2));
        $afterDiscount = $subtotal - $discountTotal;

        // Süpürgeci puanı (1 puan = 1 TL), ürün tutarını geçemez
        $points = 0;
        if ($customer && $row && (int) $row['points_to_use'] > 0 && setting('shop.points_enabled', '1') === '1') {
            $points = min((int) $row['points_to_use'], (int) $customer['points'], (int) floor($afterDiscount));
        }
        $afterPoints = $afterDiscount - $points;

        $freeLimit = setting_float('store.free_shipping_limit');
        $fee = setting_float('store.shipping_fee');
        $shipping = !$valid || ($freeLimit > 0 && $afterDiscount >= $freeLimit) ? 0.0 : $fee;
        $shipping = (float) $this->app->events()->filter('shop.cart.shipping', $shipping, ['items' => $valid, 'subtotal' => $afterDiscount]);

        $paymentFee = 0.0;
        if ($paymentCode && ($g = $this->app->container->get('payments')->get($paymentCode))) {
            $paymentFee = round($g->fee($this->app, $afterPoints + $shipping), 2);
        }
        $grand = max(0.0, round($afterPoints + $shipping + $paymentFee, 2));
        // KDV (dahil): her satırın oranına göre, indirim oransal dağıtılır
        $ratio = $subtotal > 0 ? $afterPoints / $subtotal : 0;
        $tax = 0.0;
        foreach ($valid as $i) {
            $tax += $i['line'] * $ratio * $i['vat_rate'] / (100 + $i['vat_rate']);
        }
        $tax += $shipping * 20 / 120;
        return [
            'count' => array_sum(array_column($valid, 'qty')), 'subtotal' => $subtotal, 'discounts' => $discounts, 'discount_total' => $discountTotal,
            'points' => $points, 'shipping' => round($shipping, 2), 'free_limit' => $freeLimit,
            'free_left' => $freeLimit > 0 && $fee > 0 && $afterDiscount < $freeLimit ? round($freeLimit - $afterDiscount, 2) : 0.0,   // ücret girilmemişse (0) "daha ekleyin" demeyiz, kargo zaten ücretsiz
            'payment_fee' => $paymentFee, 'tax' => round($tax, 2), 'grand' => $grand,
            'has_problem' => count($valid) !== count($items),
        ];
    }

    /** Üye girişinde misafir sepetini müşterinin sepetiyle birleştir. */
    public function attachCustomer(int $customerId): void
    {
        $db = $this->app->db();
        $guest = $this->row();
        $old = $db->first('SELECT * FROM carts WHERE customer_id = ? AND id != ? ORDER BY updated_at DESC LIMIT 1', [$customerId, (int) ($guest['id'] ?? 0)]);
        if ($guest) {
            if ($old) {
                foreach ($db->all('SELECT * FROM cart_items WHERE cart_id = ?', [$old['id']]) as $it) {
                    $dup = $db->first('SELECT id, qty FROM cart_items WHERE cart_id = ? AND product_id = ? AND variant_id = ?', [$guest['id'], $it['product_id'], $it['variant_id']]);
                    if (!$dup) {
                        $db->update('cart_items', ['cart_id' => $guest['id']], ['id' => $it['id']]);
                    }
                }
                $db->delete('cart_items', ['cart_id' => $old['id']]);
                $db->delete('carts', ['id' => $old['id']]);
            }
            $db->update('carts', ['customer_id' => $customerId, 'updated_at' => $db->now()], ['id' => $guest['id']]);
        } elseif ($old) {
            $this->app->session()->set('shop.cart', $old['token']);
        }
        $this->row = null;
    }
}
