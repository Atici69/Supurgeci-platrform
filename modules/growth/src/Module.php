<?php
declare(strict_types=1);

namespace Sp\Modules\Growth;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $c = $app->container;
        $c->set('growth', fn() => new Growth($app));
        $c->set('bundles', fn() => new Bundles($app));
        $c->set('affiliates', fn() => new Affiliates($app));
        $ev = $app->events();
        $g = fn(): Growth => $app->container->get('growth');
        $view = fn(string $name, array $data = []): string => $app->view()->render('growth::' . $name, $data);

        // ---- satıcıya sor: ürün sayfasında sekme
        $ev->on('storefront.product_tabs', function (array $tabs, array $ctx) use ($g, $view, $app) {
            $p = $ctx['product'];
            $qs = $g()->publicQuestions((int) $p['id']);
            $tabs[] = ['id' => 't-questions', 'label' => 'Satıcıya sor' . ($qs ? ' (' . count($qs) . ')' : ''),
                'html' => $view('store/questions', ['p' => $p, 'questions' => $qs, 'customer' => $app->container->get('customers')->current()])];
            return $tabs;
        });

        // ---- takım ürünler: ürün sayfasında blok, sepette indirim
        $ev->on('storefront.product_after_buy', function (array $blocks, array $ctx) use ($app, $view) {
            foreach ($app->container->get('bundles')->forProduct((int) $ctx['product']['id']) as $b) {
                $blocks[] = $view('store/bundle', ['b' => $b, 'store' => $app->container->get('storefront')]);
            }
            return $blocks;
        });
        $ev->on('shop.cart.discounts', fn(array $d, array $ctx) => array_merge($d, $app->container->get('bundles')->discounts((array) $ctx['items'])), 15);

        // ---- satış ortaklığı
        $currentPath = '/';
        $ev->on('http.request', function (array $p) use (&$currentPath) {
            $currentPath = (string) $p['request']->path;
        }, 1);
        $ev->on('http.request', function (array $p) use ($app) {
            if (!empty($p['request']->query['ref']) && !in_array('nosession', $p['route']->middleware, true)) {
                $app->container->get('affiliates')->track($p['request']);
            }
        });
        $ev->on('order.created', fn(array $p) => $app->container->get('affiliates')->attribute((int) $p['id']));
        $ev->on('order.status_changed', fn(array $p) => $app->container->get('affiliates')->orderStatus((int) $p['id'], (string) $p['to']));

        // ---- sepet: öneriler, favoriler, son çıkarılanlar
        $ev->on('cart.item_removed', fn(array $p) => $g()->rememberRemoved((int) $p['product_id']));
        $ev->on('storefront.cart_after', function (array $blocks, array $ctx) use ($g, $view, $app) {
            $inCart = array_map(fn($i) => (int) $i['product']['id'], array_filter((array) $ctx['items'], fn($i) => !empty($i['product'])));
            $store = $app->container->get('storefront');
            $customer = $ctx['customer'] ?? null;
            $groups = [
                ['title' => 'Son çıkardıkların', 'rows' => $g()->removed($inCart)],
                ['title' => 'Favorilerin', 'rows' => $customer ? $g()->favorites((int) $customer['id'], $inCart) : []],
                ['title' => 'Bununla birlikte alınanlar', 'rows' => $g()->recommendations($inCart, 4)],
            ];
            $seen = [];
            foreach ($groups as $grp) {
                $rows = array_values(array_filter($grp['rows'], function ($r) use (&$seen) {
                    if (isset($seen[(int) $r['id']])) {
                        return false;
                    }
                    return $seen[(int) $r['id']] = true;
                }));
                if ($rows) {
                    $blocks[] = $view('store/cart-row', ['title' => $grp['title'], 'rows' => array_slice($rows, 0, 4), 'store' => $store]);
                }
            }
            return $blocks;
        });

        // ---- koleksiyonlar: ana sayfa bölümü
        $ev->on('storefront.section_types', function (array $types) {
            $types['collection'] = 'Koleksiyon vitrini (ayarda: {"slug":"koleksiyon-adresi"})';
            return $types;
        });

        // ---- çöp kutusu
        $ev->on('product.deleting', fn(array $p) => $g()->trash((int) $p['id'], (array) $p['snapshot']));
        $app->scheduler()->every('growth.trash_purge', 1440, fn() => $g()->purgeTrash());

        // ---- pop-up
        $ev->on('storefront.body_end', function (array $blocks, array $ctx) use ($g, $view, $app, &$currentPath) {
            if ($pp = $g()->popupFor($currentPath)) {
                $blocks[] = $view('store/popup', ['pp' => $pp, 'store' => $app->container->get('storefront')]);
            }
            return $blocks;
        });

        // ---- sadakat: seviyeye göre puan çarpanı, ilk sipariş ve doğum günü bonusu
        $ev->on('shop.points_percent', function (float $pct, array $ctx) use ($g) {
            return $ctx['customer_id'] ? round($pct * $g()->tierFor((int) $ctx['customer_id'])['multiplier'], 4) : $pct;
        });
        $ev->on('order.status_changed', function (array $p) use ($app, $g) {
            if (in_array($p['to'], ['processing', 'shipped', 'delivered'], true)) {
                $o = $app->db()->first('SELECT id, customer_id FROM orders WHERE id = ?', [(int) $p['id']]);
                if ($o) {
                    $g()->bonuses((int) $o['customer_id'], (int) $o['id']);
                }
            }
        });
        $app->scheduler()->every('growth.birthdays', 720, fn() => $g()->birthdays());
        $ev->on('shop.profile_fields', function (array $f, array $ctx) {
            $f[] = '<label>Doğum tarihi (isteğe bağlı, doğum gününüzde hediye puan için)<input type="date" name="birth_date" value="' . e((string) ($ctx['customer']['birth_date'] ?? '')) . '"></label>';
            return $f;
        });
        $ev->on('customer.profile_saved', function (array $p) use ($app) {
            $d = (string) ($p['input']['birth_date'] ?? '');
            $ts = $d !== '' ? strtotime($d) : false;
            $app->db()->update('customers', ['birth_date' => $ts && $ts < time() && $ts > strtotime('-110 years') ? date('Y-m-d', $ts) : null], ['id' => (int) $p['customer_id']]);
        });
        $ev->on('storefront.account_dashboard', function (array $blocks, array $ctx) use ($g, $view) {
            if (!empty($ctx['customer']['id']) && setting('shop.points_enabled', '1') === '1') {
                $blocks[] = $view('store/tier', ['t' => $g()->tierFor((int) $ctx['customer']['id'])]);
            }
            return $blocks;
        });

        // ---- iade kargo kodu
        $ev->on('shop.admin.return_fields', function (array $f, array $ctx) use ($view, $app) {
            $f[] = $view('admin/return-fields', ['rr' => $ctx['request'], 'carriers' => Growth::carriers()]);
            return $f;
        });
        $ev->on('return.updated', fn(array $p) => $g()->returnUpdated($p));
        $ev->on('shop.order_page.boxes', function (array $boxes, array $ctx) use ($app, $view, $g) {
            $codes = $app->db()->all("SELECT rr.return_code, rr.return_carrier, rr.type, oi.name FROM return_requests rr LEFT JOIN order_items oi ON oi.id = rr.order_item_id
                WHERE rr.order_id = ? AND rr.return_code <> '' AND rr.status IN ('approved', 'requested')", [(int) $ctx['order']['id']]);
            if ($codes) {
                $boxes[] = $view('store/return-codes', ['codes' => $codes, 'g' => $g()]);
            }
            return $boxes;
        });

        // ---- ayarlar ve özet kartı
        $ev->on('admin.settings.sections', function (array $sections) {
            $sections[] = ['title' => 'Sadakat programı', 'fields' => [
                ['key' => 'growth.tiers', 'label' => 'Seviyeler (JSON: [{"name":"Bronz","min":0,"multiplier":1},{"name":"Gümüş","min":5000,"multiplier":1.5}]; min = son 12 ay alışveriş TL)', 'type' => 'textarea'],
                ['key' => 'growth.first_order_bonus', 'label' => 'İlk sipariş hediye puanı (0: kapalı)', 'type' => 'text'],
                ['key' => 'growth.birthday_bonus', 'label' => 'Doğum günü hediye puanı (0: kapalı)', 'type' => 'text'],
                ['key' => 'growth.trash_days', 'label' => 'Silinen ürünler çöp kutusunda kaç gün kalsın (varsayılan 30)', 'type' => 'text'],
            ]];
            return $sections;
        });
        $ev->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $n = (int) $app->db()->value("SELECT COUNT(*) FROM product_questions WHERE status = 'new'");
            if ($n) {
                $cards[] = ['label' => 'Cevap bekleyen soru', 'value' => (string) $n, 'url' => '/yonetim/sorular', 'tone' => 'warn', 'order' => 10];
            }
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->post('/urun/{id:int}/soru', [StoreController::class, 'ask'])->middleware('throttle:5,600');
        $r->post('/takim/{id:int}/sepete', [StoreController::class, 'addBundle'])->middleware('throttle:30,60');
        $r->get('/koleksiyon/{slug}', [StoreController::class, 'collection']);
        $r->get('/ortak/{token}', [StoreController::class, 'affiliateReport']);
        $r->group('/yonetim', ['auth', 'perm:growth.manage'], function (Router $r) {
            $r->get('/sorular', [AdminController::class, 'questions'])->name('growth.questions');
            $r->post('/sorular/{id:int}', [AdminController::class, 'answer']);
            $r->get('/takimlar', [AdminController::class, 'bundles'])->name('growth.bundles');
            $r->post('/takimlar', [AdminController::class, 'saveBundle']);
            $r->get('/koleksiyonlar', [AdminController::class, 'collections'])->name('growth.collections');
            $r->post('/koleksiyonlar', [AdminController::class, 'saveCollection']);
            $r->post('/koleksiyonlar/{id:int}/sil', [AdminController::class, 'deleteCollection']);
            $r->get('/ortaklar', [AdminController::class, 'affiliates'])->name('growth.affiliates');
            $r->post('/ortaklar', [AdminController::class, 'saveAffiliate']);
            $r->post('/ortaklar/siparis/{id:int}', [AdminController::class, 'affiliateOrder']);
            $r->get('/cop-kutusu', [AdminController::class, 'trash'])->name('growth.trash');
            $r->post('/cop-kutusu/{id:int}/geri', [AdminController::class, 'restore']);
            $r->post('/cop-kutusu/{id:int}/sil', [AdminController::class, 'purge']);
            $r->get('/popuplar', [AdminController::class, 'popups'])->name('growth.popups');
            $r->post('/popuplar', [AdminController::class, 'savePopup']);
        });
    }

    public function install(App $app): void
    {
        $st = $app->settings();
        if ($st->get('growth.tiers') === '') {
            $st->set('growth.tiers', json_encode(Growth::tiers(), JSON_UNESCAPED_UNICODE));
        }
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Ürün soruları', 'url' => '/yonetim/sorular', 'icon' => 'chat', 'permission' => 'growth.manage', 'order' => 46, 'group' => 'Müşteri iletişimi'],
            ['label' => 'Takım ürünler', 'url' => '/yonetim/takimlar', 'icon' => 'box', 'permission' => 'growth.manage', 'order' => 47, 'group' => 'Kampanyalar'],
            ['label' => 'Koleksiyonlar', 'url' => '/yonetim/koleksiyonlar', 'icon' => 'layout', 'permission' => 'growth.manage', 'order' => 48, 'group' => 'Kampanyalar'],
            ['label' => 'Satış ortakları', 'url' => '/yonetim/ortaklar', 'icon' => 'users', 'permission' => 'growth.manage', 'order' => 49, 'group' => 'Büyüme'],
            ['label' => 'Süreli pop-up', 'url' => '/yonetim/popuplar', 'icon' => 'bell', 'permission' => 'growth.manage', 'order' => 50, 'group' => 'Kampanyalar'],
            ['label' => 'Çöp kutusu', 'url' => '/yonetim/cop-kutusu', 'icon' => 'folder', 'permission' => 'growth.manage', 'order' => 160, 'group' => 'Katalog'],
        ];
    }
}
