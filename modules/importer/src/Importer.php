<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

use Sp\Core\Api\Webhooks;
use Sp\Core\App;
use Sp\Core\Queue\JobResult;
use Sp\Modules\Importer\Reader\CsvSource;
use Sp\Modules\Importer\Reader\JsonlSource;
use Sp\Modules\Importer\Reader\SiteSource;
use Sp\Modules\Importer\Reader\Source;
use Sp\Modules\Importer\Reader\XlsxSource;
use Sp\Modules\Importer\Reader\XmlSource;

/**
 * Aktarım motoru. Bir çalıştırma şu adımlardan geçer:
 *   1. indirme (adres) ya da yüklenen dosyayı kullanma
 *   2. ürünleri parça parça okuyup eşleştirme, fiyatlama ve kaydetme (her parçada kaldığı yer kaydedilir)
 *   3. kaynakta artık olmayan ürünleri stoksuz ya da pasif yapma (güvenlik eşiğiyle)
 * Her adım kuyruk işi olarak çalışır; zaman aşımında sonraki cron çalışması kaldığı yerden devam eder.
 */
final class Importer
{
    public const TYPES = ['xml' => 'XML (adres veya dosya)', 'xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV', 'site' => 'Tedarikçi web sitesi'];

    public const DEFAULT_OPTIONS = [
        'currency' => 'TRY', 'prices_include_vat' => 1, 'default_vat' => 20, 'price_base' => 'auto', 'default_percent' => 40, 'default_fixed' => 0,
        'rounding' => 'x90', 'compare_mode' => 'source', 'compare_percent' => 0,
        'name_prefix' => 'Süpürgeci', 'create_new' => 1, 'update_price' => 1, 'update_stock' => 1, 'update_name' => 0, 'update_description' => 0,
        'update_images' => 0, 'update_category' => 0, 'create_categories' => 1, 'create_brands' => 1, 'base_category_id' => 0,
        'in_stock_qty' => 10, 'min_stock' => 0, 'skip_without_image' => 0, 'skip_out_of_stock_new' => 0, 'new_active' => 1,
        'missing' => 'stock0', 'item_condition' => 'new', 'site_pattern' => '', 'site_delay_ms' => 400,
        'stock_binary' => 'auto',   // auto: kaynakta stok hep 0/1 ise 1 "stokta var" demektir; yes / no elle seçim
    ];

    private const CHUNK = 250;
    private const STEP_SECONDS = 20;

    /** çalıştırma boyunca önbellek */
    private array $catCache = [];
    private array $brandCache = [];

    public function __construct(private App $app)
    {
    }

    private function db(): \Sp\Core\Database\Database
    {
        return $this->app->db();
    }

    // ---------------------------------------------------------------- kaynaklar

    /** Kaynak türleri (diğer modüller ekleyebilir, ör. pazaryeri mağazası) @return array<string, string> */
    public function types(): array
    {
        return (array) $this->app->events()->filter('importer.source_types', self::TYPES);
    }

    /** @return array<string, mixed>|null */
    public function source(int $id): ?array
    {
        $s = $this->db()->first('SELECT * FROM import_sources WHERE id = ?', [$id]);
        return $s ? $this->decode($s) : null;
    }

    /** @return list<array<string, mixed>> */
    public function sources(): array
    {
        return array_map(fn($s) => $this->decode($s), $this->db()->all('SELECT * FROM import_sources ORDER BY name'));
    }

    private function decode(array $s): array
    {
        foreach (['mapping', 'category_map', 'rules', 'options', 'detected'] as $k) {
            $s[$k] = json_decode((string) ($s[$k] ?: '[]'), true) ?: [];
        }
        $s['options'] = $s['options'] + self::DEFAULT_OPTIONS;
        return $s;
    }

    /** @param array<string, mixed> $data */
    public function saveSource(array $data, ?int $id = null): int
    {
        $row = array_intersect_key($data, array_flip(['name', 'type', 'url', 'file_path', 'supplier', 'item_path', 'schedule_minutes', 'active']));
        foreach (['mapping', 'category_map', 'rules', 'options', 'detected'] as $k) {
            if (array_key_exists($k, $data)) {
                $row[$k] = json_encode($data[$k], JSON_UNESCAPED_UNICODE);
            }
        }
        if (isset($row['type']) && !isset($this->types()[$row['type']])) {
            $row['type'] = 'xml';
        }
        $row['updated_at'] = $this->db()->now();
        if ($id) {
            $this->db()->update('import_sources', $row, ['id' => $id]);
            return $id;
        }
        $row += ['url' => '', 'file_path' => '', 'supplier' => '', 'item_path' => '', 'mapping' => '{}', 'category_map' => '{}', 'rules' => '[]',
            'options' => json_encode(self::DEFAULT_OPTIONS, JSON_UNESCAPED_UNICODE), 'detected' => '{}', 'schedule_minutes' => 0, 'last_status' => '',
            'created_at' => $row['updated_at']];
        return $this->db()->insert('import_sources', $row);
    }

    public function deleteSource(int $id): void
    {
        $s = $this->source($id);
        if ($s && $s['file_path'] !== '') {
            @unlink($this->dir() . '/' . basename($s['file_path']));
        }
        foreach ($this->db()->all('SELECT id, local_file FROM import_runs WHERE source_id = ?', [$id]) as $r) {
            $this->db()->delete('import_items', ['run_id' => $r['id']]);
        }
        $this->db()->delete('import_runs', ['source_id' => $id]);
        $this->db()->delete('import_links', ['source_id' => $id]);
        $this->db()->delete('import_sources', ['id' => $id]);
    }

    /** Yüklenen dosyayı storage/imports altına güvenle taşır. @return string dosya adı */
    public function storeUpload(array $file, string $type): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new \RuntimeException('Dosya yüklenemedi.');
        }
        return $this->storeLocal((string) $file['tmp_name'], $type, true);
    }

    /** Dosyayı kopyalar (testler ve komut satırı için). */
    public function storeLocal(string $path, string $type, bool $move = false): string
    {
        $ext = ['xml' => 'xml', 'xlsx' => 'xlsx', 'csv' => 'csv'][$type] ?? throw new \RuntimeException('Bu tür dosya yüklenemez.');
        $size = (int) @filesize($path);
        if ($size <= 0 || $size > 300 * 1024 * 1024) {
            throw new \RuntimeException('Dosya boş ya da 300 MB sınırını aşıyor.');
        }
        $this->checkContent($path, $type);
        $dir = $this->dir();
        $name = 'upload-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!($move ? move_uploaded_file($path, "$dir/$name") : copy($path, "$dir/$name"))) {
            throw new \RuntimeException('Dosya kaydedilemedi.');
        }
        return $name;
    }

    private function checkContent(string $path, string $type): void
    {
        $head = (string) file_get_contents($path, false, null, 0, 512);
        $ok = match ($type) {
            'xml' => (bool) preg_match('/^\xEF?\xBB?\xBF?\s*</', $head),
            'xlsx' => str_starts_with($head, "PK\x03\x04"),
            'csv' => !str_contains($head, "\0") && !preg_match('/^\s*</', $head),
            default => true,
        };
        if (!$ok) {
            throw new \RuntimeException('Dosyanın içeriği seçilen türe (' . strtoupper($type) . ') uymuyor.');
        }
    }

    public function dir(): string
    {
        $dir = (string) ($this->app->container->get('config')->get('paths.imports') ?: $this->app->path('storage/imports'));
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
            file_put_contents("$dir/.htaccess", "Require all denied\n");
        }
        return $dir;
    }

    /** Kaynağın güncel dosyasını hazırlar (adresse indirir). @return string yerel yol */
    public function fetch(array $s, string $suffix = 'analiz'): string
    {
        if (!isset(self::TYPES[$s['type']])) {
            // modül kaynağı (ör. pazaryeri): dosyayı ilgili modül yazar
            $path = $this->dir() . '/src-' . (int) ($s['id'] ?? 0) . "-$suffix.jsonl";
            $file = $this->app->events()->filter('importer.fetch', null, ['source' => $s, 'path' => $path]);
            if (!is_string($file) || !is_file($file)) {
                throw new \RuntimeException('Bu kaynak türünü okuyacak modül açık değil.');
            }
            return $file;
        }
        if ($s['type'] === 'site') {
            $urls = SiteSource::collectUrls($this->app, (string) $s['url'], (string) ($s['options']['site_pattern'] ?? ''));
            if (!$urls) {
                throw new \RuntimeException('Site haritasında ürün adresi bulunamadı. Site haritası adresini ve ürün adresi kalıbını kontrol edin.');
            }
            $path = $this->dir() . '/src-' . (int) ($s['id'] ?? 0) . "-$suffix.urls";
            file_put_contents($path, implode("\n", $urls));
            return $path;
        }
        if (trim((string) $s['url']) === '') {
            $path = $this->dir() . '/' . basename((string) $s['file_path']);
            if ($s['file_path'] === '' || !is_file($path)) {
                throw new \RuntimeException('Kaynak dosyası bulunamadı. Dosyayı yeniden yükleyin.');
            }
            return $path;
        }
        $ext = ['xml' => 'xml', 'xlsx' => 'xlsx', 'csv' => 'csv'][$s['type']] ?? 'dat';
        $path = $this->dir() . '/src-' . (int) ($s['id'] ?? 0) . "-$suffix.$ext";
        $this->download((string) $s['url'], $path);
        $this->checkContent($path, (string) $s['type']);
        return $path;
    }

    /** Akış halinde indirir (bellek dostu, SSRF korumalı, en fazla 300 MB, en çok 3 yönlendirme). */
    public function download(string $url, string $dest, int $hops = 0): void
    {
        $downloader = $this->app->container->has('importer.downloader') ? $this->app->container->get('importer.downloader') : null;
        if (is_callable($downloader)) {
            $downloader($url, $dest);   // testler için
            return;
        }
        if (!Webhooks::safeUrl($url)) {
            throw new \RuntimeException('Bu adres güvenli değil ya da iç ağa ait: ' . $url);
        }
        $fh = fopen($dest, 'wb');
        $got = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 600, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_ENCODING => '',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'Supurgeci-Import/1.0',
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use ($fh, &$got) {
                $got += strlen($chunk);
                return $got > 300 * 1024 * 1024 ? 0 : fwrite($fh, $chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirect = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fh);
        if ($redirect !== '' && $code >= 300 && $code < 400 && $hops < 3) {
            $this->download($redirect, $dest, $hops + 1);
            return;
        }
        if (!$ok || $code !== 200) {
            @unlink($dest);
            throw new \RuntimeException("Dosya indirilemedi (HTTP $code" . ($err !== '' ? ", $err" : '') . ').');
        }
    }

    public function reader(array $s, string $file): Source
    {
        return match ($s['type']) {
            'csv' => new CsvSource($file),
            'xlsx' => new XlsxSource($file),
            'site' => new SiteSource($this->app, $file, (int) ($s['options']['site_delay_ms'] ?? 400)),
            'xml' => new XmlSource($file, (string) $s['item_path']),
            default => new JsonlSource($file),
        };
    }

    // ---------------------------------------------------------------- analiz

    /**
     * Kaynağı inceler: ürün düğümü, alanlar, örnekler, otomatik alan eşleştirmesi ve kategori eşleştirme önizlemesi.
     * Daha önce elle düzeltilmiş eşleştirmeler korunur, yalnızca boş kalanlar otomatik doldurulur.
     * @return array<string, mixed>
     */
    public function analyze(int $sourceId): array
    {
        $s = $this->source($sourceId) ?? throw new \RuntimeException('Kaynak bulunamadı.');
        $file = $this->fetch($s);
        $reader = $this->reader($s, $file);
        $samples = [];
        foreach ($reader->items(0, $s['type'] === 'site' ? 5 : 60) as $item) {
            if ($item) {
                $samples[] = $item;
            }
        }
        if (!$samples) {
            throw new \RuntimeException('Kaynakta ürün bulunamadı. Dosyanın içeriğini kontrol edin.');
        }
        $auto = Detector::mapping($samples);
        $mapping = $s['mapping'];
        foreach ($auto as $t => $k) {
            if (empty($mapping[$t])) {
                $mapping[$t] = $k;
            }
        }
        // kaynakta artık olmayan alanlara bağlı eşleştirmeleri temizle
        $fields = [];
        foreach ($samples as $sm) {
            foreach ($sm as $k => $v) {
                if (!str_starts_with((string) $k, '_')) {
                    $fields[$k] ??= implode(' | ', array_slice(Detector::values($v), 0, 2));
                }
            }
        }
        foreach ($mapping as $t => $k) {
            $keys = (array) $k;
            $keys = array_values(array_filter($keys, fn($x) => isset($fields[$x])));
            if (!$keys) {
                unset($mapping[$t]);
            } else {
                $mapping[$t] = in_array($t, Detector::MULTI, true) ? $keys : $keys[0];
            }
        }
        $s['mapping'] = $mapping;
        $catMap = $s['category_map'];
        $cats = [];
        foreach ($samples as $sm) {
            $path = $this->categoryPath($this->value($sm, $mapping['category'] ?? []));
            if ($path) {
                $key = implode(' > ', $path);
                $cats[$key] = ($cats[$key] ?? 0) + 1;
            }
        }
        foreach (array_keys($cats) as $key) {
            if (!isset($catMap[$key])) {
                $catMap[$key] = $this->matchCategory(explode(' > ', $key));   // 0: yeni oluşturulacak
            }
        }
        $detected = [
            'at' => date('Y-m-d H:i'), 'count' => $reader->count(), 'fields' => array_slice($fields, 0, 150, true),
            'item_path' => $reader instanceof XmlSource ? $reader->itemPath() : '',
            'auto' => $auto, 'categories' => $cats,
            'preview' => array_map(fn($sm) => $this->preview($s, $sm), array_slice($samples, 0, 5)),
        ];
        $this->saveSource(['mapping' => $mapping, 'category_map' => $catMap, 'detected' => $detected, 'item_path' => $detected['item_path']], $sourceId);
        if (!str_ends_with($file, '.' . pathinfo((string) $s['file_path'], PATHINFO_EXTENSION)) || $s['url'] !== '') {
            if (str_contains(basename($file), '-analiz.')) {
                @unlink($file);
            }
        }
        return $detected;
    }

    /** Örnek ürünün sitede nasıl görüneceği (fiyat hesaplanmış). @return array<string, mixed> */
    public function preview(array $s, array $item): array
    {
        $r = $this->record($s, $item);
        $price = $this->price($s, $r, []);
        return [
            'name' => $this->productName($s, $r['name']), 'sku' => $r['sku'], 'brand' => $r['brand'], 'category' => implode(' > ', $r['category']),
            'source_price' => $r['cost'] ?? $r['price'], 'currency' => $r['currency'] !== '' ? $r['currency'] : $s['options']['currency'],
            'price' => $price['price'] ?? null, 'compare' => $price['compare'] ?? 0, 'stock' => $r['stock'], 'images' => count($r['images']),
            'image' => $r['images'][0] ?? '',
        ];
    }

    // ---------------------------------------------------------------- çalıştırma

    public function start(int $sourceId, string $trigger = 'manual'): int
    {
        $running = $this->db()->value("SELECT id FROM import_runs WHERE source_id = ? AND status IN ('queued', 'running')", [$sourceId]);
        if ($running) {
            return (int) $running;
        }
        $now = $this->db()->now();
        $runId = $this->db()->insert('import_runs', ['source_id' => $sourceId, 'status' => 'queued', 'trigger' => $trigger, 'total' => 0, 'processed' => 0,
            'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => 0, 'deactivated' => 0, 'local_file' => '', 'message' => '',
            'created_at' => $now, 'updated_at' => $now]);
        $this->db()->update('import_sources', ['last_run_at' => $now, 'last_status' => 'Sırada'], ['id' => $sourceId]);
        $this->app->queue()->push('importer.run', ['run_id' => $runId], 0, 'importer.run.' . $runId, 3);
        return $runId;
    }

    public function cancel(int $runId): void
    {
        $this->db()->query("UPDATE import_runs SET status = 'cancelled', finished_at = ?, message = 'Durduruldu' WHERE id = ? AND status IN ('queued', 'running')",
            [$this->db()->now(), $runId]);
    }

    /** Kuyruk işi: bir adım çalıştırır. */
    public function step(array $payload, array $state = []): JobResult
    {
        $runId = (int) ($payload['run_id'] ?? 0);
        $run = $this->db()->first('SELECT * FROM import_runs WHERE id = ?', [$runId]);
        if (!$run || in_array($run['status'], ['done', 'failed', 'cancelled'], true)) {
            return JobResult::done('Çalıştırma bitmiş.');
        }
        $s = $this->source((int) $run['source_id']);
        if (!$s) {
            $this->finish($runId, 'failed', 'Kaynak silinmiş.');
            return JobResult::done();
        }
        try {
            if ($run['status'] === 'queued' || $run['local_file'] === '') {
                $file = $this->fetch($s, 'run' . $runId);
                $total = $this->reader($s, $file)->count();
                $this->db()->update('import_runs', ['status' => 'running', 'local_file' => $file, 'total' => $total, 'started_at' => $this->db()->now(),
                    'updated_at' => $this->db()->now()], ['id' => $runId]);
                $this->db()->update('import_sources', ['last_status' => 'Çalışıyor'], ['id' => $s['id']]);
                return JobResult::continue(['phase' => 'items'], 1, "$total ürün bulundu");
            }
            if (($state['phase'] ?? 'items') === 'items') {
                $done = $this->processChunk($s, $run);
                $run = $this->db()->first('SELECT * FROM import_runs WHERE id = ?', [$runId]);
                if ($run['status'] === 'cancelled') {
                    return JobResult::done('Durduruldu');
                }
                if (!$done) {
                    $pct = $run['total'] > 0 ? (int) floor($run['processed'] / $run['total'] * 95) : 50;
                    return JobResult::continue(['phase' => 'items'], $pct, $run['processed'] . ' / ' . $run['total']);
                }
            }
            $this->finalize($s, $run);
            return JobResult::done('Tamamlandı');
        } catch (\Throwable $e) {
            $this->finish($runId, 'failed', mb_substr($e->getMessage(), 0, 500));
            $this->app->logger()->log('error', 'Ürün aktarımı başarısız: ' . $e->getMessage(), ['source' => $s['id'], 'run' => $runId], 'import');
            return JobResult::done('Hata: ' . $e->getMessage());
        }
    }

    /** Bir çalıştırmayı eşzamanlı olarak sonuna kadar yürütür (testler ve komut satırı). */
    public function runNow(int $sourceId): array
    {
        $runId = $this->start($sourceId, 'manual');
        $state = [];
        for ($i = 0; $i < 100000; $i++) {
            $r = $this->step(['run_id' => $runId], $state);
            $state = $r->state;
            if ($r->finished) {
                break;
            }
        }
        $this->db()->query("DELETE FROM jobs WHERE unique_key = ?", ['importer.run.' . $runId]);
        return $this->db()->first('SELECT * FROM import_runs WHERE id = ?', [$runId]);
    }

    /** @return bool tüm ürünler bitti mi */
    private function processChunk(array $s, array $run): bool
    {
        $this->catCache = [];
        $this->brandCache = [];
        $reader = $this->reader($s, (string) $run['local_file']);
        $deadline = microtime(true) + self::STEP_SECONDS;
        $rates = Currency::rates($this->app);
        $cursor = (int) $run['processed'];
        $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => 0];
        $limit = $s['type'] === 'site' ? 15 : self::CHUNK;
        if ($cursor === 0 && ($s['options']['stock_binary'] ?? 'auto') === 'auto' && $s['type'] !== 'site') {
            $s = $this->detectBinaryStock($s, $reader);
        }
        $seen = 0;
        foreach ($reader->items($cursor, $limit) as $item) {
            $seen++;
            $cursor++;
            try {
                [$status, $productId, $msg, $name, $ext] = $this->importItem($s, $item, (int) $run['id'], $rates);
            } catch (\Throwable $e) {
                [$status, $productId, $msg, $name, $ext] = ['error', 0, $e->getMessage(), (string) ($item['name'] ?? ''), ''];
            }
            $stats[$status === 'error' ? 'errors' : $status]++;
            if (in_array($status, ['error', 'skipped'], true) && $this->db()->value('SELECT COUNT(*) FROM import_items WHERE run_id = ?', [$run['id']]) < 2000) {
                $this->db()->insert('import_items', ['run_id' => $run['id'], 'external_id' => mb_substr($ext, 0, 190), 'name' => mb_substr($name, 0, 255),
                    'status' => $status, 'product_id' => $productId, 'message' => mb_substr($msg, 0, 1000), 'created_at' => $this->db()->now()]);
            }
            if (microtime(true) > $deadline) {
                break;
            }
        }
        $sets = [];
        $params = [];
        foreach ($stats as $k => $v) {
            $sets[] = "$k = $k + " . (int) $v;
        }
        $this->db()->query('UPDATE import_runs SET ' . implode(', ', $sets) . ', processed = ?, updated_at = ? WHERE id = ?',
            [$cursor, $this->db()->now(), $run['id']]);
        $this->app->container->get('catalog')->flush();
        return $seen < $limit && microtime(true) <= $deadline || ($run['total'] > 0 && $cursor >= (int) $run['total']) || $seen === 0;
    }

    private function finalize(array $s, array $run): void
    {
        $runId = (int) $run['id'];
        $run = $this->db()->first('SELECT * FROM import_runs WHERE id = ?', [$runId]);
        $deactivated = 0;
        $note = '';
        $mode = (string) $s['options']['missing'];
        $linked = (int) $this->db()->value('SELECT COUNT(*) FROM import_links WHERE source_id = ?', [$s['id']]);
        $seenNow = (int) $this->db()->value('SELECT COUNT(*) FROM import_links WHERE source_id = ? AND last_run_id = ?', [$s['id'], $runId]);
        $missing = $linked - $seenNow;
        if ($mode !== 'none' && $missing > 0) {
            // Bozuk ya da yarım gelen dosya tüm kataloğu kapatmasın: kaynakta önceki ürünlerin yarısından azı varsa dokunma
            if ($seenNow < $linked * 0.5 || (int) $run['errors'] > max(20, (int) $run['total'] * 0.3)) {
                $note = "$missing ürün kaynakta görünmedi ama dosya eksik ya da hatalı göründüğü için kapatılmadı.";
            } else {
                $ids = array_map('intval', array_column($this->db()->all('SELECT product_id FROM import_links WHERE source_id = ? AND last_run_id != ?', [$s['id'], $runId]), 'product_id'));
                foreach (array_chunk($ids, 500) as $chunk) {
                    $in = implode(',', $chunk);
                    if ($mode === 'passive') {
                        $deactivated += $this->db()->query("UPDATE products SET active = 0, updated_at = ? WHERE id IN ($in) AND active = 1", [$this->db()->now()])->rowCount();
                    } else {
                        $deactivated += $this->db()->query("UPDATE products SET stock = 0, updated_at = ? WHERE id IN ($in) AND stock > 0 AND track_stock = 1", [$this->db()->now()])->rowCount();
                        $this->db()->query("UPDATE product_variants SET stock = 0 WHERE product_id IN ($in)");
                    }
                }
            }
        }
        $this->db()->update('import_runs', ['deactivated' => $deactivated], ['id' => $runId]);
        $run = $this->db()->first('SELECT * FROM import_runs WHERE id = ?', [$runId]);
        $msg = sprintf('%d yeni, %d güncellendi, %d değişmedi, %d atlandı, %d hatalı%s.', $run['created'], $run['updated'], $run['unchanged'], $run['skipped'], $run['errors'],
            $deactivated ? ", $deactivated ürün " . ($mode === 'passive' ? 'pasife alındı' : 'stoksuz yapıldı') : '');
        $this->finish($runId, 'done', trim($msg . ' ' . $note));
        $this->app->container->get('catalog')->flush();
        $this->app->events()->dispatch('importer.finished', ['source_id' => (int) $s['id'], 'run_id' => $runId]);
    }

    private function finish(int $runId, string $status, string $message): void
    {
        $run = $this->db()->first('SELECT * FROM import_runs WHERE id = ?', [$runId]);
        if (!$run) {
            return;
        }
        $this->db()->update('import_runs', ['status' => $status, 'message' => $message, 'finished_at' => $this->db()->now(), 'updated_at' => $this->db()->now()], ['id' => $runId]);
        $this->db()->update('import_sources', ['last_status' => ($status === 'done' ? 'Tamam: ' : 'Hata: ') . mb_substr($message, 0, 170)], ['id' => $run['source_id']]);
        $file = (string) $run['local_file'];
        if ($file !== '' && str_contains(basename($file), '-run' . $runId . '.')) {
            @unlink($file);
        }
        // eski çalıştırma kayıtlarını temizle (son 30 kalsın)
        $old = $this->db()->all('SELECT id FROM import_runs WHERE source_id = ? ORDER BY id DESC LIMIT 1000 OFFSET 30', [$run['source_id']]);
        foreach ($old as $o) {
            $this->db()->delete('import_items', ['run_id' => $o['id']]);
            $this->db()->delete('import_runs', ['id' => $o['id']]);
        }
    }

    // ---------------------------------------------------------------- tek ürün

    /**
     * Kaynaktaki bir ürünü sitedeki ürüne dönüştürür.
     * @return array{0: string, 1: int, 2: string, 3: string, 4: string} durum, ürün id, mesaj, ad, dış no
     */
    public function importItem(array $s, array $item, int $runId, array $rates): array
    {
        $o = $s['options'];
        if (!$item) {
            return ['error', 0, 'Ürün okunamadı' . (isset($item['_http']) ? ' (HTTP ' . $item['_http'] . ')' : ''), '', ''];
        }
        $r = $this->record($s, $item);
        $ext = $r['external_id'];
        if ($ext === '') {
            return ['error', 0, 'Ürün no / stok kodu bulunamadı', $r['name'], ''];
        }
        if ($r['name'] === '') {
            return ['error', 0, 'Ürün adı boş', '', $ext];
        }
        $link = $this->db()->first('SELECT * FROM import_links WHERE source_id = ? AND external_id = ?', [$s['id'], $ext]);
        $productId = $link ? (int) $link['product_id'] : 0;
        if ($productId && !$this->db()->value('SELECT id FROM products WHERE id = ?', [$productId])) {
            $productId = 0;   // ürün elle silinmiş: yeniden oluşturulur
        }
        if (!$productId) {
            $productId = $this->findExisting($r);
        }
        $catIds = [];
        $categoryId = 0;
        if ($r['category'] && (!$productId || !empty($o['update_category']))) {
            $categoryId = $this->resolveCategory($s, $r['category']);
        }
        if ($categoryId === -1) {
            return ['skipped', $productId, 'Kategori aktarım dışı bırakıldı: ' . implode(' > ', $r['category']), $r['name'], $ext];
        }
        if ($categoryId > 0) {
            $catIds = array_merge([$categoryId], array_column($this->app->container->get('catalog')->categoryPath($categoryId), 'id'));
        } elseif ($productId) {
            $cid = (int) $this->db()->value('SELECT category_id FROM products WHERE id = ?', [$productId]);
            if ($cid) {
                $catIds = array_merge([$cid], array_map('intval', array_column($this->app->container->get('catalog')->categoryPath($cid), 'id')));
            }
        }
        $price = $this->price($s, $r, $rates, array_map('intval', $catIds));
        if ($price === null) {
            $cur = Pricing::currency($r['currency'] !== '' ? $r['currency'] : (string) $o['currency']);
            $why = $cur !== 'TRY' && empty($rates[$cur]) ? "$cur kuru bilinmiyor (Ayarlar › Döviz kurları)" : 'Fiyat bulunamadı ya da sıfır';
            return ['error', $productId, $why, $r['name'], $ext];
        }
        $stock = $r['stock'];
        $hash = sha1(json_encode([$r, $price, array_intersect_key($o, array_flip(["name_prefix", "update_price", "update_stock", "update_name", "update_description", "update_images", "update_category"]))], JSON_UNESCAPED_UNICODE));   // ayar değişince ürünler yeniden güncellenir

        // ---- varyant: aynı gruptaki ürünler tek ürünün seçenekleri olur
        if ($r['group'] !== '' && $r['variant'] !== []) {
            return $this->importVariant($s, $r, $price, $categoryId, $runId, $hash);
        }

        if ($productId) {
            if ($link && $link['hash'] === $hash) {
                $this->link($s, $ext, $productId, $hash, $runId);
                return ['unchanged', $productId, '', $r['name'], $ext];
            }
            $p = $this->db()->first('SELECT id, price_locked, track_stock FROM products WHERE id = ?', [$productId]);
            $data = ['supplier_id' => (int) $s['id'], 'supplier_code' => mb_substr($ext, 0, 120)];
            if (!empty($o['update_price']) && empty($p['price_locked'])) {
                $data += ['price' => $price['price'], 'compare_price' => $price['compare'], 'cost' => $price['cost']];
            }
            if (!empty($o['update_stock']) && $stock !== null) {
                $data['stock'] = $stock;
            }
            if (!empty($o['update_name'])) {
                $data['name'] = $this->productName($s, $r['name']);
            }
            if (!empty($o['update_description']) && $r['description'] !== '') {
                $data['description'] = $r['description'];
                if ($r['specs']) {
                    $data['specs'] = $r['specs'];
                }
            }
            if ($categoryId > 0 && !empty($o['update_category'])) {
                $data['category_id'] = $categoryId;
                $data['category_ids'] = [$categoryId];
            }
            if ($r['barcode'] !== '') {
                $data['barcode'] = $r['barcode'];
            }
            $this->app->container->get('catalog')->save($data, $productId);
            $hasImages = (int) $this->db()->value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$productId]);
            if ($r['images'] && (!$hasImages || !empty($o['update_images']))) {
                $this->queueImages($productId, $r['images'], !empty($o['update_images']) && $hasImages > 0);
            }
            $this->link($s, $ext, $productId, $hash, $runId);
            return ['updated', $productId, '', $r['name'], $ext];
        }

        if (empty($o['create_new'])) {
            return ['skipped', 0, 'Yeni ürün oluşturma kapalı', $r['name'], $ext];
        }
        if (!empty($o['skip_without_image']) && !$r['images']) {
            return ['skipped', 0, 'Görseli yok', $r['name'], $ext];
        }
        if (!empty($o['skip_out_of_stock_new']) && $stock !== null && $stock <= 0) {
            return ['skipped', 0, 'Stokta yok', $r['name'], $ext];
        }
        if ($categoryId === 0 && $r['category'] === [] && (int) $o['base_category_id'] > 0) {
            $categoryId = (int) $o['base_category_id'];
        }
        $data = [
            'name' => $this->productName($s, $r['name']), 'sku' => $this->freeSku($r['sku'] !== '' ? $r['sku'] : $ext), 'barcode' => $r['barcode'],
            'description' => $r['description'], 'short_description' => $r['short_description'], 'specs' => $r['specs'],
            'price' => $price['price'], 'compare_price' => $price['compare'], 'cost' => $price['cost'], 'vat_rate' => $r['vat'],
            'stock' => $stock ?? (int) $o['in_stock_qty'], 'track_stock' => 1, 'active' => !empty($o['new_active']) ? 1 : 0, 'item_condition' => (string) $o['item_condition'],
            'brand_id' => $r['brand'] !== '' ? $this->resolveBrand($r['brand'], !empty($o['create_brands'])) : 0, 'category_id' => max(0, $categoryId),
            'category_ids' => $categoryId > 0 ? [$categoryId] : [], 'model' => $r['model'], 'desi' => $r['desi'], 'weight' => $r['weight'],
            'supplier_id' => (int) $s['id'], 'supplier_code' => mb_substr($ext, 0, 120),
        ];
        $productId = $this->app->container->get('catalog')->save($data);
        if ($r['images']) {
            $this->queueImages($productId, $r['images'], false);
        }
        $this->link($s, $ext, $productId, $hash, $runId);
        return ['created', $productId, '', $r['name'], $ext];
    }

    private function importVariant(array $s, array $r, array $price, int $categoryId, int $runId, string $hash): array
    {
        $o = $s['options'];
        $groupKey = 'grup:' . $r['group'];
        $link = $this->db()->first('SELECT * FROM import_links WHERE source_id = ? AND external_id = ?', [$s['id'], $groupKey]);
        $productId = $link ? (int) $link['product_id'] : 0;
        if ($productId && !$this->db()->value('SELECT id FROM products WHERE id = ?', [$productId])) {
            $productId = 0;
        }
        $created = false;
        if (!$productId) {
            if (empty($o['create_new'])) {
                return ['skipped', 0, 'Yeni ürün oluşturma kapalı', $r['name'], $r['external_id']];
            }
            $productId = $this->app->container->get('catalog')->save([
                'name' => $this->productName($s, $r['group_name'] !== '' ? $r['group_name'] : $r['name']), 'sku' => $this->freeSku($r['group']),
                'description' => $r['description'], 'specs' => $r['specs'], 'price' => $price['price'], 'compare_price' => $price['compare'], 'cost' => $price['cost'],
                'vat_rate' => $r['vat'], 'stock' => 0, 'track_stock' => 1, 'active' => !empty($o['new_active']) ? 1 : 0, 'item_condition' => (string) $o['item_condition'],
                'brand_id' => $r['brand'] !== '' ? $this->resolveBrand($r['brand'], !empty($o['create_brands'])) : 0, 'category_id' => max(0, $categoryId),
                'category_ids' => $categoryId > 0 ? [$categoryId] : [], 'supplier_id' => (int) $s['id'], 'supplier_code' => mb_substr($r['group'], 0, 120),
            ]);
            $created = true;
            $this->link($s, $groupKey, $productId, '', $runId);
        } else {
            $this->link($s, $groupKey, $productId, (string) $link['hash'], $runId);
        }
        $db = $this->db();
        $vsku = mb_substr($r['sku'] !== '' ? $r['sku'] : $r['external_id'], 0, 80);
        $variant = $db->first('SELECT * FROM product_variants WHERE product_id = ? AND (sku = ? OR barcode = ?)', [$productId, $vsku, $r['barcode'] !== '' ? $r['barcode'] : '-']);
        $productPrice = (float) $db->value('SELECT price FROM products WHERE id = ?', [$productId]);
        $locked = (int) $db->value('SELECT price_locked FROM products WHERE id = ?', [$productId]);
        $row = ['title' => mb_substr(implode(' / ', $r['variant']), 0, 190), 'option_map' => json_encode($r['variant'], JSON_UNESCAPED_UNICODE),
            'barcode' => $r['barcode']];
        if (!$variant || (!empty($o['update_price']) && !$locked)) {
            $row['price'] = abs($price['price'] - $productPrice) < 0.01 ? 0 : $price['price'];
            $row['compare_price'] = $price['compare'];
        }
        if (!$variant || !empty($o['update_stock'])) {
            $row['stock'] = $r['stock'] ?? (int) $o['in_stock_qty'];
        }
        $old = $this->db()->first('SELECT hash FROM import_links WHERE source_id = ? AND external_id = ?', [$s['id'], $r['external_id']]);
        if ($variant && $old && $old['hash'] === $hash) {
            $this->link($s, $r['external_id'], $productId, $hash, $runId);
            return ['unchanged', $productId, '', $r['name'], $r['external_id']];
        }
        if ($variant) {
            $db->update('product_variants', $row, ['id' => $variant['id']]);
        } else {
            $taken = (bool) $db->value('SELECT id FROM product_variants WHERE sku = ?', [$vsku]);
            $row += ['product_id' => $productId, 'sku' => $taken ? $vsku . '-' . $productId : $vsku, 'image_id' => 0, 'active' => 1,
                'sort' => (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$productId])];
            $db->insert('product_variants', $row);
        }
        // seçenek grupları ve toplam stok
        $opts = [];
        foreach ($db->all('SELECT option_map FROM product_variants WHERE product_id = ?', [$productId]) as $v) {
            foreach ((array) json_decode((string) $v['option_map'], true) as $k => $val) {
                $opts[$k][$val] = true;
            }
        }
        $db->delete('product_options', ['product_id' => $productId]);
        $i = 0;
        foreach ($opts as $k => $vals) {
            $db->insert('product_options', ['product_id' => $productId, 'name' => mb_substr((string) $k, 0, 80),
                'option_values' => json_encode(array_keys($vals), JSON_UNESCAPED_UNICODE), 'sort' => $i++]);
        }
        $db->query('UPDATE products SET stock = (SELECT COALESCE(SUM(stock), 0) FROM product_variants WHERE product_id = ? AND active = 1), updated_at = ? WHERE id = ?',
            [$productId, $db->now(), $productId]);
        if ($r['images'] && !(int) $db->value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$productId])) {
            $this->queueImages($productId, $r['images'], false);
        }
        $this->link($s, $r['external_id'], $productId, $hash, $runId);
        return [$created ? 'created' : 'updated', $productId, '', $r['name'], $r['external_id']];
    }

    private function link(array $s, string $ext, int $productId, string $hash, int $runId): void
    {
        $db = $this->db();
        $id = $db->value('SELECT id FROM import_links WHERE source_id = ? AND external_id = ?', [$s['id'], $ext]);
        $row = ['product_id' => $productId, 'hash' => $hash, 'last_run_id' => $runId, 'updated_at' => $db->now()];
        if ($id) {
            $db->update('import_links', $row, ['id' => $id]);
        } else {
            $db->insert('import_links', $row + ['source_id' => $s['id'], 'external_id' => mb_substr($ext, 0, 190)]);
        }
    }

    /** Aynı ürün sitede zaten varsa (stok kodu ya da barkod) onu kullan: tekrarlanan ürün oluşmaz. */
    private function findExisting(array $r): int
    {
        if ($r['barcode'] !== '' && strlen($r['barcode']) >= 8) {
            $id = (int) $this->db()->value('SELECT id FROM products WHERE barcode = ? ORDER BY id LIMIT 1', [$r['barcode']]);
            if ($id) {
                return $id;
            }
        }
        if ($r['sku'] !== '') {
            return (int) $this->db()->value('SELECT id FROM products WHERE sku = ? ORDER BY id LIMIT 1', [mb_substr($r['sku'], 0, 80)]);
        }
        return 0;
    }

    private function freeSku(string $sku): string
    {
        $sku = mb_substr(trim((string) preg_replace('/\s+/', '-', $sku)), 0, 70);
        if ($sku === '') {
            $sku = 'SPG-' . strtoupper(bin2hex(random_bytes(3)));
        }
        $try = $sku;
        for ($i = 2; $this->db()->value('SELECT id FROM products WHERE sku = ?', [$try]); $i++) {
            $try = $sku . '-' . $i;
        }
        return $try;
    }

    public function productName(array $s, string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($name, ENT_QUOTES, 'UTF-8'))));
        $prefix = trim((string) ($s['options']['name_prefix'] ?? ''));
        if ($prefix !== '' && !str_starts_with(tr_lower($name), tr_lower($prefix))) {
            $name = $prefix . ' ' . $name;
        }
        return mb_substr($name, 0, 250);
    }

    private function queueImages(int $productId, array $urls, bool $replace): void
    {
        $this->app->queue()->push('importer.images', ['product_id' => $productId, 'urls' => array_slice($urls, 0, 12), 'replace' => $replace],
            0, 'importer.images.' . $productId, 3);
    }

    /** Kuyruk işi: ürün görsellerini indirip doğru ürüne bağlar. */
    public function images(array $payload, array $state = []): JobResult
    {
        $productId = (int) ($payload['product_id'] ?? 0);
        if (!$this->db()->value('SELECT id FROM products WHERE id = ?', [$productId])) {
            return JobResult::done('Ürün yok');
        }
        $media = $this->app->container->get('media');
        $catalog = $this->app->container->get('catalog');
        $name = (string) $this->db()->value('SELECT name FROM products WHERE id = ?', [$productId]);
        $ids = [];
        $errors = 0;
        foreach ((array) ($payload['urls'] ?? []) as $url) {
            try {
                $m = $media->storeFromUrl((string) $url, $name);
                $ids[] = (int) $m['id'];
            } catch (\Throwable $e) {
                $errors++;
                $this->app->logger()->log('warning', 'Ürün görseli indirilemedi: ' . $e->getMessage(), ['product' => $productId], 'import');
            }
        }
        if ($ids && !empty($payload['replace'])) {
            $this->db()->query('DELETE FROM product_images WHERE product_id = ? AND media_id NOT IN (' . implode(',', $ids) . ')', [$productId]);
        }
        foreach ($ids as $id) {
            $catalog->attachImage($productId, $id, $name);
        }
        $catalog->flush();
        return JobResult::done(count($ids) . ' görsel' . ($errors ? ", $errors hata" : ''));
    }

    // ---------------------------------------------------------------- eşleştirme

    /** Ham kaynak ürününü düz bir kayda çevirir. @return array<string, mixed> */
    /**
     * Birçok tedarikçi stok alanına adet değil 1 (var) / 0 (yok) yazar. Kaynağın ilk ürünlerinde stok hep 0 ya da 1 ise
     * 1 "stokta var" sayılır ve "Stok yoksa kaç adet sayılsın" değeri kullanılır; böylece her ürün "Son 1 ürün" görünmez.
     */
    private function detectBinaryStock(array $s, Source $reader): array
    {
        $path = $s['mapping']['stock'] ?? '';
        if ($path === '' || $path === []) {
            return $s;
        }
        $numbers = 0;
        $binary = true;
        foreach ($reader->items(0, 300) as $item) {
            $raw = trim((string) ($this->value($item, $path)[0] ?? ''));
            $n = Detector::number($raw);
            if ($raw === '' || $n === null || !preg_match('/\d/', $raw)) {
                continue;
            }
            $numbers++;
            if (!in_array((float) $n, [0.0, 1.0], true)) {
                $binary = false;
                break;
            }
        }
        $detected = $binary && $numbers >= 10 ? 1 : 0;
        if ((int) ($s['options']['stock_binary_detected'] ?? -1) !== $detected) {
            $o = $s['options'];
            $o['stock_binary_detected'] = $detected;
            $this->db()->update('import_sources', ['options' => json_encode($o, JSON_UNESCAPED_UNICODE)], ['id' => (int) $s['id']]);
            $s['options'] = $o;
        }
        return $s;
    }

    public function record(array $s, array $item): array
    {
        $m = $s['mapping'];
        $o = $s['options'];
        $first = fn(string $t) => trim(html_entity_decode((string) ($this->value($item, $m[$t] ?? '')[0] ?? ''), ENT_QUOTES, 'UTF-8'));
        $num = fn(string $t) => ($m[$t] ?? '') !== '' ? Detector::number($this->value($item, $m[$t])[0] ?? null) : null;

        $stockRaw = $first('stock');
        $stock = null;
        if (($m['stock'] ?? '') !== '') {
            $n = Detector::number($stockRaw);
            if ($n !== null && preg_match('/\d/', $stockRaw)) {
                $stock = max(0, (int) floor($n));
                $binary = $o['stock_binary'] === 'yes' || ($o['stock_binary'] === 'auto' && !empty($o['stock_binary_detected']));
                if ($binary && $stock === 1) {
                    $stock = (int) $o['in_stock_qty'];
                }
            } else {
                $t = Detector::norm($stockRaw);
                $stock = preg_match('/(yok|tukendi|outofstock|soldout|false|hayir|passive|pasif|0)$/', $t) ? 0
                    : (preg_match('/(var|instock|stokta|available|true|evet|mevcut|yes|active|aktif)/', $t) ? (int) $o['in_stock_qty'] : null);
            }
            if ($stock !== null && $stock < (int) $o['min_stock']) {
                $stock = 0;
            }
        }
        $priceRaw = $first('price');
        $currency = $first('currency');
        if ($currency === '' && preg_match('/(USD|EUR|GBP|\$|€|£)/u', $priceRaw . ' ' . $first('cost'), $cm)) {
            $currency = $cm[1];
        }
        $images = [];
        foreach ((array) ($m['images'] ?? []) as $path) {
            foreach ($this->value($item, $path) as $v) {
                foreach (preg_split('/[\s,;|]+(?=https?:)/', trim((string) $v)) ?: [] as $u) {
                    $u = trim($u);
                    if (str_starts_with($u, '//')) {
                        $u = 'https:' . $u;
                    }
                    if (preg_match('~^https?://~i', $u)) {
                        $images[$u] = true;
                    }
                }
            }
        }
        $vat = $num('vat');
        $vat = $vat !== null ? (int) round($vat < 1 && $vat > 0 ? $vat * 100 : $vat) : (int) $o['default_vat'];
        $variant = [];
        foreach ((array) ($m['variant'] ?? []) as $path) {
            $val = trim((string) ($this->value($item, $path)[0] ?? ''));
            if ($val !== '') {
                $label = (string) preg_replace('~^.*/~', '', (string) $path);
                $label = Detector::norm($label);
                $label = match (true) {
                    str_contains($label, 'renk') || str_contains($label, 'color') || str_contains($label, 'colour') => 'Renk',
                    str_contains($label, 'beden') || str_contains($label, 'size') || str_contains($label, 'boyut') => 'Boyut',
                    str_contains($label, 'paket') || str_contains($label, 'adet') => 'Paket',
                    default => 'Seçenek',
                };
                $variant[$label] = mb_substr($val, 0, 60);
            }
        }
        $ext = $first('external_id');
        $sku = $first('sku');
        $barcode = (string) preg_replace('/\D/', '', $first('barcode'));
        return [
            'external_id' => mb_substr($ext !== '' ? $ext : ($sku !== '' ? $sku : $barcode), 0, 190),
            'sku' => mb_substr($sku, 0, 80), 'barcode' => mb_substr($barcode, 0, 60), 'name' => mb_substr($first('name'), 0, 250),
            'description' => (string) ($this->value($item, $m['description'] ?? '')[0] ?? ''), 'short_description' => mb_substr(strip_tags($first('short_description')), 0, 500),
            'price' => Detector::number($priceRaw), 'cost' => $num('cost'), 'compare' => $num('compare_price'), 'currency' => $currency,
            'stock' => $stock, 'brand' => mb_substr($first('brand'), 0, 120), 'category' => $this->categoryPath($this->value($item, $m['category'] ?? [])),
            'images' => array_slice(array_keys($images), 0, 12), 'vat' => in_array($vat, [0, 1, 8, 10, 18, 20], true) ? $vat : (int) $o['default_vat'],
            'desi' => (float) ($num('desi') ?? 0), 'weight' => (float) ($num('weight') ?? 0), 'model' => mb_substr($first('model'), 0, 120),
            'specs' => Detector::specs($item), 'group' => mb_substr($first('group'), 0, 120), 'group_name' => mb_substr($first('group_name'), 0, 250), 'variant' => $variant,
        ];
    }

    /** @param string|list<string> $paths @return list<string> */
    public function value(array $item, string|array $paths): array
    {
        $out = [];
        foreach ((array) $paths as $p) {
            if ($p === '' || !array_key_exists($p, $item)) {
                continue;
            }
            foreach (Detector::values($item[$p]) as $v) {
                $out[] = $v;
            }
        }
        return $out;
    }

    /** "Ev > Süpürge > Robot", "Ev/Süpürge" ya da ayrı ayrı kategori1, kategori2 alanları → yol @return list<string> */
    public function categoryPath(array $values): array
    {
        $parts = [];
        foreach ($values as $v) {
            $v = trim(html_entity_decode(strip_tags((string) $v), ENT_QUOTES, 'UTF-8'));
            if ($v === '') {
                continue;
            }
            $split = preg_split('~\s*(?:>|»|›|\||\\\\|/(?=\s)|(?<=\s)/|-->|::)\s*~u', $v) ?: [$v];
            if (count($split) === 1 && substr_count($v, '/') >= 1 && !str_contains($v, ' ')) {
                $split = explode('/', $v);
            }
            foreach ($split as $p) {
                $p = trim($p);
                if ($p !== '' && !in_array(tr_lower($p), ['anasayfa', 'ana sayfa', 'home', 'tüm ürünler', 'tum urunler'], true) && !preg_match('/^\d+$/', $p)) {
                    $parts[] = mb_substr($p, 0, 150);
                }
            }
        }
        // tekrarları ayıkla: "Süpürge > Süpürge" ya da hem "Kategori" (tam yol) hem "Kategori 1-3" seçildiğinde
        // yolun ikinci kez eklenmesi ("A > B > C > A > B")
        $out = [];
        $seen = [];
        foreach ($parts as $p) {
            $k = slugify(tr_lower($p), '');
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = $p;
        }
        return array_slice($out, 0, 5);
    }

    /** Sitede en derin parçayla aynı adlı kategori varsa onu bulur. 0: bulunamadı */
    public function matchCategory(array $path): int
    {
        $all = $this->app->container->get('catalog')->categories();
        $byName = [];
        foreach ($all as $c) {
            $byName[slugify(tr_lower((string) $c['name']))][] = $c;
        }
        // yalnızca en derin parçaya bakılır: üst parça eşleşip ürün yanlış (fazla genel) kategoriye düşmesin
        for ($i = count($path) - 1; $i >= count($path) - 1 && $i >= 0; $i--) {
            $key = slugify(tr_lower($path[$i]));
            if (!empty($byName[$key])) {
                // birden çok eşleşmede üst kategorisi de uyanı seç
                if (count($byName[$key]) > 1 && $i > 0) {
                    $parentKey = slugify(tr_lower($path[$i - 1]));
                    foreach ($byName[$key] as $c) {
                        $parent = $c['parent_id'] ? ($all[$c['parent_id']] ?? null) : null;
                        if ($parent && slugify(tr_lower((string) $parent['name'])) === $parentKey) {
                            return (int) $c['id'];
                        }
                    }
                }
                return (int) $byName[$key][0]['id'];
            }
        }
        return 0;
    }

    /** Kategori: elle eşleştirme > aynı adlı kategori > yeni oluştur. -1: bu kategori aktarılmaz */
    private function resolveCategory(array $s, array $path): int
    {
        $key = implode(' > ', $path);
        if (isset($this->catCache[$s['id']][$key])) {
            return $this->catCache[$s['id']][$key];
        }
        $map = $s['category_map'];
        $id = isset($map[$key]) ? (int) $map[$key] : 0;
        if ($id > 0 && !$this->db()->value('SELECT id FROM categories WHERE id = ?', [$id])) {
            $id = 0;
        }
        if ($id === 0) {
            $id = $this->matchCategory($path);
        }
        if ($id === 0 && !empty($s['options']['create_categories'])) {
            $id = $this->createCategoryPath($path, (int) $s['options']['base_category_id']);
        }
        if (isset($map[$key]) && (int) $map[$key] === -1) {
            $id = -1;
        }
        if (!isset($map[$key]) || ((int) $map[$key] === 0 && $id > 0)) {
            // otomatik bulunan eşleşmeyi kaydet: yönetim panelinde görünür, elle değiştirilebilir
            $map[$key] = $id;
            $this->saveSource(['category_map' => $map], (int) $s['id']);
        }
        return $this->catCache[$s['id']][$key] = $id;
    }

    private function createCategoryPath(array $path, int $parentId): int
    {
        $db = $this->db();
        $catalog = $this->app->container->get('catalog');
        $id = $parentId;
        foreach ($path as $name) {
            $name = self::cleanName((string) $name);
            $existing = null;
            foreach ($db->all('SELECT id, name FROM categories WHERE parent_id = ?', [$id]) as $c) {
                if (slugify((string) $c['name'], '') === slugify($name, '')) {
                    $existing = (int) $c['id'];
                    break;
                }
            }
            if ($existing) {
                $id = $existing;
                continue;
            }
            $now = $db->now();
            $id = $db->insert('categories', ['parent_id' => $id, 'name' => $name, 'slug' => $catalog->uniqueSlug('categories', slugify($name, 'kategori')),
                'description' => '', 'image_id' => 0, 'sort' => 0, 'active' => 1, 'in_menu' => 1, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0,
                'created_at' => $now, 'updated_at' => $now]);
        }
        $catalog->flush();
        return $id;
    }

    /**
     * Tedarikçi verisindeki bozuk büyük/küçük harf dönüşümlerini düzeltir: İngilizce kelimelerde
     * Türkçe "ı" kalması ("Hikıng" → "Hiking"), fazla boşluklar.
     */
    public static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        // "-ıng" Türkçede yok; İngilizce "-ing" ekinin bozulmuş hâli (kelimenin öncesi de düzeltilir: Hıkıng → Hiking)
        return (string) preg_replace_callback('/\b([\p{L}]*?)ıng(s?)\b/u', function ($m) {
            return strtr($m[1], ['ı' => 'i', 'I' => 'I']) . 'ing' . $m[2];
        }, $name);
    }

    private function resolveBrand(string $name, bool $create): int
    {
        $name = self::cleanName($name);
        $key = slugify($name, '');   // "Hikıng" ile panelde düzeltilen "Hiking" aynı marka sayılır
        if ($key === '') {
            return 0;
        }
        if (isset($this->brandCache[$key])) {
            return $this->brandCache[$key];
        }
        foreach ($this->db()->all('SELECT id, name FROM brands') as $b) {
            if (slugify((string) $b['name'], '') === $key) {
                return $this->brandCache[$key] = (int) $b['id'];
            }
        }
        if (!$create) {
            return $this->brandCache[$key] = 0;
        }
        $now = $this->db()->now();
        $id = $this->db()->insert('brands', ['name' => trim($name), 'slug' => $this->app->container->get('catalog')->uniqueSlug('brands', slugify($name, 'marka')),
            'logo_id' => 0, 'card_image_id' => 0, 'color' => '', 'description' => '', 'active' => 1, 'featured' => 0, 'sort' => 0, 'seo_title' => '',
            'seo_description' => '', 'legacy_id' => 0, 'created_at' => $now, 'updated_at' => $now]);
        return $this->brandCache[$key] = $id;
    }

    /** @return array{price: float, compare: float, cost: float}|null */
    private function price(array $s, array $r, array $rates, array $catIds = []): ?array
    {
        return Pricing::calculate($r['cost'], $r['price'], $r['compare'], (string) $r['currency'], (int) $r['vat'], $s['options'], $s['rules'], $rates,
            $catIds, (string) $r['brand']);
    }
}
