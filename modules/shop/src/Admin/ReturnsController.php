<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

final class ReturnsController extends AdminController
{
    public const STATUSES = ['requested' => 'Talep alındı', 'approved' => 'Onaylandı, ürün bekleniyor', 'rejected' => 'Reddedildi',
        'received' => 'Ürün ulaştı', 'refunded' => 'Ücret iade edildi', 'exchanged' => 'Değişim ürünü gönderildi'];

    public function index(Request $r): Response
    {
        $s = $r->str('durum');
        $w = isset(self::STATUSES[$s]) ? 'rr.status = ?' : '1 = 1';
        $vars = isset(self::STATUSES[$s]) ? [$s] : [];
        $page = $this->paginate("SELECT COUNT(*) FROM return_requests rr WHERE $w",
            "SELECT rr.*, o.number, o.track_token, o.customer_name, o.email, oi.name AS item_name, oi.variant_label FROM return_requests rr
             JOIN orders o ON o.id = rr.order_id LEFT JOIN order_items oi ON oi.id = rr.order_item_id WHERE $w ORDER BY rr.id DESC", $vars, $r->int('sayfa', 1), 30);
        return $this->page('shop::admin/returns', 'İade ve değişim talepleri', $page + ['statuses' => self::STATUSES, 'current' => $s]);
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $db = $this->app->db();
        $rr = $db->first('SELECT rr.*, o.email, o.number, o.track_token, o.id AS oid, oi.name AS item_name FROM return_requests rr JOIN orders o ON o.id = rr.order_id
            LEFT JOIN order_items oi ON oi.id = rr.order_item_id WHERE rr.id = ?', [$id]);
        $status = $r->str('status');
        if (!$rr || !isset(self::STATUSES[$status])) {
            return $this->redirect('/yonetim/iadeler', 'Talep bulunamadı.', 'error');
        }
        $db->update('return_requests', ['status' => $status, 'admin_note' => mb_substr($r->str('admin_note'), 0, 2000), 'updated_at' => $db->now()], ['id' => $id]);
        $this->app->container->get('orders')->history((int) $rr['oid'], (string) $db->value('SELECT status FROM orders WHERE id = ?', [$rr['oid']]),
            ($rr['type'] === 'exchange' ? 'Değişim' : 'İade') . ' talebi: ' . self::STATUSES[$status] . ($r->str('admin_note') !== '' ? ' · ' . $r->str('admin_note') : ''), (bool) $r->input('notify'), $this->app->auth()->id());
        if ($r->input('notify') && $status !== $rr['status']) {
            $this->app->container->get('shop.mail')->send($rr['email'], ($rr['type'] === 'exchange' ? 'Değişim' : 'İade') . ' talebiniz: ' . self::STATUSES[$status], 'return-status',
                ['rr' => $rr, 'label' => self::STATUSES[$status], 'note' => $r->str('admin_note')]);
        }
        Activity::log('return.update', 'return', $id, ['status' => [$rr['status'], $status]]);
        $this->app->events()->dispatch('return.updated', ['id' => $id, 'from' => $rr['status'], 'to' => $status, 'request' => $rr, 'input' => $r->post]);
        return $this->redirect('/yonetim/iadeler', 'Talep güncellendi.');
    }
}
