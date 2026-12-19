<?php
declare(strict_types=1);

namespace Sp\Modules\Bankpos;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Bankpos\Gateways\NestPayGateway;
use Sp\Modules\System\AdminController as BaseAdmin;

/** Yönetim: Entegrasyonlar › Banka sanal POS */
final class AdminController extends BaseAdmin
{
    private function banks(): Banks
    {
        return $this->app->container->get('banks');
    }

    public function index(Request $r): Response
    {
        $rows = [];
        foreach ($this->banks()->all() as $code => $g) {
            $rows[] = ['g' => $g, 'code' => $code, 'cfg' => Banks::config($this->app, $g), 'enabled' => $g->enabled($this->app)];
        }
        return $this->page('bankpos::admin/index', 'Banka sanal POS', ['rows' => $rows, 'returnUrl' => url('/odeme/sonuc/bank_')]);
    }

    public function save(Request $r): Response
    {
        $code = (string) $r->param('code');
        $g = $this->banks()->get($code);
        if (!$g) {
            return $this->redirect('/yonetim/banka-pos', 'Banka bulunamadı.', 'error');
        }
        $s = $this->app->settings();
        $p = 'pay.bank.' . $code . '.';
        foreach ($g->fields() as $f) {
            $val = trim((string) $r->input('f_' . $f['key']));
            if ($f['type'] === 'secret') {
                if ($val !== '') {
                    $s->setSecret($p . $f['key'], $val);   // boş bırakılırsa kayıtlı değer korunur
                }
                continue;
            }
            if ($f['type'] === 'url' && $val !== '' && !NestPayGateway::httpsUrl($val)) {
                return $this->redirect('/yonetim/banka-pos', $f['label'] . ' https:// ile başlayan geçerli bir adres olmalı.', 'error');
            }
            $s->set($p . $f['key'], mb_substr($val, 0, 255));
        }
        $s->set($p . 'active', $r->input('active') ? '1' : '0');
        $s->set($p . 'test_mode', $r->input('test_mode') ? '1' : '0');
        $s->set($p . 'max_installment', (string) max(1, min(12, $r->int('max_installment', 1))));
        $s->set($p . 'min_installment_amount', (string) max(0, (float) str_replace(',', '.', $r->str('min_installment_amount'))));
        $s->set($p . 'label', mb_substr(trim($r->str('label')), 0, 80));
        Activity::log('bankpos.saved', 'bank', 0, ['bank' => $code, 'active' => (bool) $r->input('active')]);
        $msg = $g->name() . ' kaydedildi.';
        if ($r->input('active') && !$g->ready()) {
            $msg .= ' Bilgiler saklandı; bağlantı bankanın teknik belgesiyle tamamlanınca ödeme sayfasında görünecek.';
        } elseif ($r->input('active') && !$g->enabled($this->app)) {
            $msg .= ' Eksik bilgi var, tamamlanınca ödeme sayfasında görünecek.';
        }
        return $this->redirect('/yonetim/banka-pos', $msg);
    }
}
