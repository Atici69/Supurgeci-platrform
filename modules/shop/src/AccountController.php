<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Storefront\StoreController;

/** Müşteri hesabı: giriş, kayıt, şifre yenileme, siparişler, adresler, bilgiler, favoriler, puan. */
final class AccountController extends StoreController
{
    private function customers(): Customers { return $this->app->container->get('customers'); }

    private function guard(): ?Response
    {
        if ($m = $this->maintenance()) {
            return $m;
        }
        return $this->customers()->current() ? null : $this->redirect('/hesabim/giris', 'Hesabınızı görmek için giriş yapın ya da üye olun.', 'info');
    }

    /** @param array<string, mixed> $data */
    private function accountPage(string $view, string $title, array $data = []): Response
    {
        return $this->view('account/' . $view, $data + ['title' => $title, 'canonical' => url('/hesabim'), 'noindex' => true, 'customer' => $this->customers()->current()]);
    }

    private function safeNext(Request $r): string
    {
        $next = $r->str('next');
        return preg_match('~^/(?!/)[a-z0-9\-/]*$~i', $next) ? $next : '/hesabim';
    }

    public function loginForm(Request $r): Response
    {
        if ($this->customers()->current()) {
            return Response::redirect(url('/hesabim'));
        }
        return $this->maintenance() ?? $this->accountPage('login', 'Giriş yap', ['next' => $this->safeNext($r)]);
    }

    public function login(Request $r): Response
    {
        $limit = $this->app->container->get('ratelimit')->hit('customer-login:' . $r->ip() . ':' . mb_strtolower($r->str('email')), 8, 900);
        if (!$limit[0]) {
            return $this->redirect('/hesabim/giris', 'Çok fazla deneme yapıldı. Lütfen 15 dakika sonra tekrar deneyin.', 'error');
        }
        $c = $this->customers()->attempt($r->str('email'), $r->str('password'));
        if (!$c) {
            $this->app->session()->keepOld(['email' => $r->str('email')]);
            return $this->redirect('/hesabim/giris', 'E-posta veya şifre hatalı.', 'error');
        }
        $this->customers()->login($c);
        return Response::redirect(url($this->safeNext($r)));
    }

    public function registerForm(Request $r): Response
    {
        return $this->maintenance() ?? $this->accountPage('register', 'Üye ol');
    }

    public function register(Request $r): Response
    {
        if ($r->str('password') !== $r->str('password_confirm')) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect('/hesabim/kayit', 'Şifreler aynı değil.', 'error');
        }
        if (!$r->input('accept_kvkk')) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect('/hesabim/kayit', 'Üyelik için aydınlatma metnini okuduğunuzu onaylayın.', 'error');
        }
        $id = $this->customers()->register($r->post);
        if (is_string($id)) {
            $this->app->session()->keepOld($r->post);
            return $this->redirect('/hesabim/kayit', $id, 'error');
        }
        $c = $this->customers()->find($id);
        $this->customers()->login($c);
        $this->app->container->get('shop.mail')->send($c['email'], 'Hoş geldiniz', 'welcome', ['c' => $c]);
        $this->app->session()->clearOld();
        if ($r->input('consent_email') || $r->input('consent_sms')) {
            $this->app->events()->dispatch('consent.given', ['email' => mb_strtolower($r->str('email')), 'phone' => $r->str('phone'), 'email_ok' => (bool) $r->input('consent_email'),
                'sms_ok' => (bool) $r->input('consent_sms'), 'source' => 'uyelik', 'ip' => $r->ip()]);
        }
        return $this->redirect('/hesabim', 'Üyeliğiniz oluşturuldu, hoş geldiniz.');
    }

    public function logout(Request $r): Response
    {
        $this->customers()->logout();
        return $this->redirect('/', 'Çıkış yaptınız.');
    }

    public function forgotForm(Request $r): Response
    {
        return $this->maintenance() ?? $this->accountPage('forgot', 'Şifremi unuttum');
    }

    public function forgot(Request $r): Response
    {
        $limit = $this->app->container->get('ratelimit')->hit('customer-reset:' . $r->ip(), 5, 3600);
        if ($limit[0]) {
            $this->customers()->sendReset($r->str('email'));
        }
        return $this->redirect('/hesabim/giris', 'Bu e-posta ile kayıtlı bir hesap varsa şifre yenileme bağlantısı gönderdik. Gelen kutunuzu (ve istenmeyen klasörünü) kontrol edin.');
    }

    public function resetForm(Request $r): Response
    {
        $c = $this->customers()->findByResetToken($r->param('token'));
        if (!$c) {
            return $this->redirect('/hesabim/sifremi-unuttum', 'Bağlantının süresi dolmuş veya geçersiz. Yeni bağlantı isteyin.', 'error');
        }
        return $this->accountPage('reset', 'Yeni şifre', ['token' => $r->param('token')]);
    }

    public function reset(Request $r): Response
    {
        $c = $this->customers()->findByResetToken($r->param('token'));
        if (!$c) {
            return $this->redirect('/hesabim/sifremi-unuttum', 'Bağlantının süresi dolmuş veya geçersiz.', 'error');
        }
        if (mb_strlen($r->str('password')) < 8 || $r->str('password') !== $r->str('password_confirm')) {
            return $this->redirect('/hesabim/sifre-yenile/' . $r->param('token'), 'Şifre en az 8 karakter olmalı ve iki alan aynı olmalı.', 'error');
        }
        $this->customers()->setPassword((int) $c['id'], $r->str('password'));
        $this->customers()->login($this->customers()->find((int) $c['id']));
        return $this->redirect('/hesabim', 'Şifreniz değiştirildi.');
    }

    public function dashboard(Request $r): Response
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $c = $this->customers()->current();
        $orders = $this->app->db()->all('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 50', [$c['id']]);
        $points = $this->app->db()->all('SELECT * FROM customer_points WHERE customer_id = ? ORDER BY id DESC LIMIT 20', [$c['id']]);
        return $this->accountPage('dashboard', 'Hesabım', ['orders' => $orders, 'points' => $points]);
    }

    public function addresses(Request $r): Response
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $c = $this->customers()->current();
        $edit = $r->int('duzenle') ? $this->app->db()->first('SELECT * FROM customer_addresses WHERE id = ? AND customer_id = ?', [$r->int('duzenle'), $c['id']]) : null;
        return $this->accountPage('addresses', 'Adreslerim', ['addresses' => $this->customers()->addresses((int) $c['id']), 'edit' => $edit, 'cities' => Address::CITIES]);
    }

    public function saveAddress(Request $r): Response
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $a = Address::clean((array) $r->input('a', []));
        if ($errors = Address::errors($a)) {
            return $this->redirect('/hesabim/adresler' . ($r->int('id') ? '?duzenle=' . $r->int('id') : ''), implode(' ', $errors), 'error');
        }
        $this->customers()->saveAddress($this->customers()->id(), $a + ['title' => (string) (($r->input('a')['title'] ?? '')), 'is_default' => $r->input('is_default')], $r->int('id'));
        return $this->redirect('/hesabim/adresler', 'Adres kaydedildi.');
    }

    public function deleteAddress(Request $r): Response
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $this->app->db()->delete('customer_addresses', ['id' => (int) $r->param('id'), 'customer_id' => $this->customers()->id()]);
        return $this->redirect('/hesabim/adresler', 'Adres silindi.');
    }

    public function profile(Request $r): Response
    {
        return $this->guard() ?? $this->accountPage('profile', 'Bilgilerim');
    }

    public function saveProfile(Request $r): Response
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $c = $this->customers()->current();
        $db = $this->app->db();
        if ($r->str('new_password') !== '') {
            if (!password_verify($r->str('current_password'), (string) $c['password_hash'])) {
                return $this->redirect('/hesabim/bilgiler', 'Mevcut şifreniz hatalı.', 'error');
            }
            if (mb_strlen($r->str('new_password')) < 8) {
                return $this->redirect('/hesabim/bilgiler', 'Yeni şifre en az 8 karakter olmalı.', 'error');
            }
            $this->customers()->setPassword((int) $c['id'], $r->str('new_password'));
        }
        if (trim($r->str('first_name')) === '' || trim($r->str('last_name')) === '') {
            return $this->redirect('/hesabim/bilgiler', 'Ad ve soyad gerekli.', 'error');
        }
        $db->update('customers', ['first_name' => mb_substr(trim($r->str('first_name')), 0, 80), 'last_name' => mb_substr(trim($r->str('last_name')), 0, 80),
            'phone' => mb_substr(preg_replace('/[^\d+ ]/', '', $r->str('phone')), 0, 30), 'marketing_consent' => ($r->input('consent_email') || $r->input('consent_sms')) ? 1 : 0,
            'updated_at' => $db->now()], ['id' => $c['id']]);
        $this->app->events()->dispatch('customer.profile_saved', ['customer_id' => (int) $c['id'], 'input' => $r->post]);
        $this->app->events()->dispatch('consent.set', ['email' => (string) $c['email'], 'phone' => $r->str('phone'), 'email_on' => (bool) $r->input('consent_email'),
            'sms_on' => (bool) $r->input('consent_sms'), 'source' => 'hesap', 'ip' => $r->ip()]);
        return $this->redirect('/hesabim/bilgiler', 'Bilgileriniz kaydedildi.');
    }

    public function favorites(Request $r): Response
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $ids = array_map('intval', array_column($this->app->db()->all('SELECT product_id FROM favorites WHERE customer_id = ? ORDER BY id DESC', [$this->customers()->id()]), 'product_id'));
        $rows = $ids ? $this->catalog()->query(['ids' => $ids], 1, 100)['rows'] : [];
        return $this->view('account/favorites', ['rows' => $rows, 'title' => 'Favorilerim', 'canonical' => url('/favoriler'), 'noindex' => true, 'customer' => $this->customers()->current()]);
    }

    public function toggleFavorite(Request $r): Response
    {
        $c = $this->customers()->current();
        if (!$c) {
            $this->app->events()->dispatch('favorite.login_required', ['product_id' => (int) $r->param('id')]);
            return $r->wantsJson() ? Response::json(['login' => url('/hesabim/giris')], 401) : $this->redirect('/hesabim/giris', 'Favorilere eklemek için giriş yapın.', 'error');
        }
        $on = $this->customers()->toggleFavorite((int) $c['id'], (int) $r->param('id'));
        return $r->wantsJson() ? Response::json(['favorite' => $on]) : $this->back($r, '/favoriler');
    }
}
