<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController as BaseStore;

/** Mağaza: yayındaki tüm fırsat ürünleri ("Tümünü gör"). Ürün listesi sayfasının filtre ve sıralamasını kullanır. */
final class DealsPageController extends BaseStore
{
    public function index(Request $r): Response
    {
        $deals = $this->app->container->get('deals');
        $deals->tick();
        $ids = array_map('intval', array_column($this->app->db()->all("SELECT DISTINCT d.product_id FROM deals d JOIN products p ON p.id = d.product_id
            WHERE d.status = 'running' AND p.active = 1"), 'product_id'));
        $title = trim((string) ($this->app->db()->value("SELECT title FROM home_sections WHERE type = 'deal' ORDER BY active DESC, id LIMIT 1") ?? '')) ?: '2 Saatlik Fırsat';
        return $this->listing($r, ['ids' => $ids ?: [0]], $title, url('/firsatlar'), [
            'intro' => 'Fırsat fiyatları süre dolana ya da fırsat stoğu bitene kadar geçerli. Süresi dolan ürünün yerine sıradaki ürün gelir.',
        ]);
    }
}
