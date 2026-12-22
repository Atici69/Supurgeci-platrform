<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

/** Yönetim: Satış › Pazaryerleri */
final class AdminController extends BaseAdmin
{
    private function mp(): Marketplaces
    {
        return $this->app->container->get('marketplaces');
    }

    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $rows = [];
        foreach ($this->mp()->connectors() as $code => $c) {
            $rows[] = ['c' => $c, 'code' => $code, 'active' => $this->mp()->active($code),
                'listings' => (int) $db->value('SELECT COUNT(*) FROM mp_listings WHERE channel = ?', [$code]),
                'errors' => (int) $db->value("SELECT COUNT(*) FROM mp_listings WHERE channel = ? AND status = 'error'", [$code]),
                'orders' => (int) $db->value('SELECT COUNT(*) FROM mp_orders WHERE channel = ? AND created_at >= ?', [$code, date('Y-m-d H:i:s', time() - 30 * 86400)])];
        }
        return $this->page('marketplace::admin/index', 'Pazaryerleri', ['rows' => $rows]);
    }

    public function show(Request $r): Response
    {
        $code = (string) $r->param('code');
        $c = $this->mp()->connector($code);
        if (!$c) {
            return $this->redirect('/yonetim/pazaryeri', 'Pazaryeri bulunamadı.', 'error');
        }
        $db = $this->app->db();
        $filter = in_array($r->str('durum'), ['error', 'linked', 'synced', 'buybox'], true) ? $r->str('durum') : '';
        $cond = match ($filter) { '' => '', 'buybox' => ' AND l.buybox_order > 1', default => ' AND l.status = ?' };
        $listings = $db->all('SELECT l.*, p.name, p.sku, p.price, p.stock, p.cost, p.vat_rate FROM mp_listings l JOIN products p ON p.id = l.product_id WHERE l.channel = ?'
            . $cond . ' ORDER BY l.status = \'error\' DESC, l.buybox_order > 1 DESC, l.id DESC LIMIT 300', $filter && $filter !== 'buybox' ? [$code, $filter] : [$code]);
        $bb = $this->app->container->get('buybox');
        foreach ($listings as &$l) {
            $l['floor'] = $bb->floor($code, $l);
        }
        unset($l);
        return $this->page('marketplace::admin/show', $c->label(), [
            'c' => $c, 'code' => $code, 'config' => $this->mp()->config($code), 'active' => $this->mp()->active($code), 'rules' => $this->mp()->rules($code),
            'listings' => $listings, 'filter' => $filter,
            'noBarcode' => (int) $db->value("SELECT COUNT(*) FROM products WHERE active = 1 AND (barcode = '' OR barcode IS NULL)"),
            'logs' => $db->all('SELECT * FROM mp_logs WHERE channel = ? ORDER BY id DESC LIMIT 15', [$code]),
            'orders' => $db->all('SELECT m.*, o.number, o.grand_total, o.status FROM mp_orders m LEFT JOIN orders o ON o.id = m.order_id WHERE m.channel = ? ORDER BY m.id DESC LIMIT 15', [$code]),
            'importerOn' => $this->app->container->has('importer'),
            'bb' => $bb->settings($code), 'bbCapable' => $c instanceof BuyboxCapable,
        ]);
    }

    public function save(Request $r): Response
    {
        $code = (string) $r->param('code');
        $c = $this->mp()->connector($code);
        if (!$c) {
            return $this->redirect('/yonetim/pazaryeri', 'Pazaryeri bulunamadı.', 'error');
        }
        $s = $this->app->settings();
        foreach ($c->fields() as $f) {
            $k = "mp.$code." . $f['key'];
            $v = $r->input('f_' . $f['key']);
            if ($f['type'] === 'bool') {
                $s->set($k, $v ? '1' : '0');
            } elseif ($f['type'] === 'secret') {
                if (is_string($v) && $v !== '') {
                    $s->setSecret($k, $v);
                }
            } else {
                $s->set($k, mb_substr(trim((string) $v), 0, 255));
            }
        }
        $num = fn(string $k) => (string) (parse_number($r->str($k)) ?? 0.0);   // "12,5", "1.000" doğru okunur
        $s->set("mp.$code.markup_percent", $num('markup_percent'));
        $s->set("mp.$code.markup_fixed", $num('markup_fixed'));
        $s->set("mp.$code.commission", $num('commission'));
        $s->set("mp.$code.stock_buffer", (string) max(0, $r->int('stock_buffer')));
        $s->set("mp.$code.rounding", in_array($r->str('rounding'), ['none', 'int', 'x90', 'x99'], true) ? $r->str('rounding') : 'x90');
        $s->set("mp.$code.import_orders", $r->input('import_orders') ? '1' : '0');
        $s->set("mp.$code.active", $r->input('active') ? '1' : '0');
        // fiyat kuralı değişince tüm ürünler yeniden gönderilir
        $this->app->db()->query('UPDATE mp_listings SET dirty = 1 WHERE channel = ?', [$code]);
        Activity::log('marketplace.saved', 'marketplace', 0, ['channel' => $code]);
        return $this->redirect('/yonetim/pazaryeri/' . $code, $c->label() . ' ayarları kaydedildi.');
    }

    public function test(Request $r): Response
    {
        $code = (string) $r->param('code');
        $c = $this->mp()->connector($code);
        if (!$c) {
            return $this->redirect('/yonetim/pazaryeri', 'Pazaryeri bulunamadı.', 'error');
        }
        $res = $c->test($this->mp()->config($code));
        $this->mp()->log($code, 'test', $res['ok'], $res['message']);
        return $this->redirect('/yonetim/pazaryeri/' . $code, $res['message'], $res['ok'] ? 'success' : 'error');
    }

    public function link(Request $r): Response
    {
        $code = (string) $r->param('code');
        $n = $this->mp()->link($code);
        return $this->redirect('/yonetim/pazaryeri/' . $code, "$n ürün bağlandı. Barkodu olmayan ürünler bağlanmaz.");
    }

    public function sync(Request $r): Response
    {
        $code = (string) $r->param('code');
        $res = $this->mp()->sync($code, (bool) $r->input('all'));
        return $this->redirect('/yonetim/pazaryeri/' . $code, $res['sent'] . ' ürünün fiyat ve stoğu gönderildi' . ($res['errors'] ? ', ' . $res['errors'] . ' hata' : '') . '.'
            . ($res['message'] !== '' ? ' ' . $res['message'] : ''), $res['errors'] ? 'error' : 'success');
    }

    public function orders(Request $r): Response
    {
        $code = (string) $r->param('code');
        $res = $this->mp()->importOrders($code);
        return $this->redirect('/yonetim/pazaryeri/' . $code, $res['created'] . ' yeni, ' . $res['updated'] . ' güncellenen sipariş.' . ($res['message'] !== '' ? ' ' . $res['message'] : ''));
    }

    public function unlink(Request $r): Response
    {
        $code = (string) $r->param('code');
        $this->app->db()->query('DELETE FROM mp_listings WHERE id = ? AND channel = ?', [(int) $r->param('id'), $code]);
        return $this->redirect('/yonetim/pazaryeri/' . $code, 'Ürünün pazaryeri bağlantısı kaldırıldı (pazaryerindeki ürün silinmez).');
    }

    /** Kendi mağazadaki ürünleri siteye almak için ürün aktarımı kaynağı oluşturur */
    public function pull(Request $r): Response
    {
        $code = (string) $r->param('code');
        if (!$this->app->container->has('importer')) {
            return $this->redirect('/yonetim/pazaryeri/' . $code, 'Ürün aktarımı modülü açık değil.', 'error');
        }
        $imp = $this->app->container->get('importer');
        $existing = $this->app->db()->value("SELECT id FROM import_sources WHERE type = 'marketplace' AND url = ?", [$code]);
        $opt = \Sp\Modules\Importer\Importer::DEFAULT_OPTIONS;
        $opt['default_percent'] = 0;        // pazaryeri fiyatı zaten satış fiyatı: marjı panelden ayarlayın
        $opt['name_prefix'] = '';
        $id = $existing ? (int) $existing : $imp->saveSource(['name' => $this->mp()->label($code) . ' mağazam', 'type' => 'marketplace', 'url' => $code,
            'supplier' => $this->mp()->label($code), 'options' => $opt, 'schedule_minutes' => 0, 'active' => 1]);
        try {
            $imp->analyze($id);
        } catch (\Throwable $e) {
            return $this->redirect('/yonetim/aktarim/' . $id, 'Ürünler okunamadı: ' . $e->getMessage(), 'error');
        }
        return $this->redirect('/yonetim/aktarim/' . $id, 'Mağazanızdaki ürünler okundu ve alanlar eşleştirildi. Önizlemeyi kontrol edip "Aktarımı başlat"a basın.');
    }

    public function buybox(Request $r): Response
    {
        $code = (string) $r->param('code');
        $s = $this->app->settings();
        $s->set("mp.$code.buybox", $r->input('enabled') ? '1' : '0');
        $s->set("mp.$code.buybox_auto", $r->input('auto') ? '1' : '0');
        $s->set("mp.$code.buybox_min_margin", (string) max(0, parse_number($r->str('min_margin')) ?? 0.0));
        $s->set("mp.$code.buybox_step", (string) max(0.01, parse_number($r->str('step')) ?? 0.0));
        if (!$r->input('auto')) {
            // otomatik fiyat kapanınca normal fiyata dön
            $this->app->db()->query('UPDATE mp_listings SET override_price = 0, dirty = 1 WHERE channel = ? AND override_price > 0', [$code]);
        }
        if ($r->input('run')) {
            $res = $this->app->container->get('buybox')->run($code);
            return $this->redirect('/yonetim/pazaryeri/' . $code, sprintf('Buybox: %d ürün kontrol edildi, %d bizde, %d başkasında, %d fiyat değişti.', $res['checked'], $res['won'], $res['lost'], $res['changed']));
        }
        return $this->redirect('/yonetim/pazaryeri/' . $code, 'Buybox ayarları kaydedildi.');
    }

    /** Tek ürün: otomatik fiyat ve elle en düşük fiyat */
    public function listing(Request $r): Response
    {
        $code = (string) $r->param('code');
        $min = (float) str_replace(',', '.', $r->str('min_price'));
        $auto = $r->input('auto_price') ? 1 : 0;
        $upd = ['auto_price' => $auto, 'min_price' => max(0, $min)];
        if (!$auto) {
            $upd += ['override_price' => 0, 'dirty' => 1];
        }
        $this->app->db()->update('mp_listings', $upd, ['id' => (int) $r->param('id'), 'channel' => $code]);
        return $this->redirect('/yonetim/pazaryeri/' . $code . ($r->str('durum') !== '' ? '?durum=' . rawurlencode($r->str('durum')) : ''), 'Ürün buybox ayarı kaydedildi.');
    }
}
