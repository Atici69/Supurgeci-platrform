<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace;

use Sp\Core\App;

/**
 * Buybox takibi ve otomatik fiyat. Kural:
 *   taban fiyat = alış × (1 + KDV) × (1 + en düşük kâr %) ÷ (1 − komisyon %)  (ya da üründe elle girilen en düşük fiyat)
 *   tavan fiyat = pazaryerinin normal fiyat kuralının verdiği fiyat
 *   buybox başkasındaysa: hedef = buybox fiyatı − adım; hedef tabanın altına inmezse fiyat hedefe çekilir, inerse normal fiyata dönülür ve bildirilir
 *   buybox bizdeyse ve ikinci satıcı çok yukarıdaysa fiyat, ikinci satıcının bir adım altına (tavanı geçmeden) yükseltilir
 * Alış maliyeti girilmemiş üründe taban hesaplanamadığı için otomatik fiyat uygulanmaz (yalnızca izlenir).
 */
final class Buybox
{
    public function __construct(private App $app, private Marketplaces $mp)
    {
    }

    /** @return array<string, float|bool> */
    public function settings(string $code): array
    {
        return [
            'enabled' => setting("mp.$code.buybox", '0') === '1', 'auto' => setting("mp.$code.buybox_auto", '0') === '1',
            'min_margin' => (float) setting("mp.$code.buybox_min_margin", '10'), 'step' => max(0.01, (float) setting("mp.$code.buybox_step", '1')),
        ];
    }

    public function floor(string $code, array $l): float
    {
        if ((float) ($l['min_price'] ?? 0) > 0) {
            return (float) $l['min_price'];
        }
        $cost = (float) ($l['cost'] ?? 0);
        if ($cost <= 0) {
            return 0.0;
        }
        $s = $this->settings($code);
        $commission = min(60.0, (float) $this->mp->rules($code)['commission']);
        return round($cost * (1 + (int) ($l['vat_rate'] ?? 20) / 100) * (1 + $s['min_margin'] / 100) / (1 - $commission / 100), 2);
    }

    /** Buybox durumunu sorgular ve kuralı uygular. @return array{checked: int, won: int, lost: int, changed: int} */
    public function run(string $code, int $max = 500): array
    {
        $out = ['checked' => 0, 'won' => 0, 'lost' => 0, 'changed' => 0];
        $c = $this->mp->connector($code);
        $s = $this->settings($code);
        if (!$c instanceof BuyboxCapable || !$s['enabled'] || !$this->mp->active($code)) {
            return $out;
        }
        $db = $this->app->db();
        $rows = $db->all("SELECT l.*, p.price AS p_price, p.compare_price, p.cost, p.vat_rate, p.name FROM mp_listings l JOIN products p ON p.id = l.product_id
            WHERE l.channel = ? AND l.active = 1 AND l.status = 'synced' ORDER BY l.buybox_checked_at LIMIT " . (int) $max, [$code]);
        $lost = [];
        foreach (array_chunk($rows, 10) as $chunk) {
            try {
                $info = $c->buybox($this->mp->config($code), array_column($chunk, 'barcode'));
            } catch (\Throwable $e) {
                $this->mp->log($code, 'buybox', false, $e->getMessage());
                break;
            }
            foreach ($chunk as $l) {
                $b = $info[$l['barcode']] ?? null;
                if (!$b) {
                    continue;
                }
                $out['checked']++;
                $order = (int) $b['order'];
                $upd = ['buybox_order' => $order, 'buybox_price' => (float) $b['price'], 'buybox_second' => (float) ($b['second'] ?? 0),
                    'buybox_multi' => !empty($b['multiple']) ? 1 : 0, 'buybox_checked_at' => $db->now()];
                $normal = $this->mp->price($code, (float) $l['p_price'], (float) $l['compare_price'])['price'];
                $current = (float) $l['override_price'] > 0 ? (float) $l['override_price'] : $normal;
                $new = $current;
                if ($order === 1) {
                    $out['won']++;
                    $upd['buybox_lost_at'] = null;
                    // rakip çok yukarıdaysa fiyatı yükselt (tavanı geçmeden)
                    if ($s['auto'] && $l['auto_price'] && (float) ($b['second'] ?? 0) > 0) {
                        $target = min($normal, round((float) $b['second'] - $s['step'], 2));
                        if ($target > $current + $s['step']) {
                            $new = $target;
                        }
                    }
                } else {
                    $out['lost']++;
                    if (!$l['buybox_lost_at']) {
                        $upd['buybox_lost_at'] = $db->now();
                        $lost[] = $l['name'] . ' (buybox ' . money((float) $b['price']) . ', sizin ' . money($current) . ')';
                    }
                    if ($s['auto'] && $l['auto_price']) {
                        $floor = $this->floor($code, $l);
                        $target = round((float) $b['price'] - $s['step'], 2);
                        $new = $floor > 0 && $target >= $floor ? min($normal, $target) : $normal;
                    }
                }
                if (abs($new - $current) >= 0.01) {
                    $upd['override_price'] = abs($new - $normal) < 0.01 ? 0 : $new;
                    $upd['dirty'] = 1;
                    $out['changed']++;
                }
                $db->update('mp_listings', $upd, ['id' => $l['id']]);
            }
        }
        if ($out['checked']) {
            $this->mp->log($code, 'buybox', true, sprintf('%d ürün kontrol edildi: %d buybox bizde, %d başkasında, %d fiyat değişti.', $out['checked'], $out['won'], $out['lost'], $out['changed']));
        }
        if ($lost && ($to = setting('mail.admin_to', setting('site.email'))) !== '') {
            $html = '<p>' . e($this->mp->label($code)) . ' üzerinde şu ürünlerde buybox başka satıcıya geçti:</p><ul>'
                . implode('', array_map(fn($x) => '<li>' . e($x) . '</li>', array_slice($lost, 0, 50))) . '</ul><p><a href="' . e(url('/yonetim/pazaryeri/' . $code . '?durum=buybox')) . '">Pazaryeri ekranında gör</a></p>';
            $this->app->mailer()->send($to, 'Buybox kaybedildi: ' . count($lost) . ' ürün', $html);
        }
        return $out;
    }
}
