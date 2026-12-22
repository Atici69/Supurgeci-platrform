<?php
declare(strict_types=1);

namespace Sp\Modules\Shipping;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

/** Yönetim: Satış › Kargo entegrasyonu */
final class AdminController extends BaseAdmin
{
    private function sh(): Shipments
    {
        return $this->app->container->get('shipments');
    }

    public function index(Request $r): Response
    {
        $rows = [];
        foreach ($this->sh()->providers() as $code => $p) {
            $cfg = $this->sh()->config($code);
            $rows[] = ['p' => $p, 'code' => $code, 'active' => $this->sh()->active($code), 'config' => $cfg];
        }
        $db = $this->app->db();
        return $this->page('shipping::admin/index', 'Kargo entegrasyonu', [
            'rows' => $rows, 'auto' => setting('shipping.auto_carrier'), 'autoCreate' => setting('shipping.auto_create') === '1',
            'recent' => $db->all('SELECT s.*, o.number FROM shipments s LEFT JOIN orders o ON o.id = s.order_id ORDER BY s.id DESC LIMIT 20'),
            'failed' => (int) $db->value("SELECT COUNT(*) FROM shipments WHERE status = 'failed' AND created_at > ?", [date('Y-m-d H:i:s', time() - 7 * 86400)]),
        ]);
    }

    public function save(Request $r): Response
    {
        $code = (string) $r->param('code');
        $p = $this->sh()->provider($code);
        if (!$p) {
            return $this->redirect('/yonetim/kargo', 'Firma bulunamadı.', 'error');
        }
        $s = $this->app->settings();
        foreach ($p->fields() as $f) {
            $key = "shipping.api.$code." . $f['key'];
            $val = $r->input('f_' . $f['key']);
            if ($f['type'] === 'bool') {
                $s->set($key, $val ? '1' : '0');
            } elseif ($f['type'] === 'secret') {
                if (is_string($val) && $val !== '') {
                    $s->setSecret($key, $val);   // boş bırakılırsa eski şifre korunur
                }
            } else {
                $s->set($key, mb_substr(trim((string) $val), 0, 255));
            }
        }
        $s->set("shipping.api.$code.active", $r->input('active') ? '1' : '0');
        Activity::log('shipping.api_saved', 'carrier', 0, ['carrier' => $code, 'active' => (bool) $r->input('active')]);
        $msg = $p->label() . ' kaydedildi.';
        if ($r->input('active') && !$p->ready()) {
            $msg .= ' Bilgiler saklandı; bağlantı firmanın teknik belgesiyle tamamlanınca otomatik gönderi başlar.';
        }
        return $this->redirect('/yonetim/kargo', $msg);
    }

    public function settings(Request $r): Response
    {
        $s = $this->app->settings();
        $carrier = $r->str('auto_carrier');
        $s->set('shipping.auto_carrier', isset($this->sh()->providers()[$carrier]) ? $carrier : '');
        $s->set('shipping.auto_create', $r->input('auto_create') ? '1' : '0');
        foreach (['sender_name', 'sender_phone', 'sender_address', 'sender_district', 'sender_city'] as $k) {
            $s->set('shipping.' . $k, mb_substr(trim($r->str($k)), 0, 255));
        }
        return $this->redirect('/yonetim/kargo', 'Otomatik gönderi ayarları kaydedildi.');
    }

    public function test(Request $r): Response
    {
        $code = (string) $r->param('code');
        $p = $this->sh()->provider($code);
        if (!$p) {
            return $this->redirect('/yonetim/kargo', 'Firma bulunamadı.', 'error');
        }
        $res = $p->test($this->app, $this->sh()->config($code));
        return $this->redirect('/yonetim/kargo', $p->label() . ': ' . $res['message'], $res['ok'] ? 'success' : 'error');
    }

    /** Sipariş ekranından gönderi oluştur */
    public function create(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->sh()->create($id, $r->str('carrier'));
        return $this->redirect('/yonetim/siparisler/' . $id, $err ?? 'Kargo gönderisi oluşturuldu, müşteriye takip numarası gönderildi.', $err ? 'error' : 'success');
    }

    /** Gönderi etiketi: firmanın verdiği dosya (PDF/PNG ekranda, ZPL indirme) ya da yazdırılabilir barkodlu etiket. */
    public function label(Request $r): Response
    {
        $db = $this->app->db();
        $s = $db->first('SELECT * FROM shipments WHERE id = ?', [(int) $r->param('id')]);
        $o = $s ? $this->app->container->get('orders')->find((int) $s['order_id']) : null;
        if (!$s || !$o || $s['tracking_number'] === '') {
            return $this->redirect('/yonetim/kargo', 'Gönderi bulunamadı.', 'error');
        }
        $file = $r->str('bicim') !== 'yazdir' ? $this->sh()->labelFile($s) : null;
        if ($file) {
            $types = ['pdf' => 'application/pdf', 'png' => 'image/png', 'zpl' => 'application/octet-stream'];
            $name = 'kargo-etiketi-' . $o['number'] . '.' . $file['format'];
            return new Response((string) file_get_contents($file['path']), 200, ['Content-Type' => $types[$file['format']],
                'Content-Disposition' => ($file['format'] === 'zpl' ? 'attachment' : 'inline') . '; filename="' . $name . '"', 'X-Content-Type-Options' => 'nosniff']);
        }
        $code = (string) ($s['reference'] ?: $s['tracking_number']);
        return Response::html($this->app->view()->render('shipping::admin/label', [
            's' => $s, 'o' => $o, 'code' => $code, 'barcode' => Code128::svg($code), 'carrier' => Module::label((string) $s['carrier']),
            'sender' => ['name' => setting('shipping.sender_name', setting('site.name')), 'phone' => setting('shipping.sender_phone', setting('site.phone')),
                'address' => trim(setting('shipping.sender_address') . ' ' . setting('shipping.sender_district') . ' / ' . setting('shipping.sender_city'), ' /')],
        ]));
    }
}
