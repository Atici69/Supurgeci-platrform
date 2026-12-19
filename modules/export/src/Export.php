<?php
declare(strict_types=1);

namespace Sp\Modules\Export;

use Sp\Core\App;

/** Mikro ihracat kuralları: ülke bölgeleri, uluslararası kargo tarifesi, KDV/IOSS, döviz ve gümrük (ETGB) verisi. */
final class Export
{
    /** AB üyeleri (IOSS kapsamı) */
    public const EU = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'];

    public const BATTERY = ['none' => 'Pil yok', 'li_ion_in' => 'Lityum iyon pil, cihazın içinde', 'li_ion_alone' => 'Lityum iyon pil, tek başına (yedek batarya)', 'li_metal' => 'Lityum metal pil'];

    public function __construct(private App $app)
    {
    }

    /** @return array<string, mixed>|null */
    public function product(int $productId): ?array
    {
        return $this->app->db()->first('SELECT * FROM product_export WHERE product_id = ?', [$productId]);
    }

    public function saveProduct(int $productId, array $d): void
    {
        $db = $this->app->db();
        $row = [
            'hs_code' => mb_substr((string) preg_replace('/[^0-9.]/', '', (string) ($d['hs_code'] ?? '')), 0, 20),
            'origin' => strtoupper(mb_substr((string) preg_replace('/[^A-Za-z]/', '', (string) ($d['origin'] ?? 'TR')), 0, 2)) ?: 'TR',
            'net_weight' => max(0, (float) str_replace(',', '.', (string) ($d['net_weight'] ?? 0))),
            'length' => max(0, (float) str_replace(',', '.', (string) ($d['length'] ?? 0))), 'width' => max(0, (float) str_replace(',', '.', (string) ($d['width'] ?? 0))),
            'height' => max(0, (float) str_replace(',', '.', (string) ($d['height'] ?? 0))),
            'battery' => isset(self::BATTERY[$d['battery'] ?? '']) ? $d['battery'] : 'none', 'exportable' => !empty($d['exportable']) ? 1 : 0,
            'name_en' => mb_substr(trim((string) ($d['name_en'] ?? '')), 0, 255), 'description_en' => clean_html((string) ($d['description_en'] ?? '')),
            'updated_at' => $db->now(),
        ];
        if ($db->value('SELECT id FROM product_export WHERE product_id = ?', [$productId])) {
            $db->update('product_export', $row, ['product_id' => $productId]);
        } else {
            $db->insert('product_export', $row + ['product_id' => $productId]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function zones(bool $onlyActive = true): array
    {
        $rows = $this->app->db()->all('SELECT * FROM export_zones' . ($onlyActive ? ' WHERE active = 1' : '') . ' ORDER BY sort, name');
        foreach ($rows as &$z) {
            $z['rates'] = json_decode((string) $z['rates'], true) ?: [];
            $z['country_list'] = array_values(array_filter(array_map('trim', explode(',', strtoupper((string) $z['countries'])))));
        }
        return $rows;
    }

    public function zoneFor(string $country): ?array
    {
        $country = strtoupper($country);
        foreach ($this->zones() as $z) {
            if (in_array($country, $z['country_list'], true) || in_array('*', $z['country_list'], true)) {
                return $z;
            }
        }
        return null;
    }

    /** Gönderi ağırlığı: hacimsel (en×boy×yük/5000) ile gerçek ağırlıktan büyük olan. @param list<array{product_id: int, qty: int}> $lines */
    public function weight(array $lines): float
    {
        $total = 0.0;
        foreach ($lines as $l) {
            $p = $this->app->db()->first('SELECT p.weight, p.desi, e.net_weight, e.length, e.width, e.height FROM products p LEFT JOIN product_export e ON e.product_id = p.id WHERE p.id = ?', [(int) $l['product_id']]);
            if (!$p) {
                continue;
            }
            $real = (float) ($p['net_weight'] ?: $p['weight']) * 1.1;   // ambalaj payı %10
            $vol = (float) $p['length'] > 0 ? (float) $p['length'] * (float) $p['width'] * (float) $p['height'] / 5000 : (float) $p['desi'];
            $total += max($real, $vol) * max(1, (int) $l['qty']);
        }
        return round($total, 2);
    }

    /** Uluslararası kargo ücreti. @return array{price: float, currency: string, zone: string, days: string}|null tarifede yoksa null */
    public function quote(string $country, float $kg): ?array
    {
        $z = $this->zoneFor($country);
        if (!$z) {
            return null;
        }
        $rates = $z['rates'];
        usort($rates, fn($a, $b) => (float) $a['max_kg'] <=> (float) $b['max_kg']);
        foreach ($rates as $r) {
            if ($kg <= (float) $r['max_kg']) {
                return ['price' => (float) $r['price'], 'currency' => (string) $z['currency'], 'zone' => (string) $z['name'],
                    'days' => $z['days_max'] ? $z['days_min'] . '-' . $z['days_max'] . ' iş günü' : ''];
            }
        }
        return null;   // en yüksek kademeyi aşıyor: ayrı teklif
    }

    /**
     * Vergi kuralı: Türkiye dışına satışta KDV alınmaz (ihracat istisnası). AB'ye 150 € altı gönderide IOSS numarası varsa
     * alıcı ülkenin KDV'si ödeme sırasında alınır; yoksa alıcı gümrükte öder.
     * @return array{vat_free: bool, ioss: string, note: string}
     */
    public function taxRule(string $country, float $valueEur): array
    {
        $country = strtoupper($country);
        if ($country === '' || $country === 'TR') {
            return ['vat_free' => false, 'ioss' => '', 'note' => ''];
        }
        $ioss = trim(setting('export.ioss'));
        if (in_array($country, self::EU, true) && $valueEur <= 150) {
            return ['vat_free' => true, 'ioss' => $ioss, 'note' => $ioss !== '' ? 'IOSS: alıcı ülke KDV\'si ödemede alınır, gümrükte ek ödeme çıkmaz.'
                : 'IOSS numarası yok: alıcı, ülkesinin KDV\'sini ve işlem ücretini teslimatta öder.'];
        }
        return ['vat_free' => true, 'ioss' => '', 'note' => 'Gümrük vergileri ve alıcı ülke vergileri alıcıya aittir.'];
    }

    /** @return array<string, float> TL karşılığı kurlar (ürün aktarımı modülünün kurları ya da elle) */
    public function rates(): array
    {
        if (class_exists(\Sp\Modules\Importer\Currency::class)) {
            return \Sp\Modules\Importer\Currency::rates($this->app);
        }
        $out = [];
        foreach (['USD', 'EUR', 'GBP'] as $c) {
            $v = (float) setting('import.rate.' . strtolower($c));
            if ($v > 0) {
                $out[$c] = $v;
            }
        }
        return $out;
    }

    /** TL fiyatı yurt dışı fiyatına çevirir: KDV düşülür, ihracat marjı eklenir. */
    public function price(float $tryInclVat, int $vat, string $currency): ?float
    {
        $rate = $this->rates()[$currency] ?? 0;
        if ($rate <= 0) {
            return null;
        }
        $net = $tryInclVat / (1 + $vat / 100);
        $v = $net * (1 + (float) setting('export.markup_percent', '0') / 100) / $rate;
        return round(max(0.99, ceil($v) - 0.01), 2);   // 18,99 gibi
    }

    /** Siparişin gümrük (ETGB) bilgisi. @return list<array<string, mixed>> */
    public function customsLines(int $orderId): array
    {
        $db = $this->app->db();
        $out = [];
        foreach ($db->all('SELECT oi.*, e.hs_code, e.origin, e.net_weight, e.battery, e.name_en, p.weight FROM order_items oi
            LEFT JOIN product_export e ON e.product_id = oi.product_id LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?', [$orderId]) as $i) {
            $net = (float) ($i['net_weight'] ?: $i['weight']);
            $out[] = ['name' => (string) $i['name'], 'name_en' => (string) ($i['name_en'] ?? ''), 'sku' => (string) $i['sku'], 'hs_code' => (string) ($i['hs_code'] ?? ''),
                'origin' => (string) ($i['origin'] ?? 'TR'), 'qty' => (int) $i['qty'], 'net_kg' => round($net * (int) $i['qty'], 3),
                'gross_kg' => round($net * 1.1 * (int) $i['qty'], 3), 'value' => (float) $i['line_total'], 'battery' => (string) ($i['battery'] ?? 'none'),
                'missing' => ($i['hs_code'] ?? '') === '' || $net <= 0];
        }
        return $out;
    }
}
