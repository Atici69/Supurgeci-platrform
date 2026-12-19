<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

/**
 * Kâr marjı ve fiyat kuralları. Kurallar sırayla denenir, ilk uyan uygulanır; hiçbiri uymazsa varsayılan marj.
 * Kural: {"category_id": 12, "brand": "Roborock", "min": 0, "max": 500, "percent": 40, "fixed": 0}
 */
final class Pricing
{
    public const ROUNDING = ['none' => 'Yuvarlama yok', 'int' => 'Tam TL (1.249)', 'x90' => ',90 ile bitsin (1.249,90)', 'x99' => ',99 ile bitsin (1.249,99)',
        'x9' => '9 ile bitsin (1.249)', 'x5' => '5\'in katı (1.250)'];

    /**
     * @param array<string, mixed> $opt seçenekler (currency, prices_include_vat, rounding, default_percent, default_fixed, compare_mode, compare_percent)
     * @param list<array<string, mixed>> $rules
     * @param array<string, float> $rates TRY karşılıkları (USD, EUR…)
     * @param list<int> $categoryIds ürünün kategori ve üst kategorileri
     * @return array{price: float, compare: float, cost: float}|null fiyat hesaplanamazsa null
     */
    public static function calculate(?float $cost, ?float $price, ?float $compare, string $currency, int $vat, array $opt, array $rules, array $rates,
        array $categoryIds = [], string $brand = ''): ?array
    {
        $cur = self::currency($currency !== '' ? $currency : (string) ($opt['currency'] ?? 'TRY'));
        $rate = $cur === 'TRY' ? 1.0 : (float) ($rates[$cur] ?? 0);
        if ($rate <= 0) {
            return null;                                     // kur bilinmiyorsa yanlış fiyatla satmamak için atla
        }
        $vatMul = empty($opt['prices_include_vat']) ? 1 + max(0, $vat) / 100 : 1.0;
        $base = (string) ($opt['price_base'] ?? 'auto');
        $useCost = $cost !== null && $cost > 0 && ($base === 'cost' || ($base === 'auto'));
        $src = $useCost ? $cost : $price;
        if ($src === null || $src <= 0) {
            return null;
        }
        $tryBase = $src * $rate * $vatMul;
        $rule = ['percent' => (float) ($opt['default_percent'] ?? 40), 'fixed' => (float) ($opt['default_fixed'] ?? 0)];
        foreach ($rules as $r) {
            if (!empty($r['category_id']) && !in_array((int) $r['category_id'], $categoryIds, true)) {
                continue;
            }
            if (($r['brand'] ?? '') !== '' && mb_strtolower(trim((string) $r['brand'])) !== mb_strtolower(trim($brand))) {
                continue;
            }
            if (($r['min'] ?? '') !== '' && $tryBase < (float) $r['min']) {
                continue;
            }
            if (($r['max'] ?? '') !== '' && (float) $r['max'] > 0 && $tryBase > (float) $r['max']) {
                continue;
            }
            $rule = ['percent' => (float) ($r['percent'] ?? 0), 'fixed' => (float) ($r['fixed'] ?? 0)];
            break;
        }
        // satış fiyatı kaynaktan geliyorsa ve marj 0 ise olduğu gibi kullanılır
        $final = self::round($tryBase * (1 + $rule['percent'] / 100) + $rule['fixed'], (string) ($opt['rounding'] ?? 'x90'));
        $cmp = 0.0;
        $mode = (string) ($opt['compare_mode'] ?? 'source');
        if ($mode === 'source' && $compare !== null && $compare > 0) {
            $cmp = round($compare * $rate * $vatMul, 2);
        } elseif ($mode === 'percent' && (float) ($opt['compare_percent'] ?? 0) > 0) {
            $cmp = self::round($final * (1 + (float) $opt['compare_percent'] / 100), (string) ($opt['rounding'] ?? 'x90'));
        }
        if ($cmp <= $final) {
            $cmp = 0.0;                                      // üstü çizili fiyat satış fiyatından büyük değilse gösterilmez
        }
        return ['price' => $final, 'compare' => $cmp, 'cost' => round(($cost ?? 0) * $rate, 2)];
    }

    public static function currency(string $c): string
    {
        $c = strtoupper(trim($c));
        return match (true) {
            in_array($c, ['TL', 'TRY', 'YTL', '₺', ''], true) => 'TRY',
            in_array($c, ['USD', '$', 'DOLAR', 'US$'], true) => 'USD',
            in_array($c, ['EUR', '€', 'EURO', 'AVRO'], true) => 'EUR',
            in_array($c, ['GBP', '£', 'STERLIN'], true) => 'GBP',
            default => $c,
        };
    }

    public static function round(float $v, string $mode): float
    {
        if ($v <= 0) {
            return 0.0;
        }
        return match ($mode) {
            'int' => (float) ceil($v),
            'x90' => floor($v) + 0.90 >= $v ? floor($v) + 0.90 : floor($v) + 1.90,
            'x99' => floor($v) + 0.99 >= $v ? floor($v) + 0.99 : floor($v) + 1.99,
            'x9' => (float) (ceil(($v + 1) / 10) * 10 - 1),
            'x5' => (float) (ceil($v / 5) * 5),
            default => round($v, 2),
        };
    }
}
