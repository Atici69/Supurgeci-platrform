<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Media\MediaController;
use Sp\Modules\System\AdminController as BaseAdmin;

/** Yönetim: Katalog › Ürün aktarımı (XML Hub, Excel, CSV, tedarikçi sitesi) */
final class AdminController extends BaseAdmin
{
    private function imp(): Importer
    {
        return $this->app->container->get('importer');
    }

    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $sources = $this->imp()->sources();
        foreach ($sources as &$s) {
            $s['products'] = (int) $db->value('SELECT COUNT(*) FROM import_links WHERE source_id = ?', [$s['id']]);
            $s['run'] = $db->first('SELECT * FROM import_runs WHERE source_id = ? ORDER BY id DESC LIMIT 1', [$s['id']]);
        }
        unset($s);
        return $this->page('importer::admin/index', 'Ürün aktarımı', [
            'sources' => $sources, 'rates' => Currency::rates($this->app), 'ratesAt' => setting('import.tcmb.updated_at'),
            'manual' => ['usd' => setting('import.rate.usd'), 'eur' => setting('import.rate.eur'), 'gbp' => setting('import.rate.gbp')],
            'missingImages' => (int) $db->value('SELECT COUNT(*) FROM products p WHERE p.active = 1 AND NOT EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id)'),
            'pendingImages' => (int) $db->value("SELECT COUNT(*) FROM jobs WHERE type = 'importer.images' AND status IN ('pending', 'running')"),
        ]);
    }

    public function create(Request $r): Response
    {
        $type = $r->str('type');
        if (!isset($this->imp()->types()[$type]) || $type === 'marketplace') {
            return $this->redirect('/yonetim/aktarim', 'Kaynak türünü seçin.', 'error');
        }
        $name = trim($r->str('name')) ?: 'Kaynak ' . date('d.m.Y H:i');
        $url = trim($r->str('url'));
        $file = '';
        try {
            $up = MediaController::normalizeFiles($r->files['file'] ?? [])[0] ?? null;
            if ($up && ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $file = $this->imp()->storeUpload($up, $type);
            }
            if ($url === '' && $file === '') {
                return $this->redirect('/yonetim/aktarim', $type === 'site' ? 'Site haritası adresini girin.' : 'Dosya adresi girin ya da dosya yükleyin.', 'error');
            }
            if ($url !== '' && !preg_match('~^https?://~i', $url)) {
                return $this->redirect('/yonetim/aktarim', 'Adres http:// ya da https:// ile başlamalı.', 'error');
            }
            $opt = Importer::DEFAULT_OPTIONS;
            if ($type === 'site') {
                $opt['site_pattern'] = trim($r->str('site_pattern'));
            }
            $id = $this->imp()->saveSource(['name' => mb_substr($name, 0, 120), 'type' => $type, 'url' => mb_substr($url, 0, 1000), 'file_path' => $file,
                'supplier' => mb_substr(trim($r->str('supplier')), 0, 120), 'options' => $opt, 'schedule_minutes' => $url !== '' ? 360 : 0, 'active' => 1]);
            Activity::log('importer.source_created', 'import_source', $id, ['name' => $name]);
        } catch (\Throwable $e) {
            return $this->redirect('/yonetim/aktarim', $e->getMessage(), 'error');
        }
        try {
            $d = $this->imp()->analyze($id);
            return $this->redirect('/yonetim/aktarim/' . $id, $d['count'] . ' ürün bulundu, alanlar otomatik eşleştirildi. Önizlemeyi kontrol edip "Aktarımı başlat"a basın.');
        } catch (\Throwable $e) {
            return $this->redirect('/yonetim/aktarim/' . $id, 'Kaynak kaydedildi ama okunamadı: ' . $e->getMessage(), 'error');
        }
    }

    public function edit(Request $r): Response
    {
        $s = $this->imp()->source((int) $r->param('id'));
        if (!$s) {
            return $this->redirect('/yonetim/aktarim', 'Kaynak bulunamadı.', 'error');
        }
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        return $this->page('importer::admin/edit', $s['name'], [
            's' => $s, 'targets' => Detector::TARGETS, 'multi' => Detector::MULTI, 'categoryOptions' => $catalog->categoryOptions(),
            'brands' => $db->all('SELECT id, name FROM brands ORDER BY name'), 'rounding' => Pricing::ROUNDING,
            'runs' => $db->all('SELECT * FROM import_runs WHERE source_id = ? ORDER BY id DESC LIMIT 10', [$s['id']]),
            'products' => (int) $db->value('SELECT COUNT(*) FROM import_links WHERE source_id = ?', [$s['id']]),
            'rates' => Currency::rates($this->app),
        ]);
    }

    public function save(Request $r): Response
    {
        $id = (int) $r->param('id');
        $s = $this->imp()->source($id);
        if (!$s) {
            return $this->redirect('/yonetim/aktarim', 'Kaynak bulunamadı.', 'error');
        }
        $mapping = [];
        foreach (array_keys(Detector::TARGETS) as $t) {
            $v = $r->input('map_' . $t);
            if (in_array($t, Detector::MULTI, true)) {
                $vals = array_values(array_filter(array_map('strval', (array) $v), 'strlen'));
                if ($vals) {
                    $mapping[$t] = $vals;
                }
            } elseif (is_string($v) && $v !== '') {
                $mapping[$t] = $v;
            }
        }
        $catMap = $s['category_map'];
        foreach ((array) $r->input('cat', []) as $hash => $val) {
            $key = (string) $r->input('catkey.' . $hash, '');
            if ($key !== '' && array_key_exists($key, $catMap)) {
                $catMap[$key] = (int) $val;
            }
        }
        $rules = [];
        foreach ((array) $r->input('rules', []) as $row) {
            $pct = trim((string) ($row['percent'] ?? ''));
            $fix = trim((string) ($row['fixed'] ?? ''));
            if ($pct === '' && $fix === '') {
                continue;
            }
            $rules[] = ['category_id' => (int) ($row['category_id'] ?? 0), 'brand' => mb_substr(trim((string) ($row['brand'] ?? '')), 0, 120),
                'min' => Detector::number($row['min'] ?? '') ?? '', 'max' => Detector::number($row['max'] ?? '') ?? '',
                'percent' => (float) (Detector::number($pct) ?? 0), 'fixed' => (float) (Detector::number($fix) ?? 0)];
        }
        $o = $s['options'];
        foreach (['currency', 'price_base', 'rounding', 'compare_mode', 'name_prefix', 'missing', 'item_condition', 'site_pattern', 'stock_binary'] as $k) {
            $o[$k] = mb_substr(trim($r->str('opt_' . $k)), 0, 190);
        }
        foreach (['default_percent', 'default_fixed', 'compare_percent'] as $k) {
            $o[$k] = (float) (Detector::number($r->str('opt_' . $k)) ?? 0);
        }
        foreach (['default_vat', 'in_stock_qty', 'min_stock', 'base_category_id', 'site_delay_ms'] as $k) {
            $o[$k] = max(0, $r->int('opt_' . $k));
        }
        foreach (['prices_include_vat', 'create_new', 'update_price', 'update_stock', 'update_name', 'update_description', 'update_images', 'update_category',
            'create_categories', 'create_brands', 'skip_without_image', 'skip_out_of_stock_new', 'new_active'] as $k) {
            $o[$k] = $r->input('opt_' . $k) ? 1 : 0;
        }
        if (!in_array($o['stock_binary'], ['auto', 'yes', 'no'], true)) {
            $o['stock_binary'] = 'auto';
        }
        if (!isset(Pricing::ROUNDING[$o['rounding']])) {
            $o['rounding'] = 'x90';
        }
        if (!in_array($o['missing'], ['stock0', 'passive', 'none'], true)) {
            $o['missing'] = 'stock0';
        }
        $url = trim($r->str('url'));
        if (!isset(Importer::TYPES[$s['type']])) {
            $url = $s['url'];   // modül kaynağı (ör. pazaryeri): adres değişmez
        } elseif ($url !== '' && !preg_match('~^https?://~i', $url)) {
            return $this->redirect('/yonetim/aktarim/' . $id, 'Adres http:// ya da https:// ile başlamalı.', 'error');
        }
        $this->imp()->saveSource([
            'name' => mb_substr(trim($r->str('name')) ?: $s['name'], 0, 120), 'supplier' => mb_substr(trim($r->str('supplier')), 0, 120), 'url' => mb_substr($url, 0, 1000),
            'item_path' => mb_substr(trim($r->str('item_path')), 0, 255), 'schedule_minutes' => max(0, $r->int('schedule_minutes')), 'active' => $r->input('active') ? 1 : 0,
            'mapping' => $mapping, 'category_map' => $catMap, 'rules' => $rules, 'options' => $o,
        ], $id);
        Activity::log('importer.source_saved', 'import_source', $id);
        return $this->redirect('/yonetim/aktarim/' . $id, 'Kaydedildi.');
    }

    public function analyze(Request $r): Response
    {
        $id = (int) $r->param('id');
        try {
            $d = $this->imp()->analyze($id);
            return $this->redirect('/yonetim/aktarim/' . $id, $d['count'] . ' ürün bulundu. Yeni alanlar otomatik eşleştirildi, elle yaptığınız eşleştirmeler korundu.');
        } catch (\Throwable $e) {
            return $this->redirect('/yonetim/aktarim/' . $id, 'Kaynak okunamadı: ' . $e->getMessage(), 'error');
        }
    }

    public function upload(Request $r): Response
    {
        $id = (int) $r->param('id');
        $s = $this->imp()->source($id);
        $up = MediaController::normalizeFiles($r->files['file'] ?? [])[0] ?? null;
        if (!$s || !$up) {
            return $this->redirect('/yonetim/aktarim/' . $id, 'Dosya seçin.', 'error');
        }
        try {
            $name = $this->imp()->storeUpload($up, $s['type']);
            if ($s['file_path'] !== '') {
                @unlink($this->imp()->dir() . '/' . basename($s['file_path']));
            }
            $this->imp()->saveSource(['file_path' => $name, 'url' => ''], $id);
            $this->imp()->analyze($id);
        } catch (\Throwable $e) {
            return $this->redirect('/yonetim/aktarim/' . $id, $e->getMessage(), 'error');
        }
        return $this->redirect('/yonetim/aktarim/' . $id, 'Yeni dosya yüklendi ve incelendi.');
    }

    public function run(Request $r): Response
    {
        $id = (int) $r->param('id');
        if (!$this->imp()->source($id)) {
            return $this->redirect('/yonetim/aktarim', 'Kaynak bulunamadı.', 'error');
        }
        $runId = $this->imp()->start($id, 'manual');
        Activity::log('importer.run', 'import_source', $id, ['run' => $runId]);
        // İlk parçayı hemen işle; kalanı arka planda (cron) devam eder
        $this->app->queue()->work(15, 'importer.run');
        return $this->redirect('/yonetim/aktarim/calisma/' . $runId, 'Aktarım başladı. Sayfayı kapatabilirsiniz, arka planda devam eder.');
    }

    public function runPage(Request $r): Response
    {
        $db = $this->app->db();
        $run = $db->first('SELECT * FROM import_runs WHERE id = ?', [(int) $r->param('id')]);
        if (!$run) {
            return $this->redirect('/yonetim/aktarim', 'Çalıştırma bulunamadı.', 'error');
        }
        if (in_array($run['status'], ['queued', 'running'], true) && $r->str('ilerlet') === '1') {
            $this->app->queue()->work(15, 'importer.run');
            $run = $db->first('SELECT * FROM import_runs WHERE id = ?', [$run['id']]);
        }
        $s = $this->imp()->source((int) $run['source_id']);
        $filter = in_array($r->str('durum'), ['error', 'skipped'], true) ? $r->str('durum') : '';
        $items = $db->all('SELECT * FROM import_items WHERE run_id = ?' . ($filter ? ' AND status = ?' : '') . ' ORDER BY id LIMIT 500',
            $filter ? [$run['id'], $filter] : [$run['id']]);
        return $this->page('importer::admin/run', ($s['name'] ?? 'Aktarım') . ' · çalıştırma #' . $run['id'], ['run' => $run, 's' => $s, 'items' => $items, 'filter' => $filter]);
    }

    public function runStatus(Request $r): Response
    {
        $run = $this->app->db()->first('SELECT id, status, total, processed, created, updated, unchanged, skipped, errors, deactivated, message FROM import_runs WHERE id = ?', [(int) $r->param('id')]);
        return $run ? Response::json(['data' => $run]) : Response::json(['error' => 'Bulunamadı'], 404);
    }

    public function cancel(Request $r): Response
    {
        $this->imp()->cancel((int) $r->param('id'));
        return $this->redirect('/yonetim/aktarim/calisma/' . (int) $r->param('id'), 'Aktarım durduruldu.');
    }

    public function delete(Request $r): Response
    {
        $id = (int) $r->param('id');
        $this->imp()->deleteSource($id);
        Activity::log('importer.source_deleted', 'import_source', $id);
        return $this->redirect('/yonetim/aktarim', 'Kaynak silindi. Aktarılmış ürünler sitede kaldı.');
    }

    public function rates(Request $r): Response
    {
        foreach (['usd', 'eur', 'gbp'] as $c) {
            $v = Detector::number($r->str($c));
            $this->app->settings()->set('import.rate.' . $c, $v && $v > 0 ? (string) $v : '');
        }
        $msg = 'Kurlar kaydedildi.';
        if ($r->input('refresh')) {
            $msg .= Currency::refresh($this->app) ? ' TCMB kurları güncellendi.' : ' TCMB kurlarına şu an ulaşılamadı, elle girilen ya da son kurlar kullanılıyor.';
        }
        return $this->redirect('/yonetim/aktarim', $msg);
    }

    /** Katalog dışa aktarım: Excel'in doğru açacağı UTF-8 BOM'lu, ; ayraçlı CSV. Aynı dosya geri yüklenebilir (alanlar otomatik tanınır). */
    public function export(Request $r): Response
    {
        $db = $this->app->db();
        $rows = $db->all('SELECT p.*, b.name AS brand_name FROM products p LEFT JOIN brands b ON b.id = p.brand_id ORDER BY p.id LIMIT 50000');
        $catalog = $this->app->container->get('catalog');
        $media = $this->app->container->get('media');
        $head = ['Stok kodu', 'Barkod', 'Ürün adı', 'Marka', 'Kategori', 'Satış fiyatı', 'Piyasa fiyatı', 'Alış fiyatı', 'KDV', 'Stok', 'Desi', 'Durum', 'Görseller', 'Açıklama'];
        $out = "\xEF\xBB\xBF" . implode(';', $head) . "\r\n";
        $cell = fn($c) => '"' . str_replace('"', '""', (string) preg_replace('/^([=+\-@])/', "'$1", (string) $c)) . '"';
        foreach ($rows as $p) {
            $path = $p['category_id'] ? implode(' > ', array_column($catalog->categoryPath((int) $p['category_id']), 'name')) : '';
            $imgs = array_map(fn($i) => $media->url($i['path']), $db->all('SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id WHERE pi.product_id = ? ORDER BY pi.sort', [$p['id']]));
            $cells = [$p['sku'], $p['barcode'], $p['name'], $p['brand_name'] ?? '', $path, number_format((float) $p['price'], 2, ',', ''),
                number_format((float) $p['compare_price'], 2, ',', ''), number_format((float) $p['cost'], 2, ',', ''), $p['vat_rate'], $p['stock'],
                $p['desi'], $p['active'] ? 'Aktif' : 'Pasif', implode(' ', $imgs), $p['description']];
            $out .= implode(';', array_map($cell, $cells)) . "\r\n";
        }
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="urunler-' . date('Ymd') . '.csv"']);
    }
}
