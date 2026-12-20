<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

/** Katalog › Ürün kontrolü: yanlış kategorideki ürünler ve şüpheli süpürge fiyatları. */
final class CheckController extends AdminController
{
    public function index(Request $r): Response
    {
        $tab = $r->str('sekme') === 'fiyat' ? 'fiyat' : 'kategori';
        $data = ['tab' => $tab];
        if ($tab === 'kategori') {
            $audit = new CategoryAudit($this->app);
            $all = $audit->suggestions(100000);
            $byTarget = [];
            foreach ($all as $s) {
                $byTarget[$s['to_name']] = ($byTarget[$s['to_name']] ?? 0) + 1;
            }
            arsort($byTarget);
            $data += ['suggestions' => array_slice($all, 0, 300), 'total' => count($all), 'byTarget' => $byTarget, 'types' => CategoryAudit::TYPES];
        } else {
            $data += ['report' => (new PriceAudit($this->app))->report(), 'types' => CategoryAudit::TYPES];
        }
        return $this->page('catalog::admin/check', 'Ürün kontrolü', $data);
    }

    public function applyCategories(Request $r): Response
    {
        $ids = $r->input('all') ? null : array_map('intval', (array) $r->input('ids', []));
        if ($ids === []) {
            return $this->redirect('/yonetim/urun-kontrol', 'Taşınacak ürün seçmediniz.', 'error');
        }
        $moved = (new CategoryAudit($this->app))->apply($ids);
        Activity::log('catalog.category_audit', 'product', 0, ['moved' => $moved]);
        return $this->redirect('/yonetim/urun-kontrol', $moved . ' ürün kendi kategorisine taşındı.');
    }

    public function unpublish(Request $r): Response
    {
        $ids = array_map('intval', (array) $r->input('ids', []));
        $n = (new PriceAudit($this->app))->unpublish($ids);
        Activity::log('catalog.price_audit_unpublish', 'product', 0, ['count' => $n]);
        return $this->redirect('/yonetim/urun-kontrol?sekme=fiyat', $n ? $n . ' ürün yayından kaldırıldı. Ürünler silinmedi; Ürünler sayfasından tekrar yayına alabilirsiniz.' : 'Ürün seçmediniz.', $n ? 'success' : 'error');
    }
}
