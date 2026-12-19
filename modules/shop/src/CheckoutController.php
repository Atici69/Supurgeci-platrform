<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController;

/** Ödeme adımı, sipariş sayfası ve ödeme sağlayıcısı dönüşleri. */
final class CheckoutController extends StoreController
{
    private function cart(): Cart { return $this->app->container->get('cart'); }
    private function orders(): Orders { return $this->app->container->get('orders'); }
    private function payments(): Payments { return $this->app->container->get('payments'); }

    public function form(Request $r): Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        $items = $this->cart()->items();
        if (!$items) {
            return $this->redirect('/sepet', 'Sepetiniz boş.', 'error');
        }
        $customers = $this->app->container->get('customers');
        $customer = $customers->current();
        $gateways = $this->payments()->enabled();
        $selected = $this->app->session()->old('payment') ?: (string) array_key_first($gateways);
        return $this->view('checkout', [
            'items' => $items, 'totals' => $this->cart()->totals($items, $selected ?: null, $customer), 'gateways' => $gateways, 'selected' => $selected,
            'customer' => $customer, 'addresses' => $customer ? $customers->addresses((int) $customer['id']) : [], 'cities' => Address::CITIES,
            'feeTable' => array_map(fn($g) => $g->fee($this->app, 1000.0) !== 0.0 ? $g->fee($this->app, 1000.0) : 0.0, $gateways),
            'title' => 'Ödeme', 'canonical' => url('/odeme'), 'noindex' => true,
        ]);
    }

    public function place(Request $r): Response
    {
        $customers = $this->app->container->get('customers');
        $customer = $customers->current();
        $session = $this->app->session();
        $email = mb_strtolower(trim($customer['email'] ?? $r->str('email')));
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Geçerli bir e-posta adresi yazın.';
        }
        // kayıtlı adres seçildiyse onu kullan
        $shipInput = (array) $r->input('ship', []);
        if ($customer && $r->int('address_id')) {
            $saved = $this->app->db()->first('SELECT * FROM customer_addresses WHERE id = ? AND customer_id = ?', [$r->int('address_id'), $customer['id']]);
            if ($saved) {
                $shipInput = $saved;
            }
        }
        $ship = Address::clean($shipInput);
        $errors = array_merge($errors, Address::errors($ship));
        $bill = $r->input('bill_same', '1') ? $ship : Address::clean((array) $r->input('bill', []));
        if (!$r->input('bill_same', '1')) {
            $errors = array_merge($errors, array_map(fn($e) => 'Fatura adresi: ' . $e, Address::errors($bill)));
        }
        if (!$r->input('accept_terms')) {
            $errors[] = 'Ön bilgilendirme formunu ve mesafeli satış sözleşmesini onaylamanız gerekiyor.';
        }
        if ($customer && $r->input('use_points') !== null) {
            $this->cart()->set('points_to_use', max(0, $r->int('use_points')));
        }
        if ($errors) {
            $session->keepOld(array_filter($r->post, fn($k) => !in_array($k, ['_csrf'], true), ARRAY_FILTER_USE_KEY));
            return $this->redirect('/odeme', implode(' ', array_unique($errors)), 'error');
        }
        if ($customer && $r->input('save_address') && !$r->int('address_id')) {
            $customers->saveAddress((int) $customer['id'], $ship + ['title' => 'Teslimat adresi']);
        }
        $order = $this->orders()->createFromCart($this->cart(), [
            'email' => $email, 'shipping' => $ship, 'billing' => $bill, 'note' => $r->str('note'), 'payment' => $r->str('payment'),
            'ip' => $r->ip(), 'user_agent' => $r->header('User-Agent'),
        ], $customer);
        if (is_string($order)) {
            return $this->redirect('/odeme', $order, 'error');
        }
        $session->clearOld();
        $session->set('shop.last_order', $order['track_token']);
        if ($r->input('consent_email') || $r->input('consent_sms')) {
            $this->app->events()->dispatch('consent.given', ['email' => (string) $order['email'], 'phone' => (string) ($ship['phone'] ?? ''), 'email_ok' => (bool) $r->input('consent_email'),
                'sms_ok' => (bool) $r->input('consent_sms'), 'source' => 'siparis', 'ip' => $r->ip()]);
        }
        $g = $this->payments()->get($order['payment_method']);
        return Response::redirect(url('/siparis/' . $order['track_token'] . ($g && $g->online() ? '/ode' : '?yeni=1')));
    }

    /** Kartlı ödeme sayfası (ilk deneme ve tekrar deneme). */
    public function pay(Request $r): Response
    {
        $o = $this->orders()->findByToken($r->param('token'));
        if (!$o) {
            throw new HttpException(404);
        }
        $back = '/siparis/' . $o['track_token'];
        if ($o['payment_status'] === 'paid' || $o['status'] !== 'pending') {
            return Response::redirect(url($back));
        }
        $g = $this->payments()->get($o['payment_method']);
        if (!$g || !$g->online() || !$g->enabled($this->app)) {
            return Response::redirect(url($back));
        }
        $start = $g->start($this->app, $o, $r);
        return match ($start->type) {
            'redirect' => Response::redirect($start->value),
            'embed' => $this->view('payment', ['o' => $o, 'gateway' => $g, 'embed' => $start->value, 'title' => 'Ödeme', 'canonical' => url($back), 'noindex' => true]),
            default => $this->redirect($back, $start->error ?: 'Ödeme başlatılamadı, lütfen tekrar deneyin.', 'error'),
        };
    }

    public function show(Request $r): Response
    {
        $o = $this->orders()->findByToken($r->param('token'));
        if (!$o) {
            throw new HttpException(404);
        }
        $g = $this->payments()->get($o['payment_method']);
        $exchangeDays = (int) setting('store.exchange_days', '14');
        $returnable = in_array($o['status'], ['delivered', 'completed', 'shipped'], true)
            && (!$o['delivered_at'] || strtotime((string) $o['delivered_at']) > time() - $exchangeDays * 86400);
        return $this->view('order', [
            'o' => $o, 'gateway' => $g, 'isNew' => $r->str('yeni') === '1', 'payResult' => $r->str('odeme'),
            'canRetry' => $g && $g->online() && $o['status'] === 'pending' && $o['payment_status'] !== 'paid',
            'returnable' => $returnable,
            'returns' => $this->app->db()->all('SELECT * FROM return_requests WHERE order_id = ? ORDER BY id', [$o['id']]),
            'title' => 'Sipariş ' . $o['number'], 'canonical' => url('/siparis/' . $o['track_token']), 'noindex' => true,
        ]);
    }

    /**
     * Müşterinin ödeme sayfasından dönüşü. Oturum açılmaz (nosession): sonuç sipariş sayfasına adresle taşınır.
     */
    public function paymentReturn(Request $r): Response
    {
        $g = $this->payments()->get($r->param('code'));
        if (!$g) {
            throw new HttpException(404);
        }
        $res = $g->handleReturn($this->app, $r);
        $o = $res->orderNumber !== '' ? $this->orders()->applyPayment($res) : null;
        if (!$o) {
            return Response::redirect(url('/siparis-takip?odeme=bilinmiyor'));
        }
        $q = $o['payment_status'] === 'paid' ? 'yeni=1&odeme=ok' : 'odeme=hata';
        return Response::redirect(url('/siparis/' . $o['track_token'] . '?' . $q));
    }

    /** Sağlayıcının sunucudan sunucuya bildirimi (CSRF dışı; imza sağlayıcı modülünde doğrulanır). */
    public function paymentNotify(Request $r): Response
    {
        $g = $this->payments()->get($r->param('code'));
        if (!$g) {
            throw new HttpException(404);
        }
        $res = $g->handleNotify($this->app, $r);
        if ($res->orderNumber !== '') {
            $this->orders()->applyPayment($res);
        }
        return (new Response($res->responseBody, 200))->withHeader('Content-Type', 'text/plain; charset=utf-8');
    }

    public function trackForm(Request $r): Response
    {
        return $this->maintenance() ?? $this->view('track', ['title' => 'Sipariş takibi', 'canonical' => url('/siparis-takip'), 'payUnknown' => $r->str('odeme') === 'bilinmiyor']);
    }

    public function track(Request $r): Response
    {
        $o = $this->orders()->findByNumber($r->str('number'));
        if (!$o || !hash_equals(mb_strtolower($o['email']), mb_strtolower(trim($r->str('email'))))) {
            $this->app->session()->keepOld(['number' => $r->str('number'), 'email' => $r->str('email')]);
            return $this->redirect('/siparis-takip', 'Bu sipariş numarası ve e-posta ile bir sipariş bulamadık.', 'error');
        }
        return Response::redirect(url('/siparis/' . $o['track_token']));
    }

    /** İade / değişim talebi (sipariş sayfasından). */
    public function requestReturn(Request $r): Response
    {
        $o = $this->orders()->findByToken($r->param('token'));
        if (!$o) {
            throw new HttpException(404);
        }
        $back = '/siparis/' . $o['track_token'];
        $type = $r->str('type') === 'exchange' ? 'exchange' : 'return';
        $reason = mb_substr($r->str('reason'), 0, 60);
        $n = 0;
        $db = $this->app->db();
        foreach ((array) $r->input('items', []) as $itemId => $qty) {
            $item = $db->first('SELECT * FROM order_items WHERE id = ? AND order_id = ?', [(int) $itemId, $o['id']]);
            $qty = (int) $qty;
            if (!$item || $qty <= 0) {
                continue;
            }
            $already = (int) $db->value("SELECT COALESCE(SUM(qty), 0) FROM return_requests WHERE order_item_id = ? AND status != 'rejected'", [$item['id']]);
            $qty = min($qty, (int) $item['qty'] - $already);
            if ($qty <= 0) {
                continue;
            }
            $id = $db->insert('return_requests', ['order_id' => $o['id'], 'order_item_id' => $item['id'], 'customer_id' => (int) $o['customer_id'], 'qty' => $qty,
                'type' => $type, 'reason' => $reason, 'customer_note' => mb_substr($r->str('note'), 0, 2000), 'status' => 'requested', 'admin_note' => '',
                'created_at' => $db->now(), 'updated_at' => $db->now()]);
            $this->app->events()->dispatch('return.requested', ['id' => $id, 'order' => $o['number'], 'type' => $type]);
            $n++;
        }
        if (!$n) {
            return $this->redirect($back, 'İade veya değişim için en az bir ürün ve adet seçin.', 'error');
        }
        $this->orders()->history((int) $o['id'], $o['status'], ($type === 'exchange' ? 'Değişim' : 'İade') . " talebi alındı ($n ürün). Sebep: $reason");
        if ($admin = setting('mail.admin_to') ?: setting('site.email')) {
            $this->app->container->get('shop.mail')->send($admin, ($type === 'exchange' ? 'Değişim' : 'İade') . ' talebi: ' . $o['number'], 'admin-return', ['o' => $o, 'type' => $type, 'reason' => $reason, 'note' => $r->str('note')]);
        }
        return $this->redirect($back, ($type === 'exchange' ? 'Değişim' : 'İade') . ' talebiniz alındı. En kısa sürede size dönüş yapacağız.');
    }
}
