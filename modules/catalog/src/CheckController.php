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
        $tab = in_array($r->str('sekme'), ['fiyat', 'piyasa', 'duzen', 'aciklama'], true) ? $r->str('sekme') : 'kategori';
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
        } elseif ($tab === 'duzen') {
            $layout = new CategoryLayout($this->app);
            $data += ['plan' => $layout->plan(), 'applied' => $layout->applied(), 'roots' => CategoryLayout::ROOTS];
        } elseif ($tab === 'aciklama') {
            $rows = $this->app->db()->all("SELECT id, name, description FROM products WHERE description <> '' ORDER BY id");
            $data += ['report' => ProductDescription::report($rows), 'templateOn' => setting('store.description_template', '1') !== '0'];
        } elseif ($tab === 'piyasa') {
            $mp = new MarketPrice($this->app);
            $data += ['devices' => $mp->devices(), 'listText' => $mp->listText(), 'lastBackup' => $mp->lastBackup(), 'types' => CategoryAudit::TYPES,
                'margin' => (float) (setting('catalog.market_margin') ?: 30)];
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

    public function applyLayout(Request $r): Response
    {
        $res = (new CategoryLayout($this->app))->apply();
        Activity::log('catalog.category_layout', 'category', 0, $res);
        return $this->redirect('/yonetim/urun-kontrol?sekme=duzen', 'Kategori düzeni uygulandı: ' . $res['moved'] . ' kategori taşındı, '
            . $res['created'] . ' yeni kategori açıldı, ' . $res['typed'] . ' yedek parça türüne göre ayrıldı. Ürün silinmedi.');
    }

    public function unpublish(Request $r): Response
    {
        $ids = array_map('intval', (array) $r->input('ids', []));
        $n = (new PriceAudit($this->app))->unpublish($ids);
        Activity::log('catalog.price_audit_unpublish', 'product', 0, ['count' => $n]);
        return $this->redirect('/yonetim/urun-kontrol?sekme=fiyat', $n ? $n . ' ürün yayından kaldırıldı. Ürünler silinmedi; Ürünler sayfasından tekrar yayına alabilirsiniz.' : 'Ürün seçmediniz.', $n ? 'success' : 'error');
    }

    public function applyMarket(Request $r): Response
    {
        $margin = (float) str_replace(',', '.', (string) $r->input('margin', '30'));
        if ($margin < 0 || $margin > 300) {
            return $this->redirect('/yonetim/urun-kontrol?sekme=piyasa', 'Kâr oranı 0 ile 300 arasında olmalı.', 'error');
        }
        $resolved = (new MarketPrice($this->app))->resolve((string) $r->input('prices', ''));
        $market = $resolved['prices'];
        if (!$market) {
            return $this->redirect('/yonetim/urun-kontrol?sekme=piyasa', 'Fiyat satırı bulunamadı. Her satıra "ürün no;piyasa fiyatı" ya da "ürün adresi;piyasa fiyatı" yazın.'
                . ($resolved['unknown'] ? ' Bulunamayan adres: ' . implode(', ', array_slice($resolved['unknown'], 0, 5)) : ''), 'error');
        }
        $this->app->container->get('settings')->set('catalog.market_margin', (string) $margin);
        $res = (new MarketPrice($this->app))->apply($market, $margin, (bool) $r->input('lock', 1));
        Activity::log('catalog.market_price', 'product', 0, ['updated' => $res['updated'], 'margin' => $margin, 'backup' => $res['backup']]);
        $msg = $res['updated'] . ' süpürgenin fiyatı piyasa fiyatı + %' . rtrim(rtrim(number_format($margin, 2, ',', ''), '0'), ',') . ' olarak güncellendi.';
        if ($resolved['unknown']) {
            $msg .= ' Sitede bulunamayan ' . count($resolved['unknown']) . ' adres atlandı (' . implode(', ', array_slice($resolved['unknown'], 0, 5)) . ').';
        }
        if ($res['skipped']) {
            $msg .= ' Listede olmayan ' . count($res['skipped']) . ' satır atlandı (no: ' . implode(', ', array_slice($res['skipped'], 0, 10)) . ').';
        }
        return $this->redirect('/yonetim/urun-kontrol?sekme=piyasa', $msg);
    }

    public function undoMarket(Request $r): Response
    {
        $n = (new MarketPrice($this->app))->undo();
        Activity::log('catalog.market_price_undo', 'product', 0, ['restored' => $n]);
        return $this->redirect('/yonetim/urun-kontrol?sekme=piyasa', $n ? $n . ' ürünün eski fiyatı geri yüklendi.' : 'Geri alınacak değişiklik yok.', $n ? 'success' : 'error');
    }
}
