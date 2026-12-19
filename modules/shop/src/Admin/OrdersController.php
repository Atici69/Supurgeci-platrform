<?php
declare(strict_types=1);

namespace Sp\Modules\Shop\Admin;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Shop\Orders;
use Sp\Modules\System\AdminController;

final class OrdersController extends AdminController
{
    private function orders(): Orders { return $this->app->container->get('orders'); }

    public function index(Request $r): Response
    {
        $where = ['1 = 1'];
        $vars = [];
        if (($s = $r->str('durum')) !== '' && isset(Orders::STATUSES[$s])) {
            $where[] = 'status = ?';
            $vars[] = $s;
        }
        if (($ps = $r->str('odeme')) !== '' && isset(Orders::PAYMENT_STATUSES[$ps])) {
            $where[] = 'payment_status = ?';
            $vars[] = $ps;
        }
        if (($q = trim($r->str('q'))) !== '') {
            $where[] = '(number LIKE ? OR email LIKE ? OR customer_name LIKE ? OR phone LIKE ?)';
            array_push($vars, "%$q%", "%$q%", "%$q%", "%$q%");
        }
        $w = implode(' AND ', $where);
        $page = $this->paginate("SELECT COUNT(*) FROM orders WHERE $w", "SELECT * FROM orders WHERE $w ORDER BY id DESC", $vars, $r->int('sayfa', 1), 30);
        $counts = [];
        foreach ($this->app->db()->all('SELECT status, COUNT(*) AS n FROM orders GROUP BY status') as $row) {
            $counts[$row['status']] = (int) $row['n'];
        }
        return $this->page('shop::admin/orders', 'Siparişler', $page + ['counts' => $counts, 'filters' => $r->query]);
    }

    public function show(Request $r): Response
    {
        $o = $this->orders()->find((int) $r->param('id'));
        if (!$o) {
            return $this->redirect('/yonetim/siparisler', 'Sipariş bulunamadı.', 'error');
        }
        return $this->page('shop::admin/order', 'Sipariş ' . $o['number'], [
            'o' => $o, 'returns' => $this->app->db()->all('SELECT rr.*, oi.name FROM return_requests rr LEFT JOIN order_items oi ON oi.id = rr.order_item_id WHERE rr.order_id = ? ORDER BY rr.id', [$o['id']]),
            'carriers' => (array) $this->app->events()->filter('shop.carriers', []),
            'customer' => $o['customer_id'] ? $this->app->container->get('customers')->find((int) $o['customer_id']) : null,
        ]);
    }

    public function update(Request $r): Response
    {
        $id = (int) $r->param('id');
        $o = $this->orders()->find($id);
        if (!$o) {
            return $this->redirect('/yonetim/siparisler', 'Sipariş bulunamadı.', 'error');
        }
        $status = $r->str('status', $o['status']);
        if ($status === 'shipped' && trim($r->str('tracking_number')) === '' && $o['tracking_number'] === '') {
            return $this->redirect("/yonetim/siparisler/$id", 'Kargoya verildi demeden önce kargo takip numarasını yazın.', 'error');
        }
        $error = $this->orders()->setStatus($id, $status, trim($r->str('note')), (bool) $r->input('notify'), $this->app->auth()->id(), [
            'carrier' => $r->str('carrier', $o['carrier']), 'tracking_number' => trim($r->str('tracking_number', $o['tracking_number'])),
            'admin_note' => (string) ($r->post['admin_note'] ?? $o['admin_note']),
        ]);
        Activity::log('order.update', 'order', $id, ['status' => [$o['status'], $status]]);
        return $this->redirect("/yonetim/siparisler/$id", $error ?? 'Sipariş güncellendi.', $error ? 'error' : 'success');
    }

    public function markPaid(Request $r): Response
    {
        $id = (int) $r->param('id');
        $this->orders()->markPaid($id, $this->app->auth()->id(), $r->str('ref'));
        return $this->redirect("/yonetim/siparisler/$id", 'Ödeme onaylandı, sipariş hazırlanıyor durumuna geçti.');
    }

    public function resend(Request $r): Response
    {
        $o = $this->orders()->find((int) $r->param('id'));
        if ($o) {
            $this->orders()->notifyPlaced($o);
        }
        return $this->redirect('/yonetim/siparisler/' . (int) $r->param('id'), 'Sipariş e-postası tekrar gönderildi.');
    }

    /** CSV dışa aktarım (Excel Türkçe karakterleri doğru açsın diye UTF-8 BOM ile, ; ayraçlı) */
    public function export(Request $r): Response
    {
        $rows = $this->app->db()->all('SELECT * FROM orders ORDER BY id DESC LIMIT 20000');
        $out = "\xEF\xBB\xBF" . implode(';', ['Sipariş no', 'Tarih', 'Müşteri', 'E-posta', 'Telefon', 'Durum', 'Ödeme', 'Yöntem', 'Ara toplam', 'İndirim', 'Kargo', 'Toplam', 'Kargo firması', 'Takip no']) . "\r\n";
        foreach ($rows as $o) {
            $cells = [$o['number'], $o['created_at'], $o['customer_name'], $o['email'], $o['phone'], Orders::STATUSES[$o['status']] ?? $o['status'],
                Orders::PAYMENT_STATUSES[$o['payment_status']] ?? $o['payment_status'], $o['payment_method'],
                number_format((float) $o['subtotal'], 2, ',', ''), number_format((float) $o['discount_total'], 2, ',', ''),
                number_format((float) $o['shipping_total'], 2, ',', ''), number_format((float) $o['grand_total'], 2, ',', ''), $o['carrier'], $o['tracking_number']];
            $out .= implode(';', array_map(fn($c) => '"' . str_replace('"', '""', preg_replace('/^([=+\-@])/', "'$1", (string) $c)) . '"', $cells)) . "\r\n";
        }
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="siparisler-' . date('Ymd') . '.csv"']);
    }
}
