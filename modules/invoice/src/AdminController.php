<?php
declare(strict_types=1);

namespace Sp\Modules\Invoice;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Media\MediaController;
use Sp\Modules\System\AdminController as BaseAdmin;

/** Yönetim: Satış › E-fatura */
final class AdminController extends BaseAdmin
{
    private function inv(): Invoices
    {
        return $this->app->container->get('invoices');
    }

    public function index(Request $r): Response
    {
        $rows = [];
        foreach ($this->inv()->providers() as $code => $p) {
            $rows[] = ['p' => $p, 'code' => $code, 'config' => $this->inv()->config($code)];
        }
        $db = $this->app->db();
        return $this->page('invoice::admin/index', 'E-fatura', [
            'rows' => $rows, 'current' => setting('invoice.provider'), 'active' => setting('invoice.active') === '1', 'auto' => setting('invoice.auto', 'off'),
            'recent' => $db->all('SELECT i.*, o.number AS order_number FROM invoices i LEFT JOIN orders o ON o.id = i.order_id ORDER BY i.id DESC LIMIT 25'),
            'missing' => (int) $db->value("SELECT COUNT(*) FROM orders o WHERE o.payment_status = 'paid' AND o.status NOT IN ('cancelled', 'refunded')
                AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.order_id = o.id AND i.status = 'issued')"),
        ]);
    }

    public function settings(Request $r): Response
    {
        $s = $this->app->settings();
        $code = $r->str('provider');
        $s->set('invoice.provider', isset($this->inv()->providers()[$code]) ? $code : '');
        $s->set('invoice.active', $r->input('active') ? '1' : '0');
        $s->set('invoice.auto', in_array($r->str('auto'), ['paid', 'shipped', 'off'], true) ? $r->str('auto') : 'off');
        $s->set('invoice.notify', $r->input('notify') ? '1' : '0');
        $s->set('invoice.shipping_vat', (string) max(0, min(20, $r->int('shipping_vat', 20))));
        Activity::log('invoice.settings_saved', 'invoice', 0, ['provider' => $code]);
        return $this->redirect('/yonetim/e-fatura', 'E-fatura ayarları kaydedildi.');
    }

    public function save(Request $r): Response
    {
        $code = (string) $r->param('code');
        $p = $this->inv()->provider($code);
        if (!$p) {
            return $this->redirect('/yonetim/e-fatura', 'Entegratör bulunamadı.', 'error');
        }
        $s = $this->app->settings();
        foreach ($p->fields() as $f) {
            $key = "invoice.api.$code." . $f['key'];
            $val = $r->input('f_' . $f['key']);
            if ($f['type'] === 'bool') {
                $s->set($key, $val ? '1' : '0');
            } elseif ($f['type'] === 'secret') {
                if (is_string($val) && $val !== '') {
                    $s->setSecret($key, $val);
                }
            } else {
                $s->set($key, mb_substr(trim((string) $val), 0, 255));
            }
        }
        return $this->redirect('/yonetim/e-fatura', $p->label() . ' bilgileri kaydedildi.');
    }

    public function test(Request $r): Response
    {
        $p = $this->inv()->provider((string) $r->param('code'));
        if (!$p) {
            return $this->redirect('/yonetim/e-fatura', 'Entegratör bulunamadı.', 'error');
        }
        $res = $p->test($this->app, $this->inv()->config($p->code()));
        return $this->redirect('/yonetim/e-fatura', $p->label() . ': ' . $res['message'], $res['ok'] ? 'success' : 'error');
    }

    public function issue(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->inv()->issue($id);
        return $this->redirect('/yonetim/siparisler/' . $id, $err ?? 'Fatura kesildi ve müşteriye bildirildi.', $err ? 'error' : 'success');
    }

    public function upload(Request $r): Response
    {
        $id = (int) $r->param('id');
        $f = MediaController::normalizeFiles($r->files['pdf'] ?? [])[0] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            return $this->redirect('/yonetim/siparisler/' . $id, 'PDF dosyası seçin.', 'error');
        }
        $err = $this->inv()->attach($id, (string) $f['tmp_name'], $r->str('number'));
        if (!$err) {
            Activity::log('invoice.uploaded', 'order', $id);
        }
        return $this->redirect('/yonetim/siparisler/' . $id, $err ?? 'Fatura siparişe eklendi ve müşteriye bildirildi.', $err ? 'error' : 'success');
    }

    public function download(Request $r): Response
    {
        $inv = $this->app->db()->first('SELECT * FROM invoices WHERE id = ?', [(int) $r->param('id')]);
        $file = $inv ? $this->inv()->pdfFile($inv) : null;
        if (!$file) {
            return $this->redirect('/yonetim/e-fatura', 'PDF bulunamadı.', 'error');
        }
        return Module::pdfResponse($file, 'fatura-' . ($inv['number'] ?: $inv['order_id']) . '.pdf');
    }
}
