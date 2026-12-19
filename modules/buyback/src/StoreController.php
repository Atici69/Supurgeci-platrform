<?php
declare(strict_types=1);

namespace Sp\Modules\Buyback;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController as BaseStore;

final class StoreController extends BaseStore
{
    private function bb(): Buyback
    {
        return $this->app->container->get('buyback');
    }

    public function form(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $bb = $this->bb();
        return $this->view('buyback', ['title' => 'Robotunu sat', 'canonical' => url('/robotunu-sat'),
            'description' => 'İkinci el robot süpürgenizi Süpürgeci\'ye satın. Markanızı, modelinizi ve durumunu seçin, tahmini teklif aralığını hemen görün.',
            'catalog' => $bb->catalog(), 'policy' => $bb->policy(), 'limits' => $bb->limits(), 'customer' => $this->app->container->get('customers')->current()]);
    }

    public function submit(Request $r): Response
    {
        if (trim($r->str('website')) !== '') {          // bot tuzağı
            return $this->redirect('/robotunu-sat', 'Talebiniz alındı.');
        }
        $res = $this->bb()->submit($r->post, $this->app->container->get('customers')->current(), $r->ip(), $r->files);
        if ($res['error'] !== null) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect('/robotunu-sat', $res['error'], 'error');
        }
        return $this->redirect('/robotunu-sat/talep/' . $res['token'], 'Talebiniz alındı. Size en kısa sürede dönüş yapacağız.');
    }

    public function request(Request $r): Response
    {
        $req = $this->find((string) $r->param('token'));
        return $this->view('buyback-request', ['title' => 'Robot alım talebiniz', 'canonical' => url('/robotunu-sat'), 'noindex' => true, 'r' => $req,
            'policy' => $this->bb()->policy(), 'files' => $this->bb()->files((int) $req['id'])]);
    }

    /** Müşteri verilen teklifi kabul eder ya da vazgeçer. Kabul, robotu göndermeyi kabul etmek demektir; net fiyat inceleme sonrası verilir. */
    public function answer(Request $r): Response
    {
        $req = $this->find((string) $r->param('token'));
        $msg = $this->bb()->customerAnswer((int) $req['id'], $r->str('answer') === 'accept');
        return $this->redirect('/robotunu-sat/talep/' . $req['token'], $msg ?? 'Cevabınız kaydedildi.', $msg ? 'error' : 'success');
    }

    private function find(string $token): array
    {
        $req = strlen($token) === 32 && ctype_xdigit($token) ? $this->app->db()->first('SELECT * FROM bb_requests WHERE token = ?', [$token]) : null;
        if (!$req) {
            throw new HttpException(404);
        }
        return $req;
    }
}
