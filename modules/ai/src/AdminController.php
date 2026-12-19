<?php
declare(strict_types=1);

namespace Sp\Modules\Ai;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    private function w(): Writer
    {
        return $this->app->container->get('ai.writer');
    }

    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $month = date('Y-m-01 00:00:00');
        return $this->page('ai::admin/index', 'Yapay zeka metinleri', [
            'configured' => $this->w()->configured(), 'model' => $this->w()->model(),
            'usage' => $db->first('SELECT COUNT(*) AS n, COALESCE(SUM(cost_usd), 0) AS cost FROM ai_logs WHERE created_at >= ?', [$month]),
            'logs' => $db->all('SELECT * FROM ai_logs ORDER BY id DESC LIMIT 20'),
            'result' => $this->app->session()->get('ai.result'), 'test' => $r->str('dene') === '1' ? $this->w()->test() : null,
        ]);
    }

    public function settings(Request $r): Response
    {
        $st = $this->app->settings();
        if (trim($r->str('api_key')) !== '') {
            $st->setSecret('ai.api_key', trim($r->str('api_key')));
        }
        if ($r->input('remove_key')) {
            $st->setSecret('ai.api_key', '');
        }
        $st->set('ai.model', isset(Writer::PRICES[$r->str('model')]) ? $r->str('model') : Writer::DEFAULT_MODEL);
        $st->set('ai.effort', isset(Writer::EFFORTS[$r->str('effort')]) ? $r->str('effort') : 'medium');
        $st->set('ai.fallback', $r->input('fallback') ? '1' : '0');
        $st->set('ai.store_facts', mb_substr(trim($r->str('store_facts')), 0, 2000));
        Activity::log('ai.settings', 'settings');
        return $this->redirect('/yonetim/yapay-zeka' . ($this->w()->configured() ? '?dene=1' : ''), 'Ayarlar kaydedildi.');
    }

    public function campaign(Request $r): Response
    {
        $res = $this->w()->campaign($r->str('type'), $r->str('topic'), $r->str('tone'));
        if (!$res['ok']) {
            return $this->redirect('/yonetim/yapay-zeka', $res['message'], 'error');
        }
        $this->app->session()->set('ai.result', ['type' => $r->str('type'), 'topic' => $r->str('topic'), 'text' => $res['text']]);
        return $this->redirect('/yonetim/yapay-zeka', 'Taslak hazır. Okuyup düzenledikten sonra kullanabilirsiniz.');
    }

    /** Ürün metni taslağı: kayda yazılmaz, inceleme ekranında gösterilir. */
    public function product(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $this->app->container->get('catalog')->find($id);
        if (!$p) {
            return $this->redirect('/yonetim/urunler', 'Ürün bulunamadı.', 'error');
        }
        $res = $this->w()->productCopy($id, $r->str('ai_note'));
        if (!$res['ok']) {
            return $this->redirect('/yonetim/urunler/' . $id, $res['message'], 'error');
        }
        return $this->page('ai::admin/product-review', 'Yapay zeka taslağı: ' . $p['name'], ['p' => $p, 'd' => $res['data']]);
    }

    public function saveProduct(Request $r): Response
    {
        $id = (int) $r->param('id');
        $catalog = $this->app->container->get('catalog');
        if (!$catalog->find($id)) {
            return $this->redirect('/yonetim/urunler', 'Ürün bulunamadı.', 'error');
        }
        $data = [];
        foreach (['description', 'short_description', 'seo_title', 'seo_description'] as $f) {
            if ($r->input('use_' . $f)) {
                $data[$f] = $f === 'description' ? clean_html($r->str($f)) : mb_substr(trim(strip_tags($r->str($f))), 0, $f === 'short_description' ? 500 : ($f === 'seo_title' ? 190 : 320));
            }
        }
        if (!$data) {
            return $this->redirect('/yonetim/urunler/' . $id, 'Hiçbir alan seçilmedi, ürün değişmedi.');
        }
        $catalog->save($data, $id);
        $this->app->events()->dispatch('product.updated', ['id' => $id]);
        Activity::log('ai.product_saved', 'products', $id, ['fields' => array_keys($data)]);
        return $this->redirect('/yonetim/urunler/' . $id, 'Seçtiğiniz alanlar ürüne kaydedildi.');
    }
}
