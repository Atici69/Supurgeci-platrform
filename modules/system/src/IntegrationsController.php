<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Api\Webhooks;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;

final class IntegrationsController extends AdminController
{
    public const SCOPES = [
        'catalog:read' => 'Katalog okuma', 'catalog:write' => 'Katalog yazma (ürün, stok, fiyat)',
        'orders:read' => 'Sipariş okuma', 'orders:write' => 'Sipariş güncelleme (durum, kargo)',
        'customers:read' => 'Müşteri okuma',
    ];

    public function index(Request $r): Response
    {
        return $this->page('system::integrations', 'API ve webhook', [
            'keys' => $this->app->db()->all('SELECT * FROM api_keys ORDER BY id DESC'),
            'hooks' => $this->app->db()->all('SELECT * FROM webhooks ORDER BY id DESC'),
            'scopes' => self::SCOPES,
            'events' => Webhooks::PUBLIC_EVENTS,
            'newToken' => $this->app->session()->get('_new_token'),
            'newSecret' => $this->app->session()->get('_new_secret'),
        ] + $this->clearOnce());
    }

    public function createKey(Request $r): Response
    {
        $scopes = array_values(array_intersect(array_keys(self::SCOPES), array_keys((array) $r->input('scopes', []))));
        if (!$scopes || $r->str('name') === '') {
            return $this->redirect('/yonetim/entegrasyonlar', 'Ad ve en az bir yetki seçin.', 'error');
        }
        $k = $this->app->container->get('api.auth')->create($r->str('name'), $scopes, max(10, min(1000, $r->int('rate_limit', 120))));
        $this->app->session()->set('_new_token', $k['token']);
        Activity::log('api_key.create', 'api_key', $k['id'], ['name' => $r->str('name'), 'scopes' => $scopes]);
        return $this->redirect('/yonetim/entegrasyonlar', 'API anahtarı oluşturuldu. Anahtarı şimdi kopyalayın, bir daha gösterilmeyecek.');
    }

    public function revokeKey(Request $r): Response
    {
        $this->app->container->get('api.auth')->revoke((int) $r->param('id'));
        Activity::log('api_key.revoke', 'api_key', (int) $r->param('id'));
        return $this->redirect('/yonetim/entegrasyonlar', 'Anahtar iptal edildi.');
    }

    public function createWebhook(Request $r): Response
    {
        $url = $r->str('url');
        $events = array_values(array_intersect(Webhooks::PUBLIC_EVENTS, array_keys((array) $r->input('events', []))));
        if (!str_starts_with($url, 'https://') || !Webhooks::safeUrl($url) || !$events) {
            return $this->redirect('/yonetim/entegrasyonlar', 'Geçerli, herkese açık bir https adresi ve en az bir olay seçin.', 'error');
        }
        $secret = bin2hex(random_bytes(20));
        $id = $this->app->db()->insert('webhooks', ['url' => $url, 'events' => implode(' ', $events), 'secret' => $secret, 'active' => 1, 'created_at' => $this->app->db()->now()]);
        $this->app->session()->set('_new_secret', $secret);
        Activity::log('webhook.create', 'webhook', $id, ['url' => $url, 'events' => $events]);
        return $this->redirect('/yonetim/entegrasyonlar', 'Webhook eklendi. İmza anahtarını şimdi kopyalayın.');
    }

    public function deleteWebhook(Request $r): Response
    {
        $this->app->db()->delete('webhooks', ['id' => (int) $r->param('id')]);
        Activity::log('webhook.delete', 'webhook', (int) $r->param('id'));
        return $this->redirect('/yonetim/entegrasyonlar', 'Webhook silindi.');
    }

    /** Tek seferlik gösterilen anahtarları oturumdan siler. @return array<string, mixed> */
    private function clearOnce(): array
    {
        $this->app->session()->forget('_new_token');
        $this->app->session()->forget('_new_secret');
        return [];
    }
}
