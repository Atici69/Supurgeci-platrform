<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

final class CustomersController extends AdminController
{
    public function index(Request $r): Response
    {
        $vars = [];
        $w = '1 = 1';
        if (($q = trim($r->str('q'))) !== '') {
            $w = '(email LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR phone LIKE ?)';
            $vars = ["%$q%", "%$q%", "%$q%", "%$q%"];
        }
        $page = $this->paginate("SELECT COUNT(*) FROM customers WHERE $w",
            "SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count,
                (SELECT COALESCE(SUM(grand_total), 0) FROM orders o WHERE o.customer_id = c.id AND o.payment_status = 'paid') AS spent
             FROM customers c WHERE $w ORDER BY c.id DESC", $vars, $r->int('sayfa', 1), 30);
        return $this->page('shop::admin/customers', 'Müşteriler', $page + ['q' => $q]);
    }

    public function show(Request $r): Response
    {
        $c = $this->app->container->get('customers')->find((int) $r->param('id'));
        if (!$c) {
            return $this->redirect('/yonetim/musteriler', 'Müşteri bulunamadı.', 'error');
        }
        $db = $this->app->db();
        return $this->page('shop::admin/customer', $c['first_name'] . ' ' . $c['last_name'], [
            'c' => $c, 'orders' => $db->all('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC', [$c['id']]),
            'addresses' => $db->all('SELECT * FROM customer_addresses WHERE customer_id = ?', [$c['id']]),
            'points' => $db->all('SELECT * FROM customer_points WHERE customer_id = ? ORDER BY id DESC LIMIT 50', [$c['id']]),
        ]);
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $db = $this->app->db();
        $db->update('customers', ['active' => $r->input('active') ? 1 : 0, 'updated_at' => $db->now()], ['id' => $id]);
        if ($delta = $r->int('points_delta')) {
            $this->app->container->get('customers')->addPoints($id, $delta, mb_substr($r->str('points_note') ?: 'Yönetim düzeltmesi', 0, 190));
        }
        Activity::log('customer.update', 'customer', $id, ['points' => $delta]);
        return $this->redirect("/yonetim/musteriler/$id", 'Müşteri güncellendi.');
    }
}
