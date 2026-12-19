<?php
declare(strict_types=1);

namespace Sp\Modules\Growth;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;
use Sp\Modules\Storefront\StoreController as BaseStore;

final class StoreController extends BaseStore
{
    public function ask(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $this->app->db()->first('SELECT id, slug FROM products WHERE id = ?', [$id]);
        if (!$p) {
            return $this->redirect('/', 'Ürün bulunamadı.', 'error');
        }
        if (trim($r->str('website')) !== '') {   // bot tuzağı
            return $this->toProduct($p, 'Sorunuz alındı.');
        }
        $err = $this->app->container->get('growth')->ask($id, $r->str('name'), $r->str('email'), $r->str('question'),
            $this->app->container->get('customers')->current(), $r->ip());
        if ($err) {
            $this->app->session()->keepOld($r->post);
            return $this->toProduct($p, $err, 'error');
        }
        return $this->toProduct($p, 'Sorunuz alındı. Cevabı e-posta adresinize göndereceğiz.');
    }

    /** Takımın bütün parçalarını sepete ekler; indirim sepette kendiliğinden uygulanır. */
    public function addBundle(Request $r): Response
    {
        $b = $this->app->container->get('bundles')->find((int) $r->param('id'));
        if (!$b || !$b['available']) {
            return $this->redirect('/sepet', 'Bu takım şu an satışta değil.', 'error');
        }
        $cart = $this->app->container->get('cart');
        foreach ($b['items'] as $it) {
            if ($err = $cart->add((int) $it['product_id'], 0, (int) $it['qty'])) {
                return $this->redirect('/sepet', $err, 'error');
            }
        }
        return $this->redirect('/sepet', $b['name'] . ' sepete eklendi, takım indirimi uygulandı.');
    }

    public function collection(Request $r): Response
    {
        $c = $this->app->db()->first('SELECT * FROM collections WHERE slug = ? AND active = 1', [(string) $r->param('slug')]);
        if (!$c) {
            throw new \Sp\Core\Http\HttpException(404);
        }
        $ids = array_map('intval', array_column($this->app->db()->all('SELECT product_id FROM collection_products WHERE collection_id = ? ORDER BY sort, id', [$c['id']]), 'product_id'));
        return $this->listing($r, ['ids' => $ids ?: [0]], (string) $c['name'], url('/koleksiyon/' . $c['slug']), ['intro' => trim(html_entity_decode(strip_tags((string) $c['description']), ENT_QUOTES, 'UTF-8'))]);
    }

    /** Ortağın kendi sonuç sayfası (gizli bağlantı). Müşteri bilgisi göstermez. */
    public function affiliateReport(Request $r): Response
    {
        $token = (string) $r->param('token');
        $a = strlen($token) >= 32 ? $this->app->db()->first('SELECT * FROM affiliates WHERE token = ?', [$token]) : null;
        if (!$a) {
            throw new \Sp\Core\Http\HttpException(404);
        }
        $orders = $this->app->db()->all('SELECT ao.base_amount, ao.commission, ao.status, ao.created_at, o.number FROM affiliate_orders ao JOIN orders o ON o.id = ao.order_id
            WHERE ao.affiliate_id = ? ORDER BY ao.id DESC LIMIT 100', [$a['id']]);
        return $this->view('growth-affiliate', ['title' => 'Satış ortaklığı', 'canonical' => url('/'), 'noindex' => true, 'a' => $a,
            'stats' => $this->app->container->get('affiliates')->stats((int) $a['id']), 'orders' => $orders, 'link' => url('/?ref=' . $a['code'])]);
    }

    private function toProduct(array $p, string $msg, string $type = 'success'): Response
    {
        $this->app->session()->flash($msg, $type);
        return new Response('', 302, ['Location' => Catalog::productUrl($p) . '#t-questions']);
    }
}
