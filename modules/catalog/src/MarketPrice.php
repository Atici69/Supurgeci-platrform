<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;
use Sp\Modules\Importer\Detector;
use Sp\Modules\Importer\Pricing;

/**
 * Piyasa fiyatına göre süpürge fiyatlandırma.
 *
 * Yönetici (ya da asistan) her robot / dikey süpürge için piyasadaki en ucuz yeni ürün fiyatını bulur ve
 * "ürün no;fiyat" (ya da "ürün adresi;fiyat") satırlarıyla yapıştırır. Satış fiyatı = piyasa fiyatı × (1 + kâr %), x,90 ile yuvarlanır;
 * piyasa fiyatı alış maliyeti olarak kaydedilir ve fiyat kilitlenir, böylece XML güncellemesi değiştirmez.
 * Her uygulamadan önce eski fiyatlar yedeklenir; "Son değişikliği geri al" yedeği geri yükler.
 */
final class MarketPrice
{
    public const TYPES = ['robot', 'dikey', 'islak'];
    public const ROOTS = ['Robot Süpürgeler', 'Dikey Süpürgeler'];

    public function __construct(private App $app)
    {
    }

    /** @return list<array<string, mixed>> yayındaki robot ve dikey süpürgeler */
    public function devices(): array
    {
        $catalog = $this->app->container->get('catalog');
        $rows = $this->app->db()->all('SELECT p.id, p.sku, p.name, p.barcode, p.price, p.cost, p.price_locked, p.category_id, b.name AS brand
            FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.active = 1 AND p.price > 0 ORDER BY b.name, p.name');
        $rootOf = [];
        $out = [];
        foreach ($rows as $r) {
            $type = CategoryAudit::type((string) $r['name']);
            if (in_array($type, ['part', 'batarya'], true)) {
                continue;
            }
            $cid = (int) $r['category_id'];
            if (!isset($rootOf[$cid])) {
                $path = $cid ? $catalog->categoryPath($cid) : [];
                $rootOf[$cid] = $path ? (string) $path[0]['name'] : '';
            }
            if (in_array($type, self::TYPES, true) || in_array($rootOf[$cid], self::ROOTS, true)) {
                $r['type'] = $type;
                $out[] = $r;
            }
        }
        return $out;
    }

    /** Asistanın okuyacağı düz liste: "no;barkod;marka;ad;şu anki fiyat". */
    public function listText(): string
    {
        $lines = [];
        foreach ($this->devices() as $d) {
            $lines[] = implode(';', [$d['id'], (string) $d['barcode'], (string) $d['brand'], str_replace(';', ',', (string) $d['name']), number_format((float) $d['price'], 2, ',', '')]);
        }
        return implode("\n", $lines);
    }

    /** @return array<int, float> no => piyasa fiyatı ("123;13.499,00" ya da "123 13499") */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = preg_split('/\s*[;\t|]\s*|\s+/u', $line, 2);
            if (!$parts || count($parts) < 2 || !ctype_digit(trim($parts[0]))) {
                continue;
            }
            $price = Detector::number(trim(str_ireplace('TL', '', $parts[1])));
            if ($price !== null && $price > 0) {
                $out[(int) trim($parts[0])] = $price;
            }
        }
        return $out;
    }

    /**
     * "ürün no;fiyat" satırlarına ek olarak ürün adresiyle yazılmış satırları da okur
     * ("https://…/urun/roborock-s8-pro;14995" ya da "roborock-s8-pro;14995"), adresleri ürün numarasına çevirir.
     * @return array{prices: array<int, float>, unknown: list<string>}
     */
    public function resolve(string $text): array
    {
        $prices = self::parse($text);
        $bySlug = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = preg_split('/\s*[;\t|]\s*/u', $line, 3);
            if (!$parts || count($parts) < 2 || ctype_digit(trim($parts[0]))) {
                continue;
            }
            $ref = trim($parts[0]);
            if (preg_match('~/urun/([^/?#\s]+)~u', $ref, $m)) {
                $ref = $m[1];
            }
            $ref = rawurldecode($ref);
            if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $ref)) {
                continue;   // başlık satırı ya da bozuk satır
            }
            $price = Detector::number(trim(str_ireplace('TL', '', $parts[1])));
            if ($price !== null && $price > 0) {
                $bySlug[$ref] = $price;
            }
        }
        $unknown = [];
        if ($bySlug) {
            $found = [];
            foreach (array_chunk(array_keys($bySlug), 400) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                foreach ($this->app->db()->all("SELECT id, slug FROM products WHERE slug IN ($in)", $chunk) as $row) {
                    $found[(string) $row['slug']] = (int) $row['id'];
                }
            }
            foreach ($bySlug as $slug => $price) {
                if (isset($found[$slug])) {
                    $prices[$found[$slug]] = $price;
                } else {
                    $unknown[] = (string) $slug;
                }
            }
        }
        return ['prices' => $prices, 'unknown' => $unknown];
    }

    public static function salePrice(float $market, float $margin): float
    {
        return Pricing::round($market * (1 + $margin / 100), 'x90');
    }

    private function backupDir(): string
    {
        return (string) ($this->app->config->get('paths.private') ?: $this->app->path('storage/private')) . '/price-backups';
    }

    /**
     * @param array<int, float> $market no => piyasa fiyatı
     * @return array{updated: int, skipped: list<int>, backup: string}
     */
    public function apply(array $market, float $margin, bool $lock = true): array
    {
        $db = $this->app->db();
        $allowed = array_flip(array_map(fn($d) => (int) $d['id'], $this->devices()));
        $ids = array_keys($market);
        $skipped = [];
        $before = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach ($db->all("SELECT id, price, cost, compare_price, price_locked FROM products WHERE id IN ($in)", $chunk) as $row) {
                $before[(int) $row['id']] = $row;
            }
        }
        $dir = $this->backupDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . date('Ymd-His') . '.json';
        file_put_contents($file, json_encode(array_values($before), JSON_UNESCAPED_UNICODE));
        $n = 0;
        $now = $db->now();
        foreach ($market as $id => $m) {
            if (!isset($before[$id], $allowed[$id])) {
                $skipped[] = $id;
                continue;
            }
            $price = self::salePrice($m, $margin);
            $row = ['price' => $price, 'cost' => round($m, 2), 'updated_at' => $now];
            if ((float) $before[$id]['compare_price'] > 0 && (float) $before[$id]['compare_price'] <= $price) {
                $row['compare_price'] = 0;
            }
            if ($lock) {
                $row['price_locked'] = 1;
            }
            $db->update('products', $row, ['id' => $id]);
            $n++;
        }
        $this->app->container->get('catalog')->flush();
        return ['updated' => $n, 'skipped' => $skipped, 'backup' => basename($file)];
    }

    public function lastBackup(): ?string
    {
        $files = glob($this->backupDir() . '/*.json') ?: [];
        sort($files);
        return $files ? basename(end($files)) : null;
    }

    /** En son yedeği geri yükler ve yedeği siler. */
    public function undo(): int
    {
        $name = $this->lastBackup();
        if ($name === null) {
            return 0;
        }
        $file = $this->backupDir() . '/' . $name;
        $rows = json_decode((string) file_get_contents($file), true) ?: [];
        $db = $this->app->db();
        foreach ($rows as $r) {
            $db->update('products', ['price' => $r['price'], 'cost' => $r['cost'], 'compare_price' => $r['compare_price'],
                'price_locked' => (int) $r['price_locked'], 'updated_at' => $db->now()], ['id' => (int) $r['id']]);
        }
        @unlink($file);
        $this->app->container->get('catalog')->flush();
        return count($rows);
    }
}
