<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Süpürge (cihaz) fiyatlarını denetler.
 *
 * 1) Aynı ürün birden çok kaynaktan gelmişse (aynı barkod ya da aynı marka + model kodu), en ucuz olanı kalır,
 *    pahalı kopyalar yayından kaldırılmak üzere önerilir. Böylece "en uygun kaynak fiyatı + kâr" satışta kalır.
 * 2) Eşi olmayan ama türündeki (robot, dikey…) ortanca fiyatın 2,5 katından pahalı ürünler "kontrol et" listesine
 *    düşer; genelde pazaryeri satıcılarının şişirilmiş ilanlarıdır.
 * Yedek parçalara dokunulmaz.
 */
final class PriceAudit
{
    public const OUTLIER_FACTOR = 2.5;

    public function __construct(private App $app)
    {
    }

    /** Addaki model kodları: harf ve rakam karışık, en az 2 harf ve 2 rakam ("XC7043/01", "MJWXCQ05XYHW", "BBS711W"). @return list<string> */
    public static function modelCodes(string $name): array
    {
        $out = [];
        foreach (preg_split('/[\s,;()\[\]]+/u', mb_strtoupper($name, 'UTF-8')) ?: [] as $tok) {
            $tok = trim($tok, '-.');
            if (mb_strlen($tok) < 5 || mb_strlen($tok) > 20) {
                continue;
            }
            if (preg_match_all('/\pL/u', $tok) < 2 || preg_match_all('/\d/', $tok) < 2) {
                continue;
            }
            if (preg_match('/^\d+(PA|W|MAH|ML|V|DK|LT|L|KPA|AW|DB|MM|CM)$/u', $tok)) {
                continue;   // ölçü birimi: 7000PA, 3000MAH
            }
            $out[] = $tok;
        }
        return array_values(array_unique($out));
    }

    /** @return list<array<string, mixed>> cihaz türündeki ürünler */
    private function devices(): array
    {
        $rows = $this->app->db()->all('SELECT p.id, p.name, p.slug, p.price, p.active, p.barcode, p.brand_id, p.price_locked, b.name AS brand
            FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.price > 0');
        $out = [];
        foreach ($rows as $r) {
            $t = CategoryAudit::type((string) $r['name']);
            if (in_array($t, ['robot', 'dikey', 'islak', 'el', 'hava', 'airfryer', 'cam'], true)) {
                $r['type'] = $t;
                $r['price'] = (float) $r['price'];
                $out[] = $r;
            }
        }
        return $out;
    }

    /**
     * @return array{duplicates: list<array{keep: array<string, mixed>, drop: list<array<string, mixed>>, key: string}>,
     *               outliers: list<array<string, mixed>>, medians: array<string, float>, checked: int}
     */
    public function report(): array
    {
        $items = $this->devices();
        // birleşim kümesi: aynı barkod ya da aynı marka + model kodu
        $parent = [];
        $find = function (int $x) use (&$parent, &$find): int {
            while ($parent[$x] !== $x) {
                $parent[$x] = $parent[$parent[$x]];
                $x = $parent[$x];
            }
            return $x;
        };
        $byKey = [];
        $keyName = [];
        foreach ($items as $i => $p) {
            $parent[$i] = $i;
            $keys = [];
            $bc = preg_replace('/\D/', '', (string) $p['barcode']);
            if (strlen((string) $bc) >= 8) {
                $keys[] = 'b:' . $bc;
            }
            $brand = tr_lower(trim((string) $p['brand']));
            foreach (self::modelCodes((string) $p['name']) as $code) {
                $keys[] = 'm:' . $brand . ':' . $code;
            }
            foreach ($keys as $k) {
                if (isset($byKey[$k])) {
                    $a = $find($byKey[$k]);
                    $b = $find($i);
                    if ($a !== $b) {
                        $parent[$b] = $a;
                    }
                } else {
                    $byKey[$k] = $i;
                    $keyName[$k] = $k;
                }
            }
        }
        $groups = [];
        foreach ($items as $i => $p) {
            $groups[$find($i)][] = $i;
        }

        $duplicates = [];
        $inGroup = [];
        foreach ($groups as $members) {
            if (count($members) < 2) {
                continue;
            }
            $active = array_values(array_filter($members, fn($i) => (int) $items[$i]['active'] === 1));
            if (count($active) < 2) {
                continue;
            }
            usort($active, fn($a, $b) => $items[$a]['price'] <=> $items[$b]['price']);
            $keep = $items[$active[0]];
            $drop = [];
            foreach (array_slice($active, 1) as $i) {
                $inGroup[$i] = true;
                $drop[] = $items[$i];
            }
            $inGroup[$active[0]] = true;
            $duplicates[] = ['keep' => $keep, 'drop' => $drop, 'key' => self::modelCodes((string) $keep['name'])[0] ?? (string) $keep['barcode']];
        }
        usort($duplicates, fn($a, $b) => (max(array_column($b['drop'], 'price')) / max(1, $b['keep']['price'])) <=> (max(array_column($a['drop'], 'price')) / max(1, $a['keep']['price'])));

        // türlere göre ortanca fiyat (yayındaki ürünler)
        $byType = [];
        foreach ($items as $p) {
            if ((int) $p['active'] === 1) {
                $byType[$p['type']][] = $p['price'];
            }
        }
        $medians = [];
        foreach ($byType as $t => $prices) {
            sort($prices);
            $n = count($prices);
            $medians[$t] = $n ? ($n % 2 ? $prices[intdiv($n, 2)] : ($prices[$n / 2 - 1] + $prices[$n / 2]) / 2) : 0.0;
        }
        $outliers = [];
        foreach ($items as $i => $p) {
            if ((int) $p['active'] !== 1 || isset($inGroup[$i]) || count($byType[$p['type']] ?? []) < 5) {
                continue;
            }
            $m = $medians[$p['type']] ?? 0;
            if ($m > 0 && $p['price'] > $m * self::OUTLIER_FACTOR) {
                $p['median'] = $m;
                $p['ratio'] = $p['price'] / $m;
                $outliers[] = $p;
            }
        }
        usort($outliers, fn($a, $b) => $b['ratio'] <=> $a['ratio']);
        return ['duplicates' => $duplicates, 'outliers' => $outliers, 'medians' => $medians, 'checked' => count($items)];
    }

    /**
     * Seçilen ürünleri yayından kaldırır (silmez; panelden tek tıkla geri alınır).
     * @param list<int> $ids
     */
    public function unpublish(array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return 0;
        }
        $db = $this->app->db();
        $n = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $n += $db->query("UPDATE products SET active = 0, updated_at = ? WHERE active = 1 AND id IN ($in)", array_merge([$db->now()], $chunk))->rowCount();
        }
        $this->app->container->get('catalog')->flush();
        return $n;
    }
}
