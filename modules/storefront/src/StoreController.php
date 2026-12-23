<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;

class StoreController extends Controller
{
    protected function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    protected function maintenance(): ?Response
    {
        if ($this->app->settings()->bool('site.maintenance') && !$this->app->auth()->check()) {
            return $this->view('maintenance', [], 503)->withHeader('Retry-After', '3600');
        }
        return null;
    }

    public function home(Request $r): Response
    {
        return $this->maintenance() ?? $this->view('home', [
            'title' => setting('seo.title', setting('site.name', 'Süpürgeci') . ' · Robot süpürge, dikey süpürge ve yedek parça'),
            'description' => setting('seo.description', 'Robot süpürge, dikey süpürge, yedek parça ve ikinci el robotlar. Uymazsa ücretsiz değişim, WhatsApp destek.'),
            'canonical' => url('/'),
        ]);
    }

    public function all(Request $r): Response
    {
        return $this->listing($r, [], 'Tüm ürünler', url('/urunler'));
    }

    public function deals(Request $r): Response
    {
        return $this->listing($r, ['discounted' => true], 'Kampanyalı ürünler', url('/kampanyalar'));
    }

    /** Süren tüm saatlik fırsatlar (ana sayfa fırsat şeridindeki "Tümünü gör"). Fırsat modülü yoksa kampanyalı ürünlere gider. */
    public function hourlyDeals(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        if (!$this->app->container->has('deals')) {
            return Response::redirect(url('/kampanyalar'));
        }
        $svc = $this->app->container->get('deals');
        $heading = trim((string) ($svc->autoConfig()['title'] ?? '')) ?: '2 Saatlik Fırsat';
        return $this->view('deals', ['title' => $heading, 'heading' => $heading, 'canonical' => url('/firsatlar'), 'deals' => $svc->showcase(60)]);
    }

    public function secondHand(Request $r): Response
    {
        return $this->listing($r, ['condition' => 'used'], 'İkinci el robot süpürgeler', url('/ikinci-el'), [
            'intro' => 'Kondisyonu ve kutu içeriği açıkça yazılmış ikinci el robotlar. Robotunu satmak istersen teklif al.',
        ]);
    }

    public function search(Request $r): Response
    {
        $q = mb_substr($r->str('q'), 0, 100);
        return $this->listing($r, ['q' => $q], $q !== '' ? "“{$q}” için sonuçlar" : 'Arama', url('/ara?q=' . rawurlencode($q)), ['noindex' => true]);
    }

    public function suggest(Request $r): Response
    {
        $q = mb_substr($r->str('q'), 0, 60);
        if (mb_strlen($q) < 2) {
            return Response::json(['items' => []]);
        }
        $res = $this->catalog()->query(['q' => $q], 1, 6);
        $media = $this->app->container->get('media');
        return Response::json(['items' => array_map(fn($p) => ['name' => $p['name'], 'url' => Catalog::productUrl($p), 'price' => money($p['price']),
            'image' => $p['image'] ? $media->url($p['image'], 'thumb') : null], $res['rows']), 'total' => $res['total']]);
    }

    public function category(Request $r): Response
    {
        $c = null;
        foreach ($this->catalog()->categories() as $cat) {
            if ($cat['slug'] === $r->param('slug') && $cat['active']) {
                $c = $cat;
                break;
            }
        }
        if (!$c) {
            throw new HttpException(404);
        }
        $all = $this->catalog()->categories();
        $filled = $this->catalog()->filledCategoryIds();
        $base = ['category' => (int) $c['id']];
        if (in_array($c['slug'], [\Sp\Modules\Catalog\CategoryLayout::ROBOT_PARTS, \Sp\Modules\Catalog\CategoryLayout::DIKEY_PARTS], true)) {
            $base['rank_categories'] = (new \Sp\Modules\Catalog\CategoryLayout($this->app))->rankIds((string) $c['slug']);
        }
        return $this->listing($r, $base, (string) $c['name'], url('/kategori/' . $c['slug']), [
            'category' => $c,
            'breadcrumbs' => array_map(fn($x) => ['label' => $x['name'], 'url' => Catalog::categoryUrl($x)], $this->catalog()->categoryPath((int) $c['id'])),
            'subcategories' => array_values(array_filter(array_map(fn($id) => $all[$id], $c['children']), fn($x) => $x['active'] && isset($filled[(int) $x['id']]))),
            'seo_title' => $c['seo_title'], 'seo_description' => $c['seo_description'], 'bottom_text' => $c['description'], 'auto_seo' => true,
        ]);
    }

    public function brand(Request $r): Response
    {
        $b = $this->app->db()->first('SELECT b.*, m.path AS logo FROM brands b LEFT JOIN media m ON m.id = b.logo_id WHERE b.slug = ? AND b.active = 1', [$r->param('slug')]);
        if (!$b) {
            throw new HttpException(404);
        }
        return $this->listing($r, ['brand' => (int) $b['id']], (string) $b['name'], url('/marka/' . $b['slug']), [
            'brand' => $b, 'seo_title' => $b['seo_title'], 'seo_description' => $b['seo_description'], 'bottom_text' => $b['description'], 'auto_seo' => true,
            'breadcrumbs' => [['label' => 'Markalar', 'url' => url('/markalar')], ['label' => $b['name'], 'url' => url('/marka/' . $b['slug'])]],
        ]);
    }

    public function brands(Request $r): Response
    {
        return $this->maintenance() ?? $this->view('brands', ['title' => 'Markalar', 'canonical' => url('/markalar')]);
    }

    public function product(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $p = $this->catalog()->findBySlug($r->param('slug'));
        if (!$p) {
            throw new HttpException(404);
        }
        $this->app->events()->dispatch('storefront.product_viewed', ['id' => (int) $p['id']]);
        $path = $this->catalog()->categoryPath((int) $p['category_id']);
        // Dikey süpürge parçasıysa içe aktarmadan gelen "robot" ifadelerini göstermeden düzelt (sonraki XML güncellemeleri için de)
        if ($path && ($path[0]['slug'] ?? '') === \Sp\Modules\Catalog\CategoryLayout::DIKEY_PARTS) {
            foreach (['short_description', 'description', 'seo_description'] as $col) {
                $p[$col] = \Sp\Modules\Catalog\StickPartText::fix((string) ($p[$col] ?? ''));
            }
        }
        $related = $p['category_id'] ? array_values(array_filter($this->catalog()->query(['category' => (int) $p['category_id'], 'in_stock' => true], 1, 9)['rows'],
            fn($x) => (int) $x['id'] !== (int) $p['id'])) : [];
        return $this->view('product', [
            'p' => $p,
            'title' => Seo::productTitle($p),
            'description' => Seo::productDescription($p, $path ? (string) end($path)['name'] : ''),
            'keywords' => Seo::productKeywords($p, $path ? (string) end($path)['name'] : ''),
            'category_name' => $path ? (string) end($path)['name'] : '',
            'canonical' => Catalog::productUrl($p),
            'breadcrumbs' => array_merge(array_map(fn($x) => ['label' => $x['name'], 'url' => Catalog::categoryUrl($x)], $path), [['label' => $p['name'], 'url' => Catalog::productUrl($p)]]),
            'related' => array_slice($related, 0, 8),
            'og_image' => $p['images'] ? $this->app->container->get('media')->url($p['images'][0]['path'], 'large') : '',
        ]);
    }

    public function page(Request $r): Response
    {
        $page = $this->app->db()->first('SELECT * FROM pages WHERE slug = ? AND active = 1', [$r->param('slug')]);
        if (!$page) {
            throw new HttpException(404);
        }
        return $this->maintenance() ?? $this->view('page', ['page' => $page, 'title' => $page['seo_title'] ?: $page['title'],
            'description' => $page['seo_description'], 'canonical' => url('/sayfa/' . $page['slug'])]);
    }

    public function faq(Request $r): Response
    {
        return $this->maintenance() ?? $this->view('faq', ['title' => 'Sık sorulan sorular', 'canonical' => url('/sss')]);
    }

    public function newsletter(Request $r): Response
    {
        $email = mb_strtolower($r->str('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !$r->input('consent')) {
            $this->app->session()->flash('Geçerli bir e-posta yazın ve onay kutusunu işaretleyin.', 'error');
            return $this->back($r);
        }
        if (!$this->app->db()->value('SELECT id FROM newsletter_subscribers WHERE email = ?', [$email])) {
            $this->app->db()->insert('newsletter_subscribers', ['email' => $email, 'ip' => $r->ip(), 'active' => 1, 'created_at' => $this->app->db()->now()]);
        }
        $this->app->events()->dispatch('consent.given', ['email' => $email, 'phone' => '', 'email_ok' => true, 'sms_ok' => false, 'source' => 'bulten', 'ip' => $r->ip()]);
        $this->app->session()->flash('Teşekkürler, e-bültene kaydoldunuz.');
        return $this->back($r);
    }

    /** @param array<string, mixed> $base @param array<string, mixed> $extra */
    /** Temizlik malzemeleri kökü ve altındaki kategoriler. @return list<int> */
    protected function cleaningCategoryIds(): array
    {
        $root = (int) $this->app->db()->value('SELECT id FROM categories WHERE slug = ?', [\Sp\Modules\Catalog\CategoryLayout::OTHER]);
        return $root ? $this->catalog()->descendantIds($root) : [];
    }

    protected function listing(Request $r, array $base, string $title, string $canonical, array $extra = []): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $f = $base;
        $brands = array_values(array_filter(array_map('intval', (array) ($r->query['marka'] ?? []))));
        if ($brands && empty($base['brand'])) {
            $f['brand'] = $brands;
        }
        if ($r->str('min') !== '') {
            $f['min'] = (float) $r->str('min');
        }
        if ($r->str('max') !== '') {
            $f['max'] = (float) $r->str('max');
        }
        if ($r->str('stok') === '1') {
            $f['in_stock'] = true;
        }
        if ($r->str('kondisyon') !== '' && empty($base['condition'])) {
            $f['condition'] = $r->str('kondisyon');
        }
        $sort = $r->str('sirala', 'onerilen');
        $f['sort'] = isset(Catalog::SORTS[$sort]) ? $sort : 'onerilen';
        if (!isset($f['demote_categories'])) {
            // temizlik setleri (mop bezi + deterjan) asıl ürünlerin önüne geçmesin; kendi kategorilerinde normal sıra
            $clean = $this->cleaningCategoryIds();
            if ($clean && !(isset($f['category']) && in_array((int) $f['category'], $clean, true))) {
                $f['demote_categories'] = $clean;
            }
        }
        $result = $this->catalog()->query($f, $r->int('sayfa', 1), 24);
        // Filtre panelindeki markalar: bu listedeki ürünlerin markaları
        $facetBase = $base;
        unset($facetBase['brand']);
        $brandFacet = $this->brandFacet($facetBase);
        $filtered = count($r->query) > 0 && !(count($r->query) === 1 && isset($r->query['q']));
        return $this->view('listing', $result + $extra + [
            'title' => !empty($extra['auto_seo']) ? Seo::listingTitle($title, (string) ($extra['seo_title'] ?? '')) : (($extra['seo_title'] ?? '') ?: $title),
            'heading' => $title,
            'description' => !empty($extra['auto_seo']) ? Seo::listingDescription($title, (int) ($result['total'] ?? 0), (string) ($extra['seo_description'] ?? ''))
                : (($extra['seo_description'] ?? '') ?: "$title · " . setting('site.name', 'Süpürgeci')),
            'canonical' => $canonical,
            'noindex' => !empty($extra['noindex']) || $filtered,
            'brandFacet' => $brandFacet,
            'selectedBrands' => $brands,
            'sort' => $f['sort'],
            'query' => $r->query,
            'breadcrumbs' => $extra['breadcrumbs'] ?? [['label' => $title, 'url' => $canonical]],
        ]);
    }

    /** @param array<string, mixed> $f @return list<array<string, mixed>> */
    private function brandFacet(array $f): array
    {
        $res = $this->catalog()->query($f + ['active' => true], 1, 200);
        $ids = array_unique(array_filter(array_map(fn($p) => (int) $p['brand_id'], $res['rows'])));
        if (!$ids) {
            return [];
        }
        return $this->app->db()->all('SELECT id, name FROM brands WHERE id IN (' . implode(',', $ids) . ') ORDER BY name');
    }
}
