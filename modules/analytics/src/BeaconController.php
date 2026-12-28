<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/**
 * Tarayıcı betiğinden gelen iki işaret:
 *  - basla:   ziyaretçi çerezleri o sayfada kabul etti; açılış sayfasını, yönlendiren siteyi ve UTM'leri kaydet.
 *  - ayrildi: sayfadan ayrılıyor; kalma süresi ve çıkış sayfası güncellensin.
 * İkisi de yalnızca sp_v çerezi olan, aynı siteden gelen isteklerde iş yapar ve her zaman 204 döner.
 */
final class BeaconController extends Controller
{
    private function tracker(): Tracker
    {
        return $this->app->container->get('analytics');
    }

    private function sameSite(Request $r): bool
    {
        $own = strtolower((string) parse_url((string) $this->app->config->get('app.url'), PHP_URL_HOST));
        $own = (string) preg_replace('/^www\./', '', $own);
        foreach (['Origin', 'Referer'] as $h) {
            $v = $r->header($h);
            if ($v !== '') {
                $host = (string) preg_replace('/^www\./', '', strtolower((string) parse_url($v, PHP_URL_HOST)));
                return $own === '' || $host === $own;
            }
        }
        return false;
    }

    /** @return array<string, mixed> */
    private function payload(Request $r): array
    {
        $j = json_decode($r->body, true);
        return is_array($j) ? $j : $r->post;
    }

    public function start(Request $r): Response
    {
        $t = $this->tracker();
        if ($this->sameSite($r) && $t->active()) {
            $d = $this->payload($r);
            $url = mb_substr((string) ($d['url'] ?? ''), 0, 1000);
            $ref = mb_substr((string) ($d['ref'] ?? ''), 0, 1000);
            $path = $url !== '' ? (string) (parse_url($url, PHP_URL_PATH) ?: '/') : '/';
            $sid = $t->session(['url' => $url, 'ref' => $ref, 'path' => $path]);
            if ($sid !== null) {
                $pid = (int) ($d['product'] ?? 0);
                if ($pid > 0 && $this->app->db()->value('SELECT id FROM products WHERE id = ?', [$pid])) {
                    $t->eventFor($sid, 'view_item', ['path' => $path, 'product_id' => $pid]);
                }
                if ($path === '/ara') {
                    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                    $t->eventFor($sid, 'search', ['path' => $path, 'meta' => mb_substr(trim((string) ($q['q'] ?? '')), 0, 100)]);
                }
                $t->eventFor($sid, 'page_view', ['path' => $path]);
            }
        }
        return new Response('', 204, ['Cache-Control' => 'no-store']);
    }

    public function leave(Request $r): Response
    {
        $t = $this->tracker();
        if ($this->sameSite($r) && $t->active()) {
            $d = $this->payload($r);
            $t->leave((string) (parse_url((string) ($d['url'] ?? ''), PHP_URL_PATH) ?: '/'));
        }
        return new Response('', 204, ['Cache-Control' => 'no-store']);
    }
}
