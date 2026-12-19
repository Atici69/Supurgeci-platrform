<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;

final class AuthController extends Controller
{
    public function loginForm(Request $r): Response
    {
        if ($this->app->auth()->check()) {
            return Response::redirect(url('/yonetim'));
        }
        return $this->view('system::login', ['flash' => $this->app->session()->takeFlash(), 'back' => $r->str('donus')]);
    }

    public function login(Request $r): Response
    {
        $user = $this->app->auth()->attempt($r->str('email'), (string) ($r->post['password'] ?? ''));
        if (!$user) {
            $this->app->logger()->warning('Başarısız yönetici girişi', ['email' => $r->str('email'), 'ip' => $r->ip()], 'security');
            $this->app->session()->flash('E-posta veya şifre hatalı.', 'error');
            return Response::redirect(url('/yonetim/giris'));
        }
        Activity::log('auth.login', 'user', (int) $user['id']);
        $back = $r->str('donus');
        // Yalnızca panel içi dönüş adresine izin ver (açık yönlendirme yok)
        return Response::redirect(url(str_starts_with($back, '/yonetim') && !str_contains($back, '//') ? $back : '/yonetim'));
    }

    public function logout(Request $r): Response
    {
        Activity::log('auth.logout', 'user', $this->app->auth()->id());
        $this->app->auth()->logout();
        return Response::redirect(url('/yonetim/giris'));
    }
}
