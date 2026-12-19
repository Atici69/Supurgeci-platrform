<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Storefront\StoreController;

final class CartController extends StoreController
{
    private function cart(): Cart
    {
        return $this->app->container->get('cart');
    }

    public function show(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $customer = $this->app->container->get('customers')->current();
        $items = $this->cart()->items();
        return $this->view('cart', ['items' => $items, 'totals' => $this->cart()->totals($items, null, $customer), 'customer' => $customer,
            'cartRow' => $this->cart()->row(), 'title' => 'Sepetim', 'canonical' => url('/sepet'), 'noindex' => true]);
    }

    public function add(Request $r): Response
    {
        $pid = $r->int('product_id');
        $variantId = $r->int('variant_id');
        $p = $this->catalog()->find($pid);
        if ($p && !$variantId && ($opts = (array) $r->input('opt', []))) {
            foreach ($p['variants'] as $v) {
                if ($v['active'] && $v['options'] == array_map('strval', $opts)) {
                    $variantId = (int) $v['id'];
                }
            }
        }
        if ($p && !$variantId && array_filter($p['variants'], fn($v) => $v['active']) && !$r->wantsJson()) {
            return $this->redirect(parse_url(Catalog::productUrl($p), PHP_URL_PATH) ?: '/', 'Lütfen ürün seçeneğini seçin.', 'error');
        }
        $custom = (array) $this->app->events()->filter('cart.add_custom', ['error' => null, 'values' => []], ['product_id' => $pid, 'request' => $r]);
        if (!empty($custom['error'])) {
            if ($r->wantsJson()) {
                return Response::json(['ok' => false, 'message' => $custom['error']], 422);
            }
            $this->app->session()->flash((string) $custom['error'], 'error');
            return $this->back($r, '/sepet');
        }
        $error = $this->cart()->add($pid, $variantId, max(1, $r->int('qty', 1)), (array) ($custom['values'] ?? []));
        if ($r->wantsJson()) {
            return Response::json(['ok' => $error === null, 'message' => $error ?? 'Ürün sepete eklendi.', 'count' => $this->cart()->count()], $error ? 422 : 200);
        }
        if ($error) {
            $this->app->session()->flash($error, 'error');
            return $this->back($r, '/sepet');
        }
        if ($r->input('buy_now')) {
            return Response::redirect(url('/odeme'));
        }
        return $this->redirect('/sepet', 'Ürün sepete eklendi.');
    }

    public function update(Request $r): Response
    {
        $notes = [];
        foreach ((array) $r->input('qty', []) as $id => $qty) {
            if ($n = $this->cart()->setQty((int) $id, (int) $qty)) {
                $notes[] = $n;
            }
        }
        if ($r->input('points') !== null) {
            $this->cart()->set('points_to_use', max(0, $r->int('points')));
        }
        return $this->redirect('/sepet', $notes ? implode(' ', $notes) : 'Sepet güncellendi.', $notes ? 'error' : 'success');
    }

    public function remove(Request $r): Response
    {
        $this->cart()->remove((int) $r->param('id'));
        return $this->redirect('/sepet', 'Ürün sepetten çıkarıldı.');
    }

    public function summary(Request $r): Response
    {
        return Response::json(['count' => $this->cart()->count()]);
    }
}
