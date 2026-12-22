<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace;

use Sp\Core\App;
use Sp\Modules\Marketplace\Connectors;

/** Pazaryeri işlemleri: bağlama, fiyat/stok eşitleme, sipariş alma. */
final class Marketplaces
{
    private ?array $connectors = null;

    public function __construct(private App $app)
    {
    }

    /** @return array<string, Connector> */
    public function connectors(): array
    {
        if ($this->connectors === null) {
            $a = $this->app;
            $list = [];
            foreach ([new Connectors\Trendyol($a), new Connectors\Hepsiburada($a), new Connectors\N11($a), new Connectors\Ciceksepeti($a),
                new Connectors\Pazarama($a), new Connectors\Pttavm($a), new Connectors\Idefix($a), new Connectors\Amazon($a, 'amazon'),
                new Connectors\Amazon($a, 'amazon_eu'), new Connectors\Amazon($a, 'amazon_us'), new Connectors\Temu($a), new Connectors\Ozon($a)] as $c) {
                $list[$c->code()] = $c;
            }
            foreach ((array) $this->app->events()->filter('marketplace.connectors', []) as $c) {
                if ($c instanceof Connector) {
                    $list[$c->code()] = $c;
                }
            }
            $this->connectors = $list;
        }
        return $this->connectors;
    }

    public function connector(string $code): ?Connector
    {
        return $this->connectors()[$code] ?? null;
    }

    public function label(string $code): string
    {
        return $this->connector($code)?->label() ?? $code;
    }

    /** @return array<string, string> */
    public function config(string $code): array
    {
        $c = $this->connector($code);
        $out = [];
        foreach ($c ? $c->fields() : [] as $f) {
            $k = "mp.$code." . $f['key'];
            $out[$f['key']] = $f['type'] === 'secret' ? $this->app->settings()->secret($k) : setting($k);
        }
        return $out;
    }

    public function active(string $code): bool
    {
        return setting("mp.$code.active") === '1' && $this->connector($code) !== null;
    }

    /** @return array<string, float|int|string> pazaryerine özel fiyat ve stok ayarları */
    public function rules(string $code): array
    {
        $c = $this->connector($code);
        return [
            'percent' => (float) setting("mp.$code.markup_percent", '0'), 'fixed' => (float) setting("mp.$code.markup_fixed", '0'),
            'rounding' => setting("mp.$code.rounding", 'x90'), 'buffer' => (int) setting("mp.$code.stock_buffer", '0'),
            'commission' => (float) setting("mp.$code.commission", (string) ($c?->defaultCommission() ?? 0)),
            'orders' => setting("mp.$code.import_orders", '1') === '1',
        ];
    }

    public static function round(float $v, string $mode): float
    {
        return match ($mode) {
            'int' => (float) ceil($v),
            'x90' => floor($v) + 0.90 >= $v ? floor($v) + 0.90 : floor($v) + 1.90,
            'x99' => floor($v) + 0.99 >= $v ? floor($v) + 0.99 : floor($v) + 1.99,
            default => round($v, 2),
        };
    }

    /** @return array{price: float, list_price: float} */
    public function price(string $code, float $sitePrice, float $compare): array
    {
        $r = $this->rules($code);
        $p = self::round($sitePrice * (1 + $r['percent'] / 100) + $r['fixed'], (string) $r['rounding']);
        $l = $compare > $sitePrice ? self::round($compare * (1 + $r['percent'] / 100) + $r['fixed'], (string) $r['rounding']) : $p;
        return ['price' => $p, 'list_price' => max($l, $p)];
    }

    /** Barkodu olan ürünleri (ve varyantları) pazaryerine bağlar. @return int yeni bağlanan */
    public function link(string $code, ?array $productIds = null): int
    {
        $db = $this->app->db();
        $where = $productIds === null ? 'p.active = 1' : 'p.id IN (' . (implode(',', array_map('intval', $productIds)) ?: '0') . ')';
        $n = 0;
        $now = $db->now();
        foreach ($db->all("SELECT p.id, p.barcode FROM products p WHERE $where") as $p) {
            $variants = $db->all('SELECT id, barcode FROM product_variants WHERE product_id = ? AND active = 1', [$p['id']]);
            $targets = $variants ? array_map(fn($v) => [(int) $p['id'], (int) $v['id'], (string) $v['barcode']], $variants) : [[(int) $p['id'], 0, (string) $p['barcode']]];
            foreach ($targets as [$pid, $vid, $barcode]) {
                if (strlen(trim($barcode)) < 8) {
                    continue;   // pazaryerleri barkodla eşleştirir
                }
                if ($db->value('SELECT id FROM mp_listings WHERE channel = ? AND product_id = ? AND variant_id = ?', [$code, $pid, $vid])) {
                    continue;
                }
                $db->insert('mp_listings', ['channel' => $code, 'product_id' => $pid, 'variant_id' => $vid, 'barcode' => trim($barcode), 'remote_id' => '', 'active' => 1,
                    'dirty' => 1, 'status' => 'linked', 'last_price' => 0, 'last_stock' => 0, 'error' => '', 'created_at' => $now, 'updated_at' => $now]);
                $n++;
            }
        }
        return $n;
    }

    public function markDirty(int $productId): void
    {
        $this->app->db()->query('UPDATE mp_listings SET dirty = 1 WHERE product_id = ?', [$productId]);
    }

    /** Değişen fiyat ve stokları gönderir. @return array{sent: int, errors: int, message: string} */
    public function sync(string $code, bool $all = false): array
    {
        $c = $this->connector($code);
        if (!$c || !$this->active($code)) {
            return ['sent' => 0, 'errors' => 0, 'message' => 'Pazaryeri bağlantısı açık değil.'];
        }
        $db = $this->app->db();
        $rows = $db->all('SELECT l.*, p.price, p.compare_price, p.stock AS p_stock, p.active AS p_active, p.sku AS p_sku, p.vat_rate AS p_vat, v.sku AS v_sku, v.price AS v_price, v.compare_price AS v_compare, v.stock AS v_stock, v.active AS v_active
            FROM mp_listings l JOIN products p ON p.id = l.product_id LEFT JOIN product_variants v ON v.id = l.variant_id
            WHERE l.channel = ? AND l.active = 1' . ($all ? '' : ' AND l.dirty = 1') . ' ORDER BY l.id LIMIT 5000', [$code]);
        if (!$rows) {
            return ['sent' => 0, 'errors' => 0, 'message' => 'Gönderilecek değişiklik yok.'];
        }
        $r = $this->rules($code);
        $items = [];
        $byBarcode = [];
        foreach ($rows as $l) {
            $base = $l['variant_id'] && (float) $l['v_price'] > 0 ? (float) $l['v_price'] : (float) $l['price'];
            $base = (float) $this->app->events()->filter('marketplace.base_price', $base, ['product_id' => (int) $l['product_id'], 'variant_id' => (int) $l['variant_id']]);
            $cmp = $l['variant_id'] && (float) $l['v_compare'] > 0 ? (float) $l['v_compare'] : (float) $l['compare_price'];
            $stock = $l['variant_id'] ? (int) $l['v_stock'] : (int) $l['p_stock'];
            $on = (int) $l['p_active'] === 1 && (!$l['variant_id'] || (int) $l['v_active'] === 1);
            $stock = $on ? max(0, $stock - (int) $r['buffer']) : 0;   // pasif ürün pazaryerinde stoksuz görünür
            $pr = $this->price($code, $base, $cmp);
            if ((float) ($l['override_price'] ?? 0) > 0) {
                $pr['price'] = (float) $l['override_price'];   // buybox kuralının fiyatı
                $pr['list_price'] = max($pr['list_price'], $pr['price']);
            }
            $sku = $l['variant_id'] && (string) ($l['v_sku'] ?? '') !== '' ? (string) $l['v_sku'] : (string) ($l['p_sku'] ?? '');
            $items[] = ['barcode' => (string) $l['barcode'], 'sku' => $sku, 'vat' => (int) ($l['p_vat'] ?? 20), 'price' => $pr['price'], 'list_price' => $pr['list_price'], 'stock' => $stock];
            $byBarcode[(string) $l['barcode']] = ['id' => (int) $l['id'], 'price' => $pr['price'], 'stock' => $stock];
        }
        $sent = 0;
        $errors = 0;
        $msg = '';
        foreach (array_chunk($items, 1000) as $chunk) {
            try {
                $res = $c->pushPriceStock($this->config($code), $chunk);
            } catch (\Throwable $e) {
                $res = ['ok' => false, 'message' => $e->getMessage()];
            }
            foreach ($chunk as $i) {
                $row = $byBarcode[$i['barcode']];
                $err = $res['errors'][$i['barcode']] ?? (!$res['ok'] ? (string) ($res['message'] ?? 'Hata') : '');
                if ($err === '') {
                    $db->update('mp_listings', ['dirty' => 0, 'status' => 'synced', 'last_price' => $row['price'], 'last_stock' => $row['stock'], 'error' => '',
                        'last_sync_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $row['id']]);
                    $sent++;
                } else {
                    $db->update('mp_listings', ['status' => 'error', 'error' => mb_substr($err, 0, 500), 'last_sync_at' => $db->now()], ['id' => $row['id']]);
                    $errors++;
                }
            }
            $msg = (string) ($res['message'] ?? '');
            if (!$res['ok']) {
                break;
            }
        }
        $this->log($code, 'stock', $errors === 0, "$sent ürün gönderildi" . ($errors ? ", $errors hata" : '') . ($msg !== '' ? ". $msg" : '.'));
        return ['sent' => $sent, 'errors' => $errors, 'message' => $msg];
    }

    /** Pazaryeri siparişlerini siteye alır. @return array{created: int, updated: int, message: string} */
    public function importOrders(string $code): array
    {
        $c = $this->connector($code);
        if (!$c || !$this->active($code) || !$this->rules($code)['orders']) {
            return ['created' => 0, 'updated' => 0, 'message' => 'Sipariş alma kapalı.'];
        }
        $since = (int) setting("mp.$code.orders_since", (string) (time() - 3 * 86400));
        $started = time();
        try {
            $res = $c->fetchOrders($this->config($code), max(0, $since - 3600));
        } catch (\Throwable $e) {
            $res = ['ok' => false, 'message' => $e->getMessage()];
        }
        $created = 0;
        $updated = 0;
        foreach ((array) ($res['orders'] ?? []) as $o) {
            try {
                $r = $this->upsertOrder($code, $o);
                $created += $r === 'created' ? 1 : 0;
                $updated += $r === 'updated' ? 1 : 0;
            } catch (\Throwable $e) {
                $this->log($code, 'orders', false, 'Sipariş ' . ($o['number'] ?? '?') . ' alınamadı: ' . $e->getMessage());
            }
        }
        if ($res['ok']) {
            $this->app->settings()->set("mp.$code.orders_since", (string) $started);
        }
        $this->log($code, 'orders', (bool) $res['ok'], $res['ok'] ? "$created yeni, $updated güncellenen sipariş." : (string) ($res['message'] ?? 'Hata'));
        return ['created' => $created, 'updated' => $updated, 'message' => (string) ($res['message'] ?? '')];
    }

    /** @return string created | updated | same */
    public function upsertOrder(string $code, array $o): string
    {
        $db = $this->app->db();
        $orders = $this->app->container->get('orders');
        $remoteId = (string) $o['remote_id'];
        if ($remoteId === '') {
            throw new \RuntimeException('Pazaryeri sipariş numarası yok.');
        }
        $link = $db->first('SELECT * FROM mp_orders WHERE channel = ? AND remote_id = ?', [$code, $remoteId]);
        if ($link) {
            if ($link['remote_status'] === $o['status']) {
                return 'same';
            }
            $map = ['cancelled' => 'cancelled', 'shipped' => 'shipped', 'delivered' => 'delivered', 'returned' => 'refunded'];
            if (isset($map[$o['status']])) {
                $orders->setStatus((int) $link['order_id'], $map[$o['status']], $this->label($code) . ' durumu: ' . $o['status'], false, 0,
                    array_filter(['carrier' => $o['carrier'] ?? '', 'tracking_number' => $o['tracking_number'] ?? ''], fn($v) => $v !== ''));
            }
            $db->update('mp_orders', ['remote_status' => $o['status'], 'updated_at' => $db->now()], ['id' => $link['id']]);
            return 'updated';
        }
        if ($o['status'] === 'cancelled') {
            return 'same';   // iptal olarak gelen yeni sipariş alınmaz
        }
        $catalog = $this->app->container->get('catalog');
        $lines = [];
        $subtotal = 0.0;
        foreach ((array) $o['lines'] as $l) {
            $v = $l['barcode'] !== '' ? $db->first('SELECT id, product_id FROM product_variants WHERE barcode = ?', [$l['barcode']]) : null;
            $p = $v ? $db->first('SELECT * FROM products WHERE id = ?', [$v['product_id']])
                : ($l['barcode'] !== '' ? $db->first('SELECT * FROM products WHERE barcode = ?', [$l['barcode']]) : null);
            if (!$p && $l['sku'] !== '') {
                $p = $db->first('SELECT * FROM products WHERE sku = ?', [$l['sku']]);
            }
            $line = round((float) $l['unit_price'] * (int) $l['qty'], 2);
            $subtotal += $line;
            $lines[] = ['p' => $p, 'v' => $v, 'l' => $l, 'line' => $line];
        }
        $total = (float) $o['total'] > 0 ? (float) $o['total'] : $subtotal;
        $now = $db->now();
        $orderId = $db->transaction(function () use ($db, $code, $o, $lines, $subtotal, $total, $now, $catalog) {
            $id = $db->insert('orders', [
                'number' => 'TMP' . bin2hex(random_bytes(6)), 'track_token' => bin2hex(random_bytes(20)), 'customer_id' => 0,
                'email' => mb_substr((string) ($o['customer']['email'] ?? ''), 0, 190), 'phone' => mb_substr((string) ($o['customer']['phone'] ?? ''), 0, 30),
                'customer_name' => mb_substr((string) ($o['customer']['name'] ?? ''), 0, 160), 'status' => in_array($o['status'], ['shipped', 'delivered'], true) ? $o['status'] : 'processing',
                'payment_status' => 'paid', 'payment_method' => $code, 'payment_ref' => mb_substr((string) $o['number'], 0, 120), 'payment_data' => '', 'installments' => 1,
                'shipping_method' => '', 'carrier' => mb_substr((string) ($o['carrier'] ?? ''), 0, 40), 'tracking_number' => mb_substr((string) ($o['tracking_number'] ?? ''), 0, 80),
                'subtotal' => $subtotal, 'discount_total' => max(0, round($subtotal - $total, 2)), 'shipping_total' => 0, 'fee_total' => 0, 'tax_total' => 0, 'grand_total' => $total,
                'currency' => 'TRY', 'coupon_code' => '', 'points_used' => 0, 'points_earned' => 0,
                'shipping_address' => json_encode($o['shipping'] ?? [], JSON_UNESCAPED_UNICODE), 'billing_address' => json_encode(($o['billing'] ?? []) + ['invoice_type' => !empty($o['billing']['tax_number']) && strlen((string) $o['billing']['tax_number']) === 10 ? 'corporate' : 'individual'], JSON_UNESCAPED_UNICODE),
                'customer_note' => '', 'admin_note' => $this->label($code) . ' siparişi ' . $o['number'], 'ip' => '', 'user_agent' => '', 'stock_restored' => 0,
                'paid_at' => (string) $o['date'], 'channel' => $code, 'created_at' => (string) $o['date'], 'updated_at' => $now,
            ]);
            $db->update('orders', ['number' => strtoupper(substr($code, 0, 2)) . (string) $o['number']], ['id' => $id]);
            foreach ($lines as $x) {
                $p = $x['p'];
                $l = $x['l'];
                $db->insert('order_items', ['order_id' => $id, 'product_id' => (int) ($p['id'] ?? 0), 'variant_id' => (int) ($x['v']['id'] ?? 0),
                    'sku' => mb_substr((string) ($p['sku'] ?? $l['sku']), 0, 80), 'name' => mb_substr((string) ($l['name'] !== '' ? $l['name'] : ($p['name'] ?? 'Ürün')), 0, 255),
                    'variant_label' => '', 'unit_price' => (float) $l['unit_price'], 'qty' => (int) $l['qty'], 'vat_rate' => (int) $l['vat_rate'], 'line_total' => $x['line'],
                    'image' => '', 'unit_cost' => (float) ($p['cost'] ?? 0)]);
                if ($p) {
                    // stok düşer; değişiklik diğer pazaryerlerine de gider
                    $catalog->adjustStock((int) $p['id'], -(int) $l['qty'], ((int) ($x['v']['id'] ?? 0)) ?: null, $this->label($code) . ' sipariş ' . $o['number']);
                }
            }
            $db->insert('mp_orders', ['channel' => $code, 'remote_id' => (string) $o['remote_id'], 'remote_number' => mb_substr((string) $o['number'], 0, 120), 'order_id' => $id,
                'remote_status' => (string) $o['status'], 'created_at' => $now, 'updated_at' => $now]);
            return $id;
        });
        $unmatched = count(array_filter($lines, fn($x) => !$x['p']));
        $this->app->db()->insert('order_history', ['order_id' => $orderId, 'status' => 'processing', 'note' => $this->label($code) . ' siparişi alındı.' .
            ($unmatched ? " $unmatched ürün sitede barkodla eşleşmedi, stok düşülmedi." : ''), 'notified' => 0, 'user_id' => 0, 'created_at' => $now]);
        $this->app->events()->dispatch('marketplace.order_imported', ['id' => $orderId, 'channel' => $code]);
        return 'created';
    }

    /** Kendi mağazadaki ürünleri JSON satırları olarak yazar (ürün aktarımı modülü okur). @return int ürün sayısı */
    public function dumpProducts(string $code, string $file, int $maxPages = 200): int
    {
        $c = $this->connector($code) ?? throw new \RuntimeException('Pazaryeri bulunamadı.');
        if (!$this->active($code)) {
            throw new \RuntimeException($c->label() . ' bağlantısı açık değil.');
        }
        $fh = fopen($file, 'wb');
        $cursor = '';
        $n = 0;
        for ($i = 0; $i < $maxPages; $i++) {
            $r = $c->fetchProducts($this->config($code), $cursor);
            if (!$r['ok']) {
                fclose($fh);
                throw new \RuntimeException((string) ($r['message'] ?? 'Ürünler alınamadı.'));
            }
            foreach ((array) ($r['items'] ?? []) as $it) {
                fwrite($fh, json_encode($it, JSON_UNESCAPED_UNICODE) . "\n");
                $n++;
            }
            if (empty($r['next'])) {
                break;
            }
            $cursor = (string) $r['next'];
        }
        fclose($fh);
        return $n;
    }

    public function log(string $code, string $kind, bool $ok, string $message): void
    {
        $db = $this->app->db();
        $db->insert('mp_logs', ['channel' => $code, 'kind' => $kind, 'ok' => $ok ? 1 : 0, 'message' => mb_substr($message, 0, 1000), 'created_at' => $db->now()]);
        $db->query('DELETE FROM mp_logs WHERE channel = ? AND id < ?', [$code, (int) $db->value('SELECT COALESCE(MAX(id), 0) FROM mp_logs WHERE channel = ?', [$code]) - 500]);
    }
}
