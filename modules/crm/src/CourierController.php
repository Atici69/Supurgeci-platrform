<?php
declare(strict_types=1);

namespace Sp\Modules\Crm;

use Sp\Core\Http\Controller;
use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Kuryenin telefondan açtığı panel. Giriş yerine kuryeye özel gizli bağlantı kullanılır. */
final class CourierController extends Controller
{
    private function courier(Request $r): array
    {
        $token = (string) $r->param('token');
        $c = strlen($token) >= 40 ? $this->app->db()->first('SELECT * FROM couriers WHERE token = ? AND active = 1', [$token]) : null;
        if (!$c) {
            throw new HttpException(404);
        }
        return $c;
    }

    public function panel(Request $r): Response
    {
        $c = $this->courier($r);
        $orders = $this->app->container->get('crm')->courierOrders((int) $c['id']);
        foreach ($orders as &$o) {
            $o['address'] = (array) json_decode((string) $o['shipping_address'], true);
        }
        $html = $this->app->view()->render('crm::courier', ['c' => $c, 'orders' => $orders, 'flash' => $this->app->session()->takeFlash()]);
        return Response::html($html);
    }

    public function update(Request $r): Response
    {
        $c = $this->courier($r);
        $err = $this->app->container->get('crm')->courierUpdate($c, (int) $r->param('order'), $r->str('status'));
        $this->app->session()->flash($err ?? 'Kaydedildi.', $err ? 'error' : 'success');
        return Response::redirect(url('/kurye/' . $c['token']));
    }
}
