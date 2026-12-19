<?php
declare(strict_types=1);

namespace Sp\Modules\Growth;

use Sp\Core\App;
use Sp\Modules\Catalog\Catalog;

/**
 * Takım (set) ürünler. Bir takım birden çok ürünün belirli adetleridir; sepette takımın bütün parçaları
 * varsa takım indirimi kendiliğinden uygulanır. Stok her parçanın kendi stoğundan düşer.
 */
final class Bundles
{
    public function __construct(private App $app)
    {
    }

    /** @return list<array<string, mixed>> takım ve parçaları (ürün satırlarıyla) */
    public function all(bool $onlyActive = false): array
    {
        $rows = $this->app->db()->all('SELECT * FROM bundles' . ($onlyActive ? ' WHERE active = 1' : '') . ' ORDER BY id DESC');
        return array_map(fn($b) => $this->hydrate($b), $rows);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $b = $this->app->db()->first('SELECT * FROM bundles WHERE id = ?', [$id]);
        return $b ? $this->hydrate($b) : null;
    }

    /** Ürünün içinde geçtiği açık takımlar. @return list<array<string, mixed>> */
    public function forProduct(int $productId): array
    {
        $ids = array_column($this->app->db()->all('SELECT DISTINCT b.id FROM bundles b JOIN bundle_items i ON i.bundle_id = b.id WHERE b.active = 1 AND i.product_id = ?', [$productId]), 'id');
        $out = [];
        foreach ($ids as $id) {
            $b = $this->find((int) $id);
            if ($b && $b['available']) {
                $out[] = $b;
            }
        }
        return $out;
    }

    /**
     * @param list<array{product_id: int, qty: int}> $items
     */
    public function save(string $name, float $percent, array $items, bool $active, int $id = 0): ?string
    {
        $db = $this->app->db();
        $items = array_values(array_filter($items, fn($i) => (int) $i['product_id'] > 0 && (int) $i['qty'] > 0));
        $byProduct = [];
        foreach ($items as $i) {
            $byProduct[(int) $i['product_id']] = ($byProduct[(int) $i['product_id']] ?? 0) + min(20, (int) $i['qty']);
        }
        if (count($byProduct) < 2) {
            return 'Takımda en az iki farklı ürün olmalı.';
        }
        if ($percent <= 0 || $percent >= 90) {
            return 'Takım indirimi %1 ile %90 arasında olmalı.';
        }
        if (trim($name) === '') {
            return 'Takım adı gerekli.';
        }
        $found = (int) $db->value('SELECT COUNT(*) FROM products WHERE id IN (' . implode(',', array_keys($byProduct)) . ')');
        if ($found !== count($byProduct)) {
            return 'Takımdaki ürünlerden biri bulunamadı.';
        }
        $db->transaction(function () use ($db, $name, $percent, $byProduct, $active, &$id) {
            $row = ['name' => mb_substr(trim($name), 0, 160), 'discount_percent' => round($percent, 2), 'active' => $active ? 1 : 0, 'updated_at' => $db->now()];
            if ($id) {
                $db->update('bundles', $row, ['id' => $id]);
                $db->delete('bundle_items', ['bundle_id' => $id]);
            } else {
                $id = $db->insert('bundles', $row + ['created_at' => $db->now()]);
            }
            $sort = 0;
            foreach ($byProduct as $pid => $qty) {
                $db->insert('bundle_items', ['bundle_id' => $id, 'product_id' => $pid, 'qty' => $qty, 'sort' => $sort++]);
            }
        });
        return null;
    }

    /**
     * Sepete uygulanacak takım indirimleri. Bir ürün yalnızca bir takımda sayılır, en çok kazandıran takım önce.
     * @param list<array<string, mixed>> $cartItems Cart::items()
     * @return list<array{label: string, amount: float}>
     */
    public function discounts(array $cartItems): array
    {
        $have = [];
        $price = [];
        foreach ($cartItems as $i) {
            if (!empty($i['problem'])) {
                continue;
            }
            $pid = (int) $i['product']['id'];
            $have[$pid] = ($have[$pid] ?? 0) + (int) $i['qty'];
            $price[$pid] = (float) $i['price'];   // varyant fiyatı da olabilir; son satırın birim fiyatı
        }
        if (!$have) {
            return [];
        }
        $bundles = [];
        foreach ($this->all(true) as $b) {
            $value = 0.0;
            $ok = true;
            foreach ($b['items'] as $it) {
                if (($have[$it['product_id']] ?? 0) < $it['qty']) {
                    $ok = false;
                    break;
                }
                $value += $price[$it['product_id']] * $it['qty'];
            }
            if ($ok) {
                $b['value'] = $value;
                $bundles[] = $b;
            }
        }
        usort($bundles, fn($a, $b) => $b['value'] * $b['discount_percent'] <=> $a['value'] * $a['discount_percent']);
        $out = [];
        foreach ($bundles as $b) {
            $times = PHP_INT_MAX;
            foreach ($b['items'] as $it) {
                $times = min($times, intdiv($have[$it['product_id']] ?? 0, $it['qty']));
            }
            if ($times < 1) {
                continue;
            }
            foreach ($b['items'] as $it) {
                $have[$it['product_id']] -= $it['qty'] * $times;
            }
            $amount = round($b['value'] * $times * (float) $b['discount_percent'] / 100, 2);
            if ($amount > 0) {
                $out[] = ['label' => 'Takım indirimi: ' . $b['name'] . ($times > 1 ? ' ×' . $times : ''), 'amount' => $amount];
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $b */
    private function hydrate(array $b): array
    {
        $items = $this->app->db()->all('SELECT i.product_id, i.qty, p.name, p.slug, p.price, p.compare_price, p.stock, p.track_stock, p.allow_backorder, p.active,
                (SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = p.id ORDER BY pi.sort, pi.id LIMIT 1) AS image
            FROM bundle_items i JOIN products p ON p.id = i.product_id WHERE i.bundle_id = ? ORDER BY i.sort, i.id', [$b['id']]);
        $total = 0.0;
        $available = (int) $b['active'] === 1 && count($items) >= 2;
        foreach ($items as &$i) {
            $i['product_id'] = (int) $i['product_id'];
            $i['qty'] = (int) $i['qty'];
            $total += (float) $i['price'] * $i['qty'];
            if (!(int) $i['active'] || !Catalog::inStock($i, null, $i['qty'])) {
                $available = false;
            }
        }
        $b['items'] = $items;
        $b['total'] = round($total, 2);
        $b['saving'] = round($total * (float) $b['discount_percent'] / 100, 2);
        $b['bundle_price'] = round($total - $b['saving'], 2);
        $b['available'] = $available;
        return $b;
    }
}
