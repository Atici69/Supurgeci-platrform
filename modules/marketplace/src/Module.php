<?php
declare(strict_types=1);

namespace Sp\Modules\Marketplace;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('marketplaces', fn() => new Marketplaces($app));
        $app->container->set('buybox', fn() => new Buybox($app, $app->container->get('marketplaces')));
        $app->scheduler()->every('marketplace.buybox', 30, function () use ($app) {
            foreach (array_keys($app->container->get('marketplaces')->connectors()) as $code) {
                $app->container->get('buybox')->run($code);
            }
        });
        $app->events()->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $lost = (int) $app->db()->value('SELECT COUNT(*) FROM mp_listings WHERE active = 1 AND buybox_order > 1');
            if ($lost) {
                $cards[] = ['label' => 'Buybox başkasında', 'value' => (string) $lost, 'url' => '/yonetim/pazaryeri', 'tone' => 'warn', 'hint' => 'Fiyatları kontrol edin', 'order' => 8];
            }
            return $cards;
        });
        $ev = $app->events();
        // fiyat ya da stok değişince bağlı listelemeler gönderilmeyi bekler
        foreach (['product.updated', 'product.stock_changed'] as $e) {
            $ev->on($e, fn(array $p) => !empty($p['id']) ? $app->container->get('marketplaces')->markDirty((int) $p['id']) : null);
        }
        $app->scheduler()->every('marketplace.sync', 10, function () use ($app) {
            $mp = $app->container->get('marketplaces');
            foreach (array_keys($mp->connectors()) as $code) {
                if ($mp->active($code)) {
                    $mp->importOrders($code);   // önce siparişler: stok düşsün, sonra güncel stok gitsin
                    $mp->sync($code);
                }
            }
        });
        // Günde bir kez tüm listelemeleri yeniden gönder (kaçan değişiklik kalmasın)
        $app->scheduler()->every('marketplace.full_sync', 24 * 60, function () use ($app) {
            $mp = $app->container->get('marketplaces');
            foreach (array_keys($mp->connectors()) as $code) {
                if ($mp->active($code)) {
                    $mp->sync($code, true);
                }
            }
        });
        // kâr-zarar: pazaryeri komisyonu
        $ev->on('profit.order_costs', function (array $costs, array $ctx) use ($app) {
            $ch = (string) ($ctx['order']['channel'] ?? 'site');
            if ($ch !== '' && $ch !== 'site') {
                $mp = $app->container->get('marketplaces');
                $costs[$mp->label($ch) . ' komisyonu'] = round((float) $ctx['order']['grand_total'] * $mp->rules($ch)['commission'] / 100, 2);
            }
            return $costs;
        });
        // sipariş ekranında kaynak
        $ev->on('shop.admin.order_panels', function (array $panels, array $ctx) use ($app) {
            $ch = (string) ($ctx['order']['channel'] ?? 'site');
            if ($ch !== '' && $ch !== 'site') {
                $link = $app->db()->first('SELECT * FROM mp_orders WHERE order_id = ?', [(int) $ctx['order']['id']]);
                $panels[] = '<section class="card"><h2>Pazaryeri siparişi</h2><p><strong>' . e($app->container->get('marketplaces')->label($ch)) . '</strong>'
                    . ($link ? ' · No: ' . e($link['remote_number']) . ' · Durum: ' . e($link['remote_status']) : '') . '</p>'
                    . '<p class="help">Kargo ve iade süreci pazaryerinin panelinden yürür; durum değişiklikleri buraya kendiliğinden yansır.</p></section>';
            }
            return $panels;
        });
        // ürün aktarımı: kendi mağazadaki ürünleri siteye çekme kaynağı
        $ev->on('importer.source_types', fn(array $t) => $t + ['marketplace' => 'Pazaryerindeki mağazam']);
        $ev->on('importer.fetch', function (?string $file, array $ctx) use ($app) {
            $s = $ctx['source'];
            if ($s['type'] !== 'marketplace') {
                return $file;
            }
            $code = (string) preg_replace('/[^a-z0-9_]/', '', (string) $s['url']);
            $app->container->get('marketplaces')->dumpProducts($code, $ctx['path']);
            return $ctx['path'];
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/pazaryeri', ['auth', 'perm:marketplace.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('marketplace.index');
            $r->get('/{code}', [AdminController::class, 'show']);
            $r->post('/{code}', [AdminController::class, 'save']);
            $r->post('/{code}/dene', [AdminController::class, 'test']);
            $r->post('/{code}/bagla', [AdminController::class, 'link']);
            $r->post('/{code}/gonder', [AdminController::class, 'sync']);
            $r->post('/{code}/siparisler', [AdminController::class, 'orders']);
            $r->post('/{code}/cikar/{id:int}', [AdminController::class, 'unlink']);
            $r->post('/{code}/urunleri-cek', [AdminController::class, 'pull']);
            $r->post('/{code}/buybox', [AdminController::class, 'buybox']);
            $r->post('/{code}/listeleme/{id:int}', [AdminController::class, 'listing']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Pazaryerleri', 'url' => '/yonetim/pazaryeri', 'icon' => 'store', 'permission' => 'marketplace.manage', 'order' => 16, 'group' => 'Entegrasyonlar']];
    }
}
