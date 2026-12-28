<?php
declare(strict_types=1);

namespace Sp\Modules\Analytics;

use Sp\Core\Http\HttpException;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    public const TABS = ['ozet' => 'Özet', 'kaynak' => 'Nereden geldi', 'konum' => 'İl / ilçe', 'cihaz' => 'Cihaz', 'urunler' => 'Ürünler',
        'sayfalar' => 'Sayfalar ve arama', 'ziyaretler' => 'Ziyaretler', 'yas' => 'Yaş ve cinsiyet', 'ayarlar' => 'Ayarlar'];
    /** Adres çubuğundaki süzgeç adı => sütun */
    public const FILTERS = ['kanal' => 'medium', 'kaynak' => 'source', 'kampanya' => 'campaign', 'il' => 'region', 'ilce' => 'city', 'cihaz' => 'device',
        'sistem' => 'os', 'tarayici' => 'browser', 'giris' => 'landing_path'];

    private function reports(): Reports
    {
        return $this->app->container->get('analytics.reports');
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function range(Request $r): array
    {
        $preset = $r->str('donem', 'son-7');
        [$from, $to] = match ($preset) {
            'bugun' => [date('Y-m-d'), date('Y-m-d')],
            'dun' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
            'son-30' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
            'bu-ay' => [date('Y-m-01'), date('Y-m-d')],
            'gecen-ay' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
            'son-90' => [date('Y-m-d', strtotime('-89 days')), date('Y-m-d')],
            'ozel' => [$r->str('bas'), $r->str('bit')],
            default => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
        };
        $ok = fn(string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        if (!$ok($from) || !$ok($to)) {
            [$from, $to, $preset] = [date('Y-m-d', strtotime('-6 days')), date('Y-m-d'), 'son-7'];
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return [$from, $to, $preset];
    }

    /** @return array<string, string> sütun => değer */
    private function filters(Request $r): array
    {
        $out = [];
        foreach (self::FILTERS as $q => $col) {
            $v = trim($r->str($q));
            if ($v !== '') {
                $out[$col] = mb_substr($v, 0, 190);
            }
        }
        if ($r->str('durum') === 'sepet') {
            $out['_cart'] = '1';
        } elseif ($r->str('durum') === 'siparis') {
            $out['_order'] = '1';
        } elseif ($r->str('durum') === 'birakan') {
            $out['_abandoned'] = '1';
        }
        return $out;
    }

    public function index(Request $r): Response
    {
        [$from, $to, $preset] = $this->range($r);
        $tab = isset(self::TABS[$r->str('sekme')]) ? $r->str('sekme') : 'ozet';
        $f = $this->filters($r);
        $rep = $this->reports();
        $data = ['from' => $from, 'to' => $to, 'preset' => $preset, 'tab' => $tab, 'filters' => $f, 'query' => $r->query,
            'totals' => $rep->totals($from, $to, $f), 'online' => $rep->online()];
        switch ($tab) {
            case 'ozet':
                $data['funnel'] = $rep->funnel($data['totals']);
                $data['daily'] = $rep->daily($from, $to, $f);
                $data['channels'] = $rep->breakdown('medium', $from, $to, $f, 12);
                $data['regions'] = $rep->breakdown('region', $from, $to, $f, 8);
                $data['devices'] = $rep->breakdown('device', $from, $to, $f, 5);
                $data['top'] = array_slice($rep->products($from, $to, 'views', 8), 0, 8);
                break;
            case 'kaynak':
                $data['channels'] = $rep->breakdown('medium', $from, $to, $f);
                $data['sources'] = $rep->breakdown('source', $from, $to, $f, 100);
                $data['campaigns'] = array_values(array_filter($rep->breakdown('campaign', $from, $to, $f, 100), fn($x) => $x['label'] !== ''));
                $data['referrers'] = array_values(array_filter($rep->breakdown('referrer_host', $from, $to, $f, 50), fn($x) => $x['label'] !== ''));
                break;
            case 'konum':
                $data['regions'] = $rep->breakdown('region', $from, $to, $f, 100);
                $data['cities'] = $rep->breakdown('city', $from, $to, $f, 100);
                $data['countries'] = $rep->breakdown('country', $from, $to, $f, 30);
                $data['geoRows'] = $this->app->container->get('analytics.geo')->rowCount();
                break;
            case 'cihaz':
                $data['devices'] = $rep->breakdown('device', $from, $to, $f);
                $data['oses'] = $rep->breakdown('os', $from, $to, $f);
                $data['browsers'] = $rep->breakdown('browser', $from, $to, $f);
                $data['timing'] = $rep->timing($from, $to, $f);
                break;
            case 'urunler':
                $sort = $r->str('sira', 'views');
                $all = $rep->products($from, $to, $sort, 300);
                $data['sort'] = $sort;
                $data['products'] = array_slice($all, 0, 100);
                $data['weak'] = $rep->weakProducts($rep->products($from, $to, 'views', 1000));
                $data['abandoned'] = $rep->abandoned($from, $to);
                break;
            case 'sayfalar':
                $data['landing'] = $rep->breakdown('landing_path', $from, $to, $f, 50);
                $data['exits'] = $rep->breakdown('exit_path', $from, $to, $f, 50);
                $data['pages'] = $rep->pages($from, $to);
                $data['searches'] = $rep->searches($from, $to);
                break;
            case 'ziyaretler':
                $page = max(1, $r->int('sayfa', 1));
                $data['list'] = $rep->sessions($from, $to, $f, $page);
                $data['page'] = $page;
                break;
            case 'yas':
                $ga = $this->app->container->get('analytics.ga4');
                $data['gaConfigured'] = $ga->configured();
                $data['gaEmail'] = (string) ($ga->credentials()['client_email'] ?? '');
                if ($data['gaConfigured']) {
                    try {
                        $data['demo'] = $ga->report($from, $to);
                    } catch (\Throwable $e) {
                        $data['demoError'] = $e->getMessage();
                    }
                }
                break;
            case 'ayarlar':
                $ga = $this->app->container->get('analytics.ga4');
                $data['gaEmail'] = (string) ($ga->credentials()['client_email'] ?? '');
                $data['geoRows'] = $this->app->container->get('analytics.geo')->rowCount();
                $data['canManage'] = $this->app->auth()->can('analytics.manage');
                break;
        }
        return $this->page('analytics::admin/index', 'Ziyaretçi analizi', $data);
    }

    public function session(Request $r): Response
    {
        $s = $this->reports()->session((int) $r->param('id'));
        if (!$s) {
            throw new HttpException(404);
        }
        return $this->page('analytics::admin/session', 'Ziyaret ayrıntısı', ['s' => $s]);
    }

    public function export(Request $r): Response
    {
        [$from, $to] = $this->range($r);
        $f = $this->filters($r);
        $cells = fn(array $row) => implode(';', array_map(fn($c) => '"' . str_replace('"', '""', (string) preg_replace('/^([=+\-@])/', "'$1", (string) $c)) . '"', $row)) . "\r\n";
        $out = "\xEF\xBB\xBF" . $cells(['Başlangıç', 'Süre (sn)', 'Kanal', 'Kaynak', 'Kampanya', 'Yönlendiren', 'Giriş sayfası', 'Çıkış sayfası', 'Cihaz', 'Sistem', 'Tarayıcı',
            'Ülke', 'İl', 'İlçe', 'Yeni ziyaretçi', 'Sayfa', 'Ürün görüntüleme', 'Sepete ekleme', 'Favori', 'Ödeme sayfası', 'Sipariş', 'Ödeme durumu', 'Tutar']);
        $page = 1;
        do {
            $list = $this->reports()->sessions($from, $to, $f, $page, 500);
            foreach ($list['rows'] as $s) {
                $out .= $cells([$s['started_at'], (int) $s['duration'], Classifier::mediumLabel((string) $s['medium']), $s['source'], $s['campaign'], $s['referrer_host'],
                    $s['landing_path'], $s['exit_path'], $s['device'], $s['os'], $s['browser'], $s['country'], $s['region'], $s['city'], (int) $s['is_new'] ? 'evet' : 'hayır',
                    (int) $s['pageviews'], (int) $s['product_views'], (int) $s['cart_adds'], (int) $s['favorites'], (int) $s['checkout'] ? 'evet' : 'hayır',
                    (string) ($s['order_number'] ?? ''), (string) ($s['payment_status'] ?? ''), number_format((float) $s['revenue'], 2, ',', '')]);
            }
            $page++;
        } while (count($list['rows']) === 500 && $page <= 40);
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="ziyaretler-' . $from . '-' . $to . '.csv"']);
    }

    public function saveSettings(Request $r): Response
    {
        $s = $this->app->settings();
        foreach (['analytics.enabled', 'analytics.require_consent', 'analytics.skip_admins', 'analytics.geo_auto'] as $k) {
            $s->set($k, $r->str(str_replace('.', '_', $k)) === '1' ? '1' : '0');
        }
        $s->set('analytics.retention_days', (string) max(30, min(1095, $r->int('analytics_retention_days', 395))));
        $s->set('analytics.ga4_property', (string) preg_replace('/\D/', '', $r->str('analytics_ga4_property')));
        $json = trim($r->str('analytics_ga4_credentials'));
        if ($r->str('analytics_ga4_remove') === '1') {
            $s->setSecret('analytics.ga4_credentials', '');
        } elseif ($json !== '') {
            if ($err = Ga4Demographics::validate($json)) {
                return $this->redirect('/yonetim/ziyaretci-analizi?sekme=ayarlar', $err, 'error');
            }
            $s->setSecret('analytics.ga4_credentials', $json);
        }
        $this->app->cache()->flush('analytics.ga4demo');
        return $this->redirect('/yonetim/ziyaretci-analizi?sekme=ayarlar', 'Ayarlar kaydedildi.');
    }

    public function geoRefresh(Request $r): Response
    {
        $this->app->queue()->push('analytics.geo_refresh', []);
        return $this->redirect('/yonetim/ziyaretci-analizi?sekme=ayarlar', 'İl veritabanı indirme işi sıraya alındı. Zamanlanmış görev (cron) birkaç dakika içinde indirip yükler.');
    }

    public function refreshDemographics(Request $r): Response
    {
        [$from, $to, $preset] = $this->range($r);
        try {
            $this->app->container->get('analytics.ga4')->report($from, $to, true);
            $msg = ['Google Analytics verisi yenilendi.', 'success'];
        } catch (\Throwable $e) {
            $msg = [$e->getMessage(), 'error'];
        }
        return $this->redirect('/yonetim/ziyaretci-analizi?sekme=yas&donem=' . rawurlencode($preset) . ($preset === 'ozel' ? '&bas=' . $from . '&bit=' . $to : ''), $msg[0], $msg[1]);
    }
}
