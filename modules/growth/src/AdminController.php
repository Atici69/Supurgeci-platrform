<?php
declare(strict_types=1);

namespace Sp\Modules\Growth;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    private function g(): Growth
    {
        return $this->app->container->get('growth');
    }

    /* ---------------------------------------------------------------- sorular */

    public function questions(Request $r): Response
    {
        $status = in_array($r->str('durum'), ['new', 'answered', 'hidden'], true) ? $r->str('durum') : 'new';
        return $this->page('growth::admin/questions', 'Ürün soruları', ['status' => $status,
            'rows' => $this->app->db()->all('SELECT q.*, p.name AS product_name, p.slug FROM product_questions q JOIN products p ON p.id = q.product_id WHERE q.status = ? ORDER BY q.id DESC LIMIT 200', [$status])]);
    }

    public function answer(Request $r): Response
    {
        $id = (int) $r->param('id');
        if ($r->input('hide')) {
            $this->app->db()->update('product_questions', ['status' => 'hidden', 'updated_at' => $this->app->db()->now()], ['id' => $id]);
            return $this->redirect('/yonetim/sorular', 'Soru gizlendi.');
        }
        $this->g()->answer($id, $r->str('answer'), (bool) $r->input('public'), (bool) $r->input('notify'));
        Activity::log('question.answered', 'product_questions', $id);
        return $this->redirect('/yonetim/sorular', 'Cevap kaydedildi.');
    }

    /* ---------------------------------------------------------------- takımlar */

    public function bundles(Request $r): Response
    {
        $b = $this->app->container->get('bundles');
        return $this->page('growth::admin/bundles', 'Takım ürünler', ['rows' => $b->all(), 'edit' => $r->int('id') ? $b->find($r->int('id')) : null]);
    }

    public function saveBundle(Request $r): Response
    {
        $items = [];
        foreach (preg_split('/\R/', $r->str('items')) ?: [] as $line) {
            if (!preg_match('/^\s*(\S+)\s*(?:[x×*]\s*(\d+))?\s*$/u', $line, $m)) {
                continue;
            }
            $pid = (int) $this->app->db()->value('SELECT id FROM products WHERE sku = ? OR barcode = ? ORDER BY id LIMIT 1', [$m[1], $m[1]]);
            if (!$pid) {
                return $this->redirect('/yonetim/takimlar' . ($r->int('id') ? '?id=' . $r->int('id') : ''), 'Ürün bulunamadı: ' . $m[1], 'error');
            }
            $items[] = ['product_id' => $pid, 'qty' => max(1, (int) ($m[2] ?? 1))];
        }
        $err = $this->app->container->get('bundles')->save($r->str('name'), (float) str_replace(',', '.', $r->str('discount_percent')), $items, (bool) $r->input('active'), $r->int('id'));
        return $err ? $this->redirect('/yonetim/takimlar' . ($r->int('id') ? '?id=' . $r->int('id') : ''), $err, 'error') : $this->redirect('/yonetim/takimlar', 'Takım kaydedildi.');
    }

    /* ---------------------------------------------------------------- koleksiyonlar */

    public function collections(Request $r): Response
    {
        $db = $this->app->db();
        $edit = $r->int('id') ? $db->first('SELECT * FROM collections WHERE id = ?', [$r->int('id')]) : null;
        if ($edit) {
            $edit['codes'] = implode("\n", array_column($db->all('SELECT p.sku FROM collection_products cp JOIN products p ON p.id = cp.product_id WHERE cp.collection_id = ? ORDER BY cp.sort', [$edit['id']]), 'sku'));
        }
        return $this->page('growth::admin/collections', 'Koleksiyonlar', ['edit' => $edit,
            'rows' => $db->all('SELECT c.*, (SELECT COUNT(*) FROM collection_products cp WHERE cp.collection_id = c.id) AS n FROM collections c ORDER BY c.sort, c.id DESC')]);
    }

    public function saveCollection(Request $r): Response
    {
        $ids = $this->g()->productIdsFromCodes($r->str('codes'));
        $err = $this->g()->saveCollection($r->str('name'), $r->str('slug'), $r->str('description'), $ids, (bool) $r->input('active'), $r->int('id'));
        return $err ? $this->redirect('/yonetim/koleksiyonlar', $err, 'error') : $this->redirect('/yonetim/koleksiyonlar', 'Koleksiyon kaydedildi (' . count($ids) . ' ürün).');
    }

    public function deleteCollection(Request $r): Response
    {
        $id = (int) $r->param('id');
        $this->app->db()->delete('collection_products', ['collection_id' => $id]);
        $this->app->db()->delete('collections', ['id' => $id]);
        return $this->redirect('/yonetim/koleksiyonlar', 'Koleksiyon silindi.');
    }

    /* ---------------------------------------------------------------- ortaklar */

    public function affiliates(Request $r): Response
    {
        $db = $this->app->db();
        $aff = $this->app->container->get('affiliates');
        $rows = $db->all('SELECT * FROM affiliates ORDER BY active DESC, id DESC');
        foreach ($rows as &$a) {
            $a['stats'] = $aff->stats((int) $a['id']);
        }
        return $this->page('growth::admin/affiliates', 'Satış ortakları', ['rows' => $rows,
            'edit' => $r->int('id') ? $db->first('SELECT * FROM affiliates WHERE id = ?', [$r->int('id')]) : null,
            'orders' => $db->all('SELECT ao.*, a.name AS affiliate, o.number, o.status AS order_status FROM affiliate_orders ao JOIN affiliates a ON a.id = ao.affiliate_id JOIN orders o ON o.id = ao.order_id ORDER BY ao.id DESC LIMIT 100')]);
    }

    public function saveAffiliate(Request $r): Response
    {
        $db = $this->app->db();
        $id = $r->int('id');
        $code = Affiliates::normalize($r->str('code'));
        if ($code === '') {
            $code = Affiliates::normalize(mb_substr(slugify($r->str('name'), 'ortak'), 0, 12)) . random_int(10, 99);
        }
        if (strlen($code) < 3 || $db->value('SELECT id FROM affiliates WHERE code = ? AND id <> ?', [$code, $id])) {
            return $this->redirect('/yonetim/ortaklar', 'Bu kod kullanılıyor ya da çok kısa.', 'error');
        }
        if (trim($r->str('name')) === '' || !filter_var($r->str('email'), FILTER_VALIDATE_EMAIL)) {
            return $this->redirect('/yonetim/ortaklar', 'Ad ve geçerli bir e-posta gerekli.', 'error');
        }
        $pct = (float) str_replace(',', '.', $r->str('commission_percent'));
        if ($pct < 0 || $pct > 50) {
            return $this->redirect('/yonetim/ortaklar', 'Komisyon %0 ile %50 arasında olmalı.', 'error');
        }
        $row = ['name' => mb_substr(trim($r->str('name')), 0, 120), 'email' => mb_strtolower(trim($r->str('email'))), 'code' => $code, 'commission_percent' => $pct,
            'cookie_days' => max(1, min(90, $r->int('cookie_days', 30))), 'note' => mb_substr($r->str('note'), 0, 2000), 'active' => $r->input('active') ? 1 : 0, 'updated_at' => $db->now()];
        if ($id) {
            $db->update('affiliates', $row, ['id' => $id]);
        } else {
            $id = $db->insert('affiliates', $row + ['token' => bin2hex(random_bytes(20)), 'clicks' => 0, 'created_at' => $db->now()]);
        }
        Activity::log('affiliate.saved', 'affiliates', $id);
        return $this->redirect('/yonetim/ortaklar', 'Ortak kaydedildi. Paylaşım bağlantısı: ' . url('/?ref=' . $code));
    }

    public function affiliateOrder(Request $r): Response
    {
        $status = $r->str('status');
        if (isset(Affiliates::STATUSES[$status])) {
            $this->app->db()->update('affiliate_orders', ['status' => $status, 'updated_at' => $this->app->db()->now()], ['id' => (int) $r->param('id')]);
            Activity::log('affiliate.order', 'affiliate_orders', (int) $r->param('id'), ['status' => $status]);
        }
        return $this->redirect('/yonetim/ortaklar', 'Komisyon durumu güncellendi.');
    }

    /* ---------------------------------------------------------------- çöp kutusu */

    public function trash(Request $r): Response
    {
        return $this->page('growth::admin/trash', 'Çöp kutusu', ['rows' => $this->app->db()->all('SELECT id, product_id, name, sku, created_at FROM product_trash ORDER BY id DESC LIMIT 300'),
            'days' => max(1, (int) setting('growth.trash_days', '30'))]);
    }

    public function restore(Request $r): Response
    {
        $err = $this->g()->restore((int) $r->param('id'));
        return $err ? $this->redirect('/yonetim/cop-kutusu', $err, 'error') : $this->redirect('/yonetim/cop-kutusu', 'Ürün geri getirildi.');
    }

    public function purge(Request $r): Response
    {
        $this->app->db()->delete('product_trash', ['id' => (int) $r->param('id')]);
        return $this->redirect('/yonetim/cop-kutusu', 'Kayıt kalıcı olarak silindi.');
    }

    /* ---------------------------------------------------------------- pop-up */

    public function popups(Request $r): Response
    {
        $db = $this->app->db();
        return $this->page('growth::admin/popups', 'Süreli pop-up', ['rows' => $db->all('SELECT * FROM popups ORDER BY active DESC, id DESC'),
            'edit' => $r->int('id') ? $db->first('SELECT * FROM popups WHERE id = ?', [$r->int('id')]) : null]);
    }

    public function savePopup(Request $r): Response
    {
        $db = $this->app->db();
        $dt = fn(string $k) => ($v = trim($r->str($k))) !== '' && strtotime($v) ? date('Y-m-d H:i:s', strtotime($v)) : null;
        $url = trim($r->str('button_url'));
        if ($url !== '' && !preg_match('~^(/|https://)~', $url)) {
            return $this->redirect('/yonetim/popuplar', 'Düğme bağlantısı / ile ya da https:// ile başlamalı.', 'error');
        }
        if (trim($r->str('title')) === '') {
            return $this->redirect('/yonetim/popuplar', 'Başlık gerekli.', 'error');
        }
        $image = '';
        if (($file = $r->files['image'] ?? null) && (int) ($file['error'] ?? 4) === UPLOAD_ERR_OK) {
            try {
                $m = $this->app->container->get('media')->storeUpload($file, (int) $this->app->auth()->id());
                $image = (string) $m['path'];
            } catch (\Throwable $e) {
                return $this->redirect('/yonetim/popuplar', 'Görsel yüklenemedi: ' . $e->getMessage(), 'error');
            }
        }
        $row = ['title' => mb_substr(trim($r->str('title')), 0, 160), 'body' => mb_substr(clean_html($r->str('body')), 0, 3000), 'button_text' => mb_substr($r->str('button_text'), 0, 60),
            'button_url' => mb_substr($url, 0, 255), 'pages' => in_array($r->str('pages'), ['all', 'home', 'product', 'cart'], true) ? $r->str('pages') : 'all',
            'delay_seconds' => max(0, min(120, $r->int('delay_seconds', 5))), 'frequency' => in_array($r->str('frequency'), ['once', 'day', 'session'], true) ? $r->str('frequency') : 'day',
            'starts_at' => $dt('starts_at'), 'ends_at' => $dt('ends_at'), 'active' => $r->input('active') ? 1 : 0, 'updated_at' => $db->now()];
        if ($image !== '') {
            $row['image'] = $image;
        } elseif ($r->input('remove_image')) {
            $row['image'] = '';
        }
        $id = $r->int('id');
        if ($id) {
            $db->update('popups', $row, ['id' => $id]);
        } else {
            $db->insert('popups', $row + ['image' => $row['image'] ?? '', 'views' => 0, 'created_at' => $db->now()]);
        }
        return $this->redirect('/yonetim/popuplar', 'Pop-up kaydedildi.');
    }
}
