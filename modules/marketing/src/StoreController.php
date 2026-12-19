<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Controller;

final class StoreController extends Controller
{
    public function coupon(Request $r): Response
    {
        $cart = $this->app->container->get('cart');
        if ($r->input('remove')) {
            $cart->set('coupon_code', '');
            return $this->redirect('/sepet', 'Kupon kaldırıldı.');
        }
        $cp = $this->app->container->get('coupons');
        $code = Coupons::normalize($r->str('code'));
        $t = $cart->totals();
        $res = $cp->evaluate($cp->find($code), $cart->items(), (float) $t['subtotal'], $this->app->container->get('customers')->current(), (string) ($cart->row()['email'] ?? ''));
        if (!$res['ok']) {
            return $this->redirect('/sepet', $res['message'], 'error');
        }
        $cart->set('coupon_code', $code);
        return $this->redirect('/sepet', $res['free_shipping'] ? 'Kupon uygulandı: kargo ücretsiz.' : 'Kupon uygulandı: ' . money($res['amount']) . ' indirim.');
    }

    public function review(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $this->app->container->get('catalog')->find($id);
        if (!$p || !$p['active']) {
            return $this->redirect('/', 'Ürün bulunamadı.', 'error');
        }
        $back = \Sp\Modules\Catalog\Catalog::productUrl($p) . '#t-reviews';
        if ($r->str('website') !== '') {   // bot tuzağı
            return $this->redirectTo($back);
        }
        $err = $this->app->container->get('reviews')->add($id, $this->app->container->get('customers')->current(), $r->post, (string) ($r->server['REMOTE_ADDR'] ?? ''));
        $this->app->session()->flash($err ?? 'Teşekkürler! Yorumunuz kontrol edildikten sonra yayınlanacak.', $err ? 'error' : 'success');
        return $this->redirectTo($back);
    }

    public function alert(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $this->app->container->get('catalog')->find($id);
        if (!$p) {
            return $this->redirect('/', 'Ürün bulunamadı.', 'error');
        }
        $type = $r->str('type') === 'price' ? 'price' : 'stock';
        $err = $r->str('website') !== '' ? null : $this->app->container->get('alerts')->subscribe($id, $r->str('email'), $type);
        $msg = $err ?? ($type === 'stock' ? 'Ürün stoğa girince size e-posta göndereceğiz.' : 'Fiyatı düşünce size e-posta göndereceğiz.');
        if ($r->wantsJson()) {
            return Response::json(['ok' => $err === null, 'message' => $msg], $err ? 422 : 200);
        }
        $this->app->session()->flash($msg, $err ? 'error' : 'success');
        return $this->redirectTo(\Sp\Modules\Catalog\Catalog::productUrl($p));
    }

    public function unsubscribe(Request $r): Response
    {
        $this->app->container->get('alerts')->unsubscribe((string) $r->param('token'));
        return $this->redirect('/', 'Alarm iptal edildi.');
    }

    private function redirectTo(string $absolute): Response
    {
        return new Response('', 302, ['Location' => $absolute]);
    }
}
