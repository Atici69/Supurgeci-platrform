<?php
declare(strict_types=1);

namespace Sp\Modules\Buyback;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    private function bb(): Buyback
    {
        return $this->app->container->get('buyback');
    }

    public function index(Request $r): Response
    {
        $status = isset(Buyback::STATUSES[$r->str('durum')]) ? $r->str('durum') : '';
        $q = trim($r->str('q'));
        $where = [];
        $args = [];
        if ($status !== '') {
            $where[] = 'status = ?';
            $args[] = $status;
        }
        if ($q !== '') {
            $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ? OR model_text LIKE ? OR brand_text LIKE ?)';
            array_push($args, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
        }
        $sql = 'SELECT r.*, (SELECT COUNT(*) FROM bb_files f WHERE f.request_id = r.id) AS file_count FROM bb_requests r'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY r.id DESC LIMIT 300';
        $counts = [];
        foreach ($this->app->db()->all('SELECT status, COUNT(*) AS n FROM bb_requests GROUP BY status') as $c) {
            $counts[$c['status']] = (int) $c['n'];
        }
        $models = (int) $this->app->db()->value('SELECT COUNT(*) FROM bb_models WHERE active = 1');
        $priced = (int) $this->app->db()->value('SELECT COUNT(*) FROM bb_models WHERE active = 1 AND new_price > 0');
        return $this->page('buyback::admin/index', 'Robotunu sat', ['rows' => $this->app->db()->all($sql, $args), 'status' => $status, 'q' => $q,
            'counts' => $counts, 'models' => $models, 'priced' => $priced]);
    }

    public function show(Request $r): Response
    {
        $req = $this->app->db()->first('SELECT * FROM bb_requests WHERE id = ?', [(int) $r->param('id')]);
        if (!$req) {
            return $this->redirect('/yonetim/robotunu-sat', 'Talep bulunamadı.', 'error');
        }
        $model = (int) $req['model_id'] ? $this->app->db()->first('SELECT * FROM bb_models WHERE id = ?', [$req['model_id']]) : null;
        return $this->page('buyback::admin/show', 'Talep #' . $req['id'], ['r' => $req, 'model' => $model, 'policy' => $this->bb()->policy(), 'files' => $this->bb()->files((int) $req['id'])]);
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $num = fn(string $k) => Buyback::number($r->str($k));
        $err = $this->bb()->update($id, $r->str('status'), $num('offer_min'), $num('offer_max'), $num('final_price'), $r->str('admin_note'), (bool) $r->input('notify'));
        return $this->redirect('/yonetim/robotunu-sat/talep/' . $id, $err ?? 'Talep güncellendi.', $err ? 'error' : 'success');
    }

    /** Müşterinin yüklediği fotoğraf ya da video (yalnızca panelden). */
    public function file(Request $r): Response
    {
        $f = $this->bb()->filePath((int) $r->param('id'));
        if (!$f) {
            return $this->redirect('/yonetim/robotunu-sat', 'Dosya bulunamadı.', 'error');
        }
        $types = ['jpg' => 'image/jpeg', 'heic' => 'image/heic', 'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm'];
        $ext = pathinfo((string) $f['path'], PATHINFO_EXTENSION);
        $inline = in_array($ext, ['jpg', 'mp4', 'webm'], true);
        return new Response((string) file_get_contents($f['abs']), 200, ['Content-Type' => $types[$ext] ?? 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="talep-' . $f['request_id'] . '-' . $f['id'] . '.' . $ext . '"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function models(Request $r): Response
    {
        $brand = (int) $r->input('marka');
        $q = trim($r->str('q'));
        $sql = 'SELECT m.*, b.name AS brand FROM bb_models m JOIN bb_brands b ON b.id = m.brand_id WHERE 1 = 1';
        $args = [];
        if ($brand) {
            $sql .= ' AND m.brand_id = ?';
            $args[] = $brand;
        }
        if ($q !== '') {
            $sql .= ' AND m.name LIKE ?';
            $args[] = "%$q%";
        }
        if ($r->str('fiyat') === 'yok') {
            $sql .= ' AND m.new_price <= 0';
        }
        return $this->page('buyback::admin/models', 'Robot modelleri ve sıfır fiyatları', ['rows' => $this->app->db()->all($sql . ' ORDER BY b.sort, b.name, m.sort, m.name LIMIT 600', $args),
            'brands' => $this->app->db()->all('SELECT * FROM bb_brands ORDER BY sort, name'), 'brand' => $brand, 'q' => $q, 'missing' => $r->str('fiyat') === 'yok', 'policy' => $this->bb()->policy()]);
    }

    public function saveModel(Request $r): Response
    {
        $db = $this->app->db();
        $id = (int) $r->input('id');
        $brandId = (int) $r->input('brand_id');
        if ($r->str('new_brand') !== '') {
            $name = mb_substr(trim($r->str('new_brand')), 0, 80);
            $brandId = (int) $db->value('SELECT id FROM bb_brands WHERE slug = ?', [slugify($name, 'marka')])
                ?: $db->insert('bb_brands', ['name' => $name, 'slug' => slugify($name, 'marka'), 'active' => 1, 'sort' => 99, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        $name = mb_substr(trim($r->str('name')), 0, 120);
        if (!$brandId || $name === '') {
            return $this->redirect('/yonetim/robotunu-sat/modeller', 'Marka ve model adı gerekli.', 'error');
        }
        $price = Buyback::number($r->str('new_price'));
        $old = $id ? $db->first('SELECT * FROM bb_models WHERE id = ?', [$id]) : null;
        $row = ['brand_id' => $brandId, 'name' => $name, 'release_year' => max(0, (int) $r->input('release_year')), 'new_price' => max(0, $price),
            'price_source' => mb_substr(trim($r->str('price_source')), 0, 190), 'active' => $r->input('active') ? 1 : 0, 'updated_at' => $db->now()];
        if (!$old || (float) $old['new_price'] !== $row['new_price'] || $old['price_source'] !== $row['price_source']) {
            $row['price_date'] = $row['new_price'] > 0 ? date('Y-m-d') : null;
        }
        if ($r->input('delete') && $old) {
            if ($db->value('SELECT id FROM bb_requests WHERE model_id = ?', [$id])) {
                $db->update('bb_models', ['active' => 0, 'updated_at' => $db->now()], ['id' => $id]);
                return $this->redirect('/yonetim/robotunu-sat/modeller', 'Bu modelle gelen talepler olduğu için silinmedi, listeden kaldırıldı.');
            }
            $db->delete('bb_models', ['id' => $id]);
            return $this->redirect('/yonetim/robotunu-sat/modeller', 'Model silindi.');
        }
        if ($old) {
            $db->update('bb_models', $row, ['id' => $id]);
        } else {
            $id = $db->insert('bb_models', $row + ['sort' => 99, 'created_at' => $db->now()]);
        }
        Activity::log('buyback.model', 'bb_models', $id);
        return $this->redirect('/yonetim/robotunu-sat/modeller' . ($brandId ? '?marka=' . $brandId : ''), 'Model kaydedildi.');
    }

    /** CSV ya da Excel ile toplu model ve fiyat. */
    public function import(Request $r): Response
    {
        $f = $r->files['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || (int) $f['size'] > 10 * 1024 * 1024) {
            return $this->redirect('/yonetim/robotunu-sat/modeller', 'Dosya yüklenemedi (en fazla 10 MB).', 'error');
        }
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        $tmp = (string) $f['tmp_name'];
        try {
            $rows = self::readSheet($tmp, $ext);
        } catch (\Throwable $e) {
            return $this->redirect('/yonetim/robotunu-sat/modeller', 'Dosya okunamadı: ' . $e->getMessage(), 'error');
        }
        $res = $this->bb()->importRows($rows);
        Activity::log('buyback.import', 'bb_models', 0, ['added' => $res['added'], 'updated' => $res['updated']]);
        $msg = $res['added'] . ' model eklendi, ' . $res['updated'] . ' model güncellendi.' . ($res['errors'] ? ' Atlanan: ' . implode('; ', array_slice($res['errors'], 0, 5)) : '');
        return $this->redirect('/yonetim/robotunu-sat/modeller', $msg, $res['errors'] ? 'warning' : 'success');
    }

    /** @return list<array<string, string>> başlıkları sadeleştirilmiş satırlar */
    public static function readSheet(string $file, string $ext): array
    {
        $key = fn(string $h) => trim((string) preg_replace('/[^a-z0-9]+/', '_', strtr(mb_strtolower(trim($h)), ['ı' => 'i', 'ş' => 's', 'ç' => 'c', 'ö' => 'o', 'ü' => 'u', 'ğ' => 'g', 'i̇' => 'i'])), '_');
        $alias = ['sifir_fiyati' => 'sifir_fiyat', 'fiyat' => 'sifir_fiyat', 'yeni_fiyat' => 'sifir_fiyat', 'cikis_yil' => 'cikis_yili', 'yil' => 'cikis_yili', 'kaynak_adi' => 'kaynak', 'fiyat_tarihi' => 'tarih'];
        $out = [];
        if ($ext === 'xlsx' && class_exists(\Sp\Modules\Importer\Reader\XlsxSource::class)) {
            $src = new \Sp\Modules\Importer\Reader\XlsxSource($file);
            foreach ($src->items() as $item) {
                $row = [];
                foreach ($item as $h => $v) {
                    $k = $key((string) $h);
                    $row[$alias[$k] ?? $k] = is_array($v) ? (string) reset($v) : (string) $v;
                }
                $out[] = $row;
            }
            return $out;
        }
        if (!in_array($ext, ['csv', 'txt'], true)) {
            throw new \RuntimeException('CSV ya da Excel (xlsx) dosyası yükleyin.');
        }
        $fh = fopen($file, 'r');
        if (!$fh) {
            throw new \RuntimeException('dosya açılamadı');
        }
        $first = (string) fgets($fh);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first) ?? $first;
        $delim = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
        $head = array_map(fn($h) => $alias[$key((string) $h)] ?? $key((string) $h), str_getcsv($first, $delim, '"', ''));
        while (($line = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($line === [null] || $line === ['']) {
                continue;
            }
            $out[] = array_combine($head, array_pad(array_slice($line, 0, count($head)), count($head), ''));
        }
        fclose($fh);
        return $out;
    }

    public function export(Request $r): Response
    {
        $rows = $this->app->db()->all('SELECT b.name AS marka, m.name AS model, m.new_price, m.release_year, m.price_source, m.price_date FROM bb_models m JOIN bb_brands b ON b.id = m.brand_id ORDER BY b.sort, b.name, m.sort, m.name');
        $out = "\xEF\xBB\xBF" . "marka;model;sifir_fiyat;cikis_yili;kaynak;tarih\n";
        foreach ($rows as $m) {
            $cells = [$m['marka'], $m['model'], (float) $m['new_price'] > 0 ? number_format((float) $m['new_price'], 0, ',', '') : '', (int) $m['release_year'] ?: '', $m['price_source'],
                $m['price_date'] ? date('d.m.Y', strtotime((string) $m['price_date'])) : ''];
            $out .= implode(';', array_map(fn($c) => '"' . str_replace('"', '""', ltrim((string) $c, '=+-@')) . '"', $cells)) . "\n";
        }
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="robot-modelleri-' . date('Y-m-d') . '.csv"']);
    }

    public function policy(Request $r): Response
    {
        $bb = $this->bb();
        $example = $bb->estimate(35000, 'good', ['box', 'invoice']);
        return $this->page('buyback::admin/policy', 'Robotunu sat ayarları', ['policy' => $bb->policy(), 'limits' => $bb->limits(), 'example' => $example,
            'uploadMax' => \Sp\Core\Support\Env::ini('upload_max_filesize', '?'), 'postMax' => \Sp\Core\Support\Env::ini('post_max_size', '?')]);
    }

    public function savePolicy(Request $r): Response
    {
        $num = fn(mixed $v) => is_numeric(str_replace(',', '.', (string) $v)) ? (float) str_replace(',', '.', (string) $v) : null;
        $policy = [];
        foreach (['range_percent', 'age_free_years', 'age_points_per_year', 'min_percent', 'max_percent', 'round_to'] as $k) {
            if (($v = $num($r->input($k))) !== null) {
                $policy[$k] = max(0, $v);
            }
        }
        foreach (Buyback::DEFAULT_POLICY['conditions'] as $code => $_) {
            if (($v = $num($r->input('cond_' . $code))) !== null) {
                $policy['conditions'][$code]['percent'] = max(0, min(100, $v));
            }
        }
        foreach (Buyback::DEFAULT_POLICY['options'] as $code => $_) {
            if (($v = $num($r->input('opt_' . $code))) !== null) {
                $policy['options'][$code]['points'] = max(-50, min(50, $v));
            }
        }
        if (isset($policy['min_percent'], $policy['max_percent']) && $policy['max_percent'] < $policy['min_percent']) {
            return $this->redirect('/yonetim/robotunu-sat/ayarlar', 'En yüksek oran en düşük orandan küçük olamaz.', 'error');
        }
        $limits = [];
        foreach (array_keys(Buyback::DEFAULT_LIMITS) as $k) {
            if (($v = $num($r->input('lim_' . $k))) !== null) {
                $limits[$k] = (int) $v;
            }
        }
        $this->app->settings()->set('buyback.policy', json_encode($policy, JSON_UNESCAPED_UNICODE));
        $this->app->settings()->set('buyback.limits', json_encode($limits));
        Activity::log('buyback.policy', 'settings', 0);
        return $this->redirect('/yonetim/robotunu-sat/ayarlar', 'Ayarlar kaydedildi.');
    }
}
