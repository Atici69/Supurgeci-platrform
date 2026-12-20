<?php
declare(strict_types=1);

namespace Sp\Modules\Mobileapi;

use Sp\Core\App;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Shop\Address;
use Sp\Modules\Shop\Cart;
use Sp\Modules\Shop\Module as ShopModule;

/**
 * Mobil uygulama mağaza API'si (/api/app/v1). Çerez ve oturum yoktur:
 *  - Üye: "Authorization: Bearer spa_..." (girişte verilir)
 *  - Sepet: "X-Cart-Token" (sepet ilk değiştiğinde yanıtta cart_token olarak döner)
 * Ödeme, sitenin güvenli ödeme sayfasında (pay_url) uygulama içi tarayıcıda alınır; kart bilgisi uygulamaya girmez.
 */
final class ApiController
{
    private int $customerId = 0;

    public function __construct(private App $app)
    {
    }

    /** Her istekte kimliği ve sepeti başlıklardan bağla (bellek içi oturum). */
    private function bind(Request $r): void
    {
        $s = $this->app->session();
        $s->forget('shop.customer');
        $s->forget('shop.cart');
        $this->customerId = $this->app->container->get('mobile.auth')->customerId($r->header('Authorization'));
        if ($this->customerId) {
            $s->set('shop.customer', $this->customerId);
        }
        $cartToken = $r->header('X-Cart-Token');
        if (preg_match('/^[a-f0-9]{40}$/', $cartToken)) {
            $row = $this->app->db()->first('SELECT token, customer_id FROM carts WHERE token = ?', [$cartToken]);
            // başka bir üyenin sepeti bu anahtarla açılamaz
            if ($row && ((int) $row['customer_id'] === 0 || (int) $row['customer_id'] === $this->customerId)) {
                $s->set('shop.cart', $cartToken);
            }
        }
        $this->app->container->get('customers')->reset();
        $this->cart()->reset();
    }

    private function cart(): Cart
    {
        return $this->app->container->get('cart');
    }

    private function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status)->withHeader('Cache-Control', 'no-store');
    }

    private function error(string $message, int $status = 422): Response
    {
        return $this->json(['error' => $message], $status);
    }

    private function needCustomer(): void
    {
        if (!$this->customerId) {
            throw new HttpException(401, 'Bu işlem için giriş yapın.');
        }
    }

    private function sf(): \Sp\Modules\Storefront\Storefront
    {
        return $this->app->container->get('storefront');
    }

    /** Ürün kartı */
    private function card(array $p): array
    {
        $price = (float) $p['price'];
        $compare = (float) $p['compare_price'];
        return [
            'id' => (int) $p['id'], 'name' => (string) $p['name'], 'slug' => (string) $p['slug'], 'brand' => (string) ($p['brand_name'] ?? ''),
            'price' => $price, 'compare_price' => $compare > $price ? $compare : null,
            'discount_percent' => $compare > $price ? (int) round(($compare - $price) / $compare * 100) : 0,
            'in_stock' => !(int) $p['track_stock'] || (int) $p['stock'] > 0 || (int) ($p['allow_backorder'] ?? 0),
            'condition' => (string) ($p['item_condition'] ?? 'new'), 'rating' => (float) ($p['rating'] ?? 0), 'review_count' => (int) ($p['review_count'] ?? 0),
            'image' => !empty($p['image']) ? $this->sf()->productImg((string) $p['image'], 'medium') : null,
            'url' => Catalog::productUrl($p),
        ];
    }

    private function cartData(): array
    {
        $items = $this->cart()->items();
        $customer = $this->app->container->get('customers')->current();
        $t = $this->cart()->totals($items, null, $customer);
        $row = $this->cart()->row();
        return [
            'cart_token' => (string) ($row['token'] ?? ''),
            'items' => array_map(fn($i) => [
                'id' => $i['id'], 'product_id' => (int) ($i['product']['id'] ?? 0), 'variant_id' => (int) ($i['variant']['id'] ?? 0), 'name' => $i['name'],
                'variant' => $i['variant_label'], 'qty' => $i['qty'], 'price' => $i['price'], 'line_total' => $i['line'],
                'image' => $i['image'] !== '' ? $this->sf()->productImg($i['image'], 'thumb') : null, 'problem' => $i['problem'] ?: null,
            ], $items),
            'coupon' => (string) ($row['coupon_code'] ?? ''),
            'totals' => ['count' => $t['count'], 'subtotal' => $t['subtotal'], 'discount' => $t['discount_total'],
                'discounts' => array_map(fn($d) => ['label' => (string) ($d['label'] ?? 'İndirim'), 'amount' => (float) $d['amount']], $t['discounts']),
                'points' => $t['points'], 'shipping' => $t['shipping'], 'free_shipping_left' => $t['free_left'], 'grand_total' => $t['grand']],
        ];
    }

    /* ---------------------------------------------------------------- mağaza */

    public function config(Request $r): Response
    {
        $this->bind($r);
        $pages = [];
        foreach ($this->sf()->footerPages() as $group) {
            foreach ($group as $pg) {
                $pages[] = ['title' => (string) $pg['title'], 'url' => url('/sayfa/' . $pg['slug'])];
            }
        }
        return $this->json(['data' => [
            'store_name' => setting('store.name', 'Süpürgeci'), 'logo' => asset('themes/' . $this->app->view()->theme() . '/assets/img/logo.svg'),
            'colors' => ['primary' => '#1d5fd1', 'navy' => '#0b1f3a'],
            'free_shipping_limit' => $this->sf()->freeShippingLimit(), 'currency' => 'TRY',
            'whatsapp' => $this->sf()->whatsappLink(), 'phone' => setting('store.phone'), 'email' => setting('store.email'),
            'announcements' => $this->sf()->announcements(), 'pages' => $pages,
            'buyback_url' => url('/robotunu-sat'), 'web_url' => url('/'),
            'min_app_version' => setting('mobile.min_version', '1.0.0'),
            'sorts' => ['onerilen' => 'Önerilen', 'cok-satan' => 'Çok satanlar', 'yeni' => 'En yeniler', 'ucuz' => 'Fiyat: artan', 'pahali' => 'Fiyat: azalan'],
        ]]);
    }

    public function home(Request $r): Response
    {
        $this->bind($r);
        $sf = $this->sf();
        $sliders = array_map(fn($s) => ['title' => (string) ($s['title'] ?? ''), 'subtitle' => (string) ($s['subtitle'] ?? ''),
            'image' => $sf->img((string) $s['image'], 'large'), 'mobile_image' => $s['mobile_image'] ? $sf->img((string) $s['mobile_image'], 'large') : null,
            'link' => (string) ($s['link'] ?? '')], $sf->sliders('hero'));
        $tiles = array_map(fn($c) => ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'image' => !empty($c['image']) ? $sf->img((string) $c['image'], 'medium') : null],
            $sf->categoryTiles(12));
        $deals = [];
        if ($this->app->container->has('deals')) {
            foreach ($this->app->container->get('deals')->showcase(3) as $d) {
                $card = $this->card(['id' => $d['product_id']] + $d);
                $deals[] = ['product' => $card, 'deal_price' => (float) $d['deal_price'], 'original_price' => (float) $d['original_price'],
                    'ends_at' => date('c', (int) $d['ends_ts']), 'stock_left' => $d['left']];
            }
        }
        return $this->json(['data' => [
            'sliders' => $sliders, 'categories' => $tiles, 'deals' => $deals,
            'sections' => [
                ['key' => 'cok-satan', 'title' => 'Çok satanlar', 'products' => array_map([$this, 'card'], $sf->products('cok-satan', 10))],
                ['key' => 'yeni', 'title' => 'Yeni ürünler', 'products' => array_map([$this, 'card'], $sf->products('yeni', 10))],
                ['key' => 'firsat', 'title' => 'İndirimli ürünler', 'products' => array_map([$this, 'card'], $sf->products('firsat', 10))],
                ['key' => 'used', 'title' => 'İkinci el robotlar', 'products' => array_map([$this, 'card'], $sf->products('used', 10))],
            ],
            'brands' => array_map(fn($b) => ['id' => (int) $b['id'], 'name' => (string) $b['name'], 'logo' => !empty($b['logo']) ? $sf->img((string) $b['logo'], 'thumb') : null],
                $sf->brands(true)),
        ]]);
    }

    public function products(Request $r): Response
    {
        $this->bind($r);
        $db = $this->app->db();
        $category = $r->int('category') ?: (int) $db->value('SELECT id FROM categories WHERE slug = ? AND active = 1', [$r->str('category_slug')]);
        $brand = $r->int('brand') ?: (int) $db->value('SELECT id FROM brands WHERE slug = ? AND active = 1', [$r->str('brand_slug')]);
        $f = ['q' => mb_substr($r->str('q'), 0, 80), 'category' => $category, 'brand' => $brand ?: null,
            'sort' => isset(Catalog::SORTS[$r->str('sort')]) ? $r->str('sort') : 'onerilen', 'min' => (float) $r->str('min'), 'max' => (float) $r->str('max'),
            'in_stock' => $r->str('in_stock') === '1', 'condition' => $r->str('condition'), 'discounted' => $r->str('discounted') === '1'];
        $res = $this->sf()->catalog()->query(array_filter($f, fn($v) => $v !== null && $v !== '' && $v !== 0 && $v !== 0.0 && $v !== false), max(1, $r->int('page', 1)), 20);
        return $this->json(['data' => array_map([$this, 'card'], $res['rows']), 'meta' => ['page' => $res['page'], 'pages' => $res['pages'], 'total' => $res['total']]]);
    }

    public function product(Request $r): Response
    {
        $this->bind($r);
        $slug = $r->param('slug');
        $p = $slug !== '' ? $this->sf()->catalog()->findBySlug($slug) : $this->sf()->catalog()->find((int) $r->param('id'));
        if (!$p || !$p['active']) {
            throw new HttpException(404, 'Ürün bulunamadı.');
        }
        $sf = $this->sf();
        $p['image'] = $p['images'][0]['path'] ?? null;
        $related = $p['category_id'] ? $sf->catalog()->query(['category' => (int) $p['category_id'], 'in_stock' => true], 1, 9)['rows'] : [];
        $fav = $this->customerId && (bool) $this->app->db()->value('SELECT id FROM favorites WHERE customer_id = ? AND product_id = ?', [$this->customerId, $p['id']]);
        $reviews = $this->app->db()->tableExists('product_reviews')
            ? $this->app->db()->all("SELECT name, rating, title, body, created_at FROM product_reviews WHERE product_id = ? AND status = 'approved' ORDER BY id DESC LIMIT 10", [$p['id']]) : [];
        return $this->json(['data' => $this->card($p) + [
            'description' => trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $p['description'])), ENT_QUOTES, 'UTF-8')),
            'sku' => (string) $p['sku'], 'images' => array_map(fn($i) => ['large' => $sf->productImg((string) $i['path'], 'large'), 'thumb' => $sf->productImg((string) $i['path'], 'thumb')], $p['images']),
            'specs' => array_values(array_filter(array_map(fn($s) => ['name' => (string) ($s['k'] ?? $s['name'] ?? ''), 'value' => (string) ($s['v'] ?? $s['value'] ?? '')], (array) $p['specs']), fn($s) => $s['name'] !== '')),
            'options' => $p['options'],
            'variants' => array_map(fn($v) => ['id' => (int) $v['id'], 'title' => (string) $v['title'], 'options' => $v['options'], 'price' => Catalog::price($p, $v),
                'in_stock' => Catalog::inStock($p, $v), 'active' => (bool) $v['active']], $p['variants']),
            'is_favorite' => $fav, 'stock' => (int) $p['track_stock'] ? max(0, (int) $p['stock']) : null,
            'warranty' => setting('store.warranty_text', 'Orijinal ürün, faturalı ve garantili.'),
            'shipping_note' => $sf->freeShippingLimit() > 0 ? money($sf->freeShippingLimit()) . ' ve üzeri siparişlerde kargo ücretsiz.' : '',
            'exchange_days' => (int) setting('store.exchange_days', '14'),
            'reviews' => array_map(fn($x) => ['name' => (string) $x['name'], 'rating' => (int) $x['rating'], 'title' => (string) $x['title'], 'body' => (string) $x['body'], 'date' => substr((string) $x['created_at'], 0, 10)], $reviews),
            'related' => array_values(array_map([$this, 'card'], array_filter($related, fn($x) => (int) $x['id'] !== (int) $p['id']))),
        ]]);
    }

    public function categories(Request $r): Response
    {
        $this->bind($r);
        $out = [];
        foreach ($this->sf()->catalog()->categories() as $c) {
            if (!empty($c['active'])) {
                $out[] = ['id' => (int) $c['id'], 'parent_id' => (int) $c['parent_id'], 'name' => (string) $c['name']];
            }
        }
        return $this->json(['data' => $out]);
    }

    public function brands(Request $r): Response
    {
        $this->bind($r);
        $sf = $this->sf();
        return $this->json(['data' => array_map(fn($b) => ['id' => (int) $b['id'], 'name' => (string) $b['name'], 'product_count' => (int) ($b['product_count'] ?? 0),
            'logo' => !empty($b['logo']) ? $sf->img((string) $b['logo'], 'thumb') : null], $sf->brands())]);
    }

    /* ------------------------------------------------- uyumlu parça bulucu */

    private function compat(): ?\Sp\Modules\Compat\Compat
    {
        return $this->app->container->has('compat') ? $this->app->container->get('compat') : null;
    }

    public function finderBrands(Request $r): Response
    {
        $this->bind($r);
        $c = $this->compat();
        return $this->json(['data' => $c ? array_map(fn($b) => ['id' => (int) $b['id'], 'name' => (string) $b['name']], $c->brands()) : []]);
    }

    public function finderModels(Request $r): Response
    {
        $this->bind($r);
        $c = $this->compat();
        return $this->json(['data' => $c ? array_map(fn($m) => ['id' => (int) $m['id'], 'name' => (string) $m['name']], $c->models((int) $r->param('id'))) : []]);
    }

    public function finderProducts(Request $r): Response
    {
        $this->bind($r);
        $c = $this->compat();
        $ids = $c ? $c->productIdsForModel((int) $r->param('id')) : [];
        $rows = $ids ? $this->sf()->catalog()->query(['ids' => $ids], max(1, $r->int('page', 1)), 40)['rows'] : [];
        return $this->json(['data' => array_map([$this, 'card'], $rows)]);
    }

    /* ---------------------------------------------------------------- üyelik */

    public function register(Request $r): Response
    {
        $this->bind($r);
        $j = $r->json() + $r->post;
        if (empty($j['accept_terms'])) {
            return $this->error('Üyelik sözleşmesini ve KVKK aydınlatma metnini onaylamanız gerekiyor.');
        }
        $customers = $this->app->container->get('customers');
        $id = $customers->register(['email' => (string) ($j['email'] ?? ''), 'password' => (string) ($j['password'] ?? ''), 'first_name' => (string) ($j['first_name'] ?? ''),
            'last_name' => (string) ($j['last_name'] ?? ''), 'phone' => (string) ($j['phone'] ?? ''), 'consent_email' => !empty($j['consent_email']), 'consent_sms' => !empty($j['consent_sms'])]);
        if (is_string($id)) {
            return $this->error($id);
        }
        if (!empty($j['consent_email']) || !empty($j['consent_sms'])) {
            $this->app->events()->dispatch('consent.given', ['email' => mb_strtolower(trim((string) $j['email'])), 'phone' => (string) ($j['phone'] ?? ''),
                'email_ok' => !empty($j['consent_email']), 'sms_ok' => !empty($j['consent_sms']), 'source' => 'uygulama', 'ip' => $r->ip()]);
        }
        return $this->loggedIn((int) $id, (string) ($j['device'] ?? ''), 201);
    }

    public function login(Request $r): Response
    {
        $this->bind($r);
        $j = $r->json() + $r->post;
        $c = $this->app->container->get('customers')->attempt((string) ($j['email'] ?? ''), (string) ($j['password'] ?? ''));
        if (!$c) {
            return $this->error('E-posta ya da şifre hatalı.', 401);
        }
        return $this->loggedIn((int) $c['id'], (string) ($j['device'] ?? ''));
    }

    /** Anahtar ver; misafir sepeti üyenin sepetiyle birleşir. */
    private function loggedIn(int $customerId, string $device, int $status = 200): Response
    {
        $token = $this->app->container->get('mobile.auth')->issue($customerId, $device);
        $this->customerId = $customerId;
        $this->app->session()->set('shop.customer', $customerId);
        $this->app->container->get('customers')->reset();
        $this->cart()->attachCustomer($customerId);
        $this->cart()->reset();
        $this->app->db()->update('customers', ['last_login_at' => $this->app->db()->now()], ['id' => $customerId]);
        return $this->json(['data' => ['token' => $token, 'customer' => $this->me(), 'cart_token' => (string) ($this->cart()->row()['token'] ?? '')]], $status);
    }

    public function logout(Request $r): Response
    {
        $this->bind($r);
        $this->app->container->get('mobile.auth')->revoke($r->header('Authorization'));
        $j = $r->json();
        if (!empty($j['push_token']) && $this->customerId) {
            $this->app->db()->delete('mobile_devices', ['push_token' => (string) $j['push_token'], 'customer_id' => $this->customerId]);
        }
        return $this->json(['data' => ['ok' => true]]);
    }

    public function forgot(Request $r): Response
    {
        $this->bind($r);
        $email = (string) (($r->json() + $r->post)['email'] ?? '');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->app->container->get('customers')->sendReset($email);
        }
        // hesap olup olmadığı belli edilmez
        return $this->json(['data' => ['message' => 'Bu e-postayla bir hesap varsa şifre yenileme bağlantısı gönderildi.']]);
    }

    private function me(): array
    {
        $c = $this->app->container->get('customers')->current();
        return $c ? ['id' => (int) $c['id'], 'email' => (string) $c['email'], 'first_name' => (string) $c['first_name'], 'last_name' => (string) $c['last_name'],
            'phone' => (string) $c['phone'], 'points' => (int) $c['points']] : [];
    }

    public function profile(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        return $this->json(['data' => $this->me()]);
    }

    public function orders(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        $rows = $this->app->db()->all('SELECT id FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 50', [$this->customerId]);
        return $this->json(['data' => array_map(fn($x) => $this->orderData($this->app->container->get('orders')->find((int) $x['id']), false), $rows)]);
    }

    public function order(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        $o = $this->app->container->get('orders')->findByNumber($r->param('number'));
        if (!$o || (int) $o['customer_id'] !== $this->customerId) {
            throw new HttpException(404, 'Sipariş bulunamadı.');
        }
        return $this->json(['data' => $this->orderData($o, true)]);
    }

    /** Misafir sipariş takibi: sipariş anahtarıyla */
    public function orderByToken(Request $r): Response
    {
        $this->bind($r);
        $token = $r->param('token');
        $o = preg_match('/^[a-f0-9]{40}$/', $token) ? $this->app->container->get('orders')->findByToken($token) : null;
        if (!$o) {
            throw new HttpException(404, 'Sipariş bulunamadı.');
        }
        return $this->json(['data' => $this->orderData($o, true)]);
    }

    private const STATUS = ['pending' => 'Ödeme bekleniyor', 'processing' => 'Hazırlanıyor', 'shipped' => 'Kargoda', 'delivered' => 'Teslim edildi',
        'completed' => 'Tamamlandı', 'cancelled' => 'İptal edildi', 'refunded' => 'İade edildi'];

    private function orderData(?array $o, bool $full): array
    {
        if (!$o) {
            return [];
        }
        $g = $this->app->container->get('payments')->get((string) $o['payment_method']);
        $base = ShopModule::present($o);
        $out = ['number' => $o['number'], 'status' => $o['status'], 'status_label' => self::STATUS[$o['status']] ?? $o['status'],
            'payment_status' => $o['payment_status'], 'grand_total' => $base['grand_total'], 'created_at' => $o['created_at'],
            'item_count' => (int) $this->app->db()->value('SELECT COALESCE(SUM(qty), 0) FROM order_items WHERE order_id = ?', [$o['id']])];
        if (!$full) {
            return $out;
        }
        $sf = $this->sf();
        $carrierLabel = $o['carrier'] !== '' ? (string) $this->app->events()->filter('shop.carrier_label', (string) $o['carrier'], ['code' => $o['carrier']]) : '';
        return $out + [
            'items' => array_map(fn($i) => ['name' => $i['name'], 'variant' => $i['variant_label'], 'qty' => (int) $i['qty'], 'price' => (float) $i['unit_price'],
                'line_total' => (float) $i['line_total'], 'image' => $i['image'] !== '' ? $sf->productImg((string) $i['image'], 'thumb') : null], $o['items'] ?? []),
            'subtotal' => $base['subtotal'], 'discount' => $base['discount_total'], 'shipping' => $base['shipping_total'],
            'payment_method' => $g ? $g->label() : (string) $o['payment_method'], 'installments' => (int) $o['installments'],
            'shipping_address' => json_decode((string) $o['shipping_address'], true) ?: [],
            'carrier' => $carrierLabel, 'tracking_number' => (string) $o['tracking_number'],
            'history' => array_map(fn($h) => ['status' => self::STATUS[$h['status']] ?? $h['status'], 'note' => (string) $h['note'], 'date' => (string) $h['created_at']],
                $this->app->db()->all('SELECT status, note, created_at FROM order_history WHERE order_id = ? AND (notified = 1 OR status IN (?, ?)) ORDER BY id', [$o['id'], 'pending', 'processing'])),
            'pay_url' => $g && $g->online() && $o['status'] === 'pending' && $o['payment_status'] !== 'paid' ? url('/siparis/' . $o['track_token'] . '/ode') : null,
            'web_url' => url('/siparis/' . $o['track_token']),
        ];
    }

    public function favorites(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        $ids = array_map('intval', array_column($this->app->db()->all('SELECT product_id FROM favorites WHERE customer_id = ? ORDER BY id DESC', [$this->customerId]), 'product_id'));
        $rows = $ids ? $this->sf()->catalog()->query(['ids' => $ids], 1, 100)['rows'] : [];
        return $this->json(['data' => array_map([$this, 'card'], $rows)]);
    }

    public function toggleFavorite(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        $pid = (int) $r->param('id');
        if (!$this->app->db()->value('SELECT id FROM products WHERE id = ? AND active = 1', [$pid])) {
            throw new HttpException(404, 'Ürün bulunamadı.');
        }
        return $this->json(['data' => ['is_favorite' => $this->app->container->get('customers')->toggleFavorite($this->customerId, $pid)]]);
    }

    public function addresses(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        return $this->json(['data' => $this->app->container->get('customers')->addresses($this->customerId), 'cities' => Address::CITIES]);
    }

    public function saveAddress(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        $a = Address::clean((array) ($r->json() + $r->post));
        if ($e = Address::errors($a)) {
            return $this->error(implode(' ', $e));
        }
        $id = $this->app->container->get('customers')->saveAddress($this->customerId, $a + ['title' => mb_substr($r->str('title') ?: 'Adresim', 0, 60)]);
        return $this->json(['data' => ['id' => $id]], 201);
    }

    public function device(Request $r): Response
    {
        $this->bind($r);
        $this->needCustomer();
        $j = $r->json() + $r->post;
        $token = (string) ($j['push_token'] ?? '');
        if (!preg_match('/^ExponentPushToken\[[A-Za-z0-9_-]{10,120}\]$/', $token)) {
            return $this->error('Geçersiz bildirim anahtarı.');
        }
        $db = $this->app->db();
        $platform = in_array($j['platform'] ?? '', ['ios', 'android'], true) ? (string) $j['platform'] : 'unknown';
        if ($db->value('SELECT id FROM mobile_devices WHERE push_token = ?', [$token])) {
            $db->update('mobile_devices', ['customer_id' => $this->customerId, 'platform' => $platform, 'updated_at' => $db->now()], ['push_token' => $token]);
        } else {
            $db->insert('mobile_devices', ['customer_id' => $this->customerId, 'push_token' => $token, 'platform' => $platform, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        }
        return $this->json(['data' => ['ok' => true]]);
    }

    /* ---------------------------------------------------------------- sepet */

    public function cartShow(Request $r): Response
    {
        $this->bind($r);
        return $this->json(['data' => $this->cartData()]);
    }

    public function cartAdd(Request $r): Response
    {
        $this->bind($r);
        $j = $r->json() + $r->post;
        $err = $this->cart()->add((int) ($j['product_id'] ?? 0), (int) ($j['variant_id'] ?? 0), max(1, min(99, (int) ($j['qty'] ?? 1))));
        if ($err) {
            return $this->error($err);
        }
        $this->cart()->reset();
        return $this->json(['data' => $this->cartData()]);
    }

    public function cartUpdate(Request $r): Response
    {
        $this->bind($r);
        $qty = (int) (($r->json() + $r->post)['qty'] ?? 1);
        $err = $qty <= 0 ? null : $this->cart()->setQty((int) $r->param('id'), min(99, $qty));
        if ($qty <= 0) {
            $this->cart()->remove((int) $r->param('id'));
        }
        if ($err) {
            return $this->error($err);
        }
        $this->cart()->reset();
        return $this->json(['data' => $this->cartData()]);
    }

    public function cartRemove(Request $r): Response
    {
        $this->bind($r);
        $this->cart()->remove((int) $r->param('id'));
        $this->cart()->reset();
        return $this->json(['data' => $this->cartData()]);
    }

    public function cartCoupon(Request $r): Response
    {
        $this->bind($r);
        $code = (string) (($r->json() + $r->post)['code'] ?? '');
        if (!$this->app->container->has('coupons')) {
            return $this->error('Kupon kullanılamıyor.');
        }
        if ($code === '') {
            $this->cart()->set('coupon_code', '');
            $this->cart()->reset();
            return $this->json(['data' => $this->cartData()]);
        }
        $cp = $this->app->container->get('coupons');
        $code = $cp::normalize($code);
        $t = $this->cart()->totals();
        $res = $cp->evaluate($cp->find($code), $this->cart()->items(), (float) $t['subtotal'], $this->app->container->get('customers')->current(),
            (string) ($this->cart()->row()['email'] ?? ''));
        if (!$res['ok']) {
            return $this->error((string) $res['message']);
        }
        $this->cart()->set('coupon_code', $code);
        $this->cart()->reset();
        return $this->json(['data' => $this->cartData()]);
    }

    /* ---------------------------------------------------------------- sipariş */

    public function checkoutOptions(Request $r): Response
    {
        $this->bind($r);
        $methods = [];
        foreach ($this->app->container->get('payments')->enabled() as $code => $g) {
            $methods[] = ['code' => $code, 'label' => $g->label(), 'description' => $g->description()];
        }
        $customer = $this->app->container->get('customers')->current();
        return $this->json(['data' => ['payment_methods' => $methods, 'cities' => Address::CITIES,
            'addresses' => $customer ? $this->app->container->get('customers')->addresses((int) $customer['id']) : [],
            'email' => (string) ($customer['email'] ?? ''), 'points' => (int) ($customer['points'] ?? 0),
            'terms_url' => url('/sayfa/mesafeli-satis-sozlesmesi'), 'info_url' => url('/sayfa/on-bilgilendirme-formu'), 'cart' => $this->cartData()]]);
    }

    public function checkout(Request $r): Response
    {
        $this->bind($r);
        $j = $r->json() + $r->post;
        $customers = $this->app->container->get('customers');
        $customer = $customers->current();
        $email = mb_strtolower(trim((string) ($customer['email'] ?? ($j['email'] ?? ''))));
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Geçerli bir e-posta adresi yazın.';
        }
        $shipIn = (array) ($j['ship'] ?? []);
        if ($customer && !empty($j['address_id'])) {
            $saved = $this->app->db()->first('SELECT * FROM customer_addresses WHERE id = ? AND customer_id = ?', [(int) $j['address_id'], $customer['id']]);
            if ($saved) {
                $shipIn = $saved;
            }
        }
        $ship = Address::clean($shipIn);
        $errors = array_merge($errors, Address::errors($ship));
        $billSame = !array_key_exists('bill_same', $j) || !empty($j['bill_same']);
        $bill = $billSame ? $ship : Address::clean((array) ($j['bill'] ?? []));
        if (!$billSame) {
            $errors = array_merge($errors, array_map(fn($e) => 'Fatura adresi: ' . $e, Address::errors($bill)));
        }
        if (empty($j['accept_terms'])) {
            $errors[] = 'Ön bilgilendirme formunu ve mesafeli satış sözleşmesini onaylamanız gerekiyor.';
        }
        if ($errors) {
            return $this->error(implode(' ', array_unique($errors)));
        }
        if ($customer && isset($j['use_points'])) {
            $this->cart()->set('points_to_use', max(0, (int) $j['use_points']));
            $this->cart()->reset();
        }
        if ($customer && !empty($j['save_address']) && empty($j['address_id'])) {
            $customers->saveAddress((int) $customer['id'], $ship + ['title' => 'Teslimat adresi']);
        }
        $order = $this->app->container->get('orders')->createFromCart($this->cart(), [
            'email' => $email, 'shipping' => $ship, 'billing' => $bill, 'note' => mb_substr((string) ($j['note'] ?? ''), 0, 1000), 'payment' => (string) ($j['payment'] ?? ''),
            'ip' => $r->ip(), 'user_agent' => 'Süpürgeci uygulaması ' . mb_substr($r->header('User-Agent'), 0, 200),
        ], $customer);
        if (is_string($order)) {
            return $this->error($order);
        }
        if (!empty($j['consent_email']) || !empty($j['consent_sms'])) {
            $this->app->events()->dispatch('consent.given', ['email' => $email, 'phone' => (string) ($ship['phone'] ?? ''), 'email_ok' => !empty($j['consent_email']),
                'sms_ok' => !empty($j['consent_sms']), 'source' => 'uygulama', 'ip' => $r->ip()]);
        }
        $g = $this->app->container->get('payments')->get((string) $order['payment_method']);
        return $this->json(['data' => [
            'number' => $order['number'], 'track_token' => $order['track_token'], 'grand_total' => (float) $order['grand_total'],
            'pay_url' => $g && $g->online() ? url('/siparis/' . $order['track_token'] . '/ode') : null,
            'order_url' => url('/siparis/' . $order['track_token']),
        ]], 201);
    }
}
