<?php
declare(strict_types=1);

namespace Sp\Modules\Profit;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    /** @return array{0: string, 1: string, 2: string} başlangıç, bitiş, gruplama */
    private function range(Request $r): array
    {
        $preset = $r->str('donem', 'bu-ay');
        [$from, $to] = match ($preset) {
            'bugun' => [date('Y-m-d'), date('Y-m-d')],
            'son-7' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
            'son-30' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
            'gecen-ay' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
            'bu-yil' => [date('Y-01-01'), date('Y-m-d')],
            'ozel' => [$r->str('bas'), $r->str('bit')],
            default => [date('Y-m-01'), date('Y-m-d')],
        };
        $ok = fn(string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        if (!$ok($from) || !$ok($to)) {
            [$from, $to] = [date('Y-m-01'), date('Y-m-d')];
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $days = (strtotime($to) - strtotime($from)) / 86400;
        return [$from, $to, $r->str('grup') === 'ay' || $days > 92 ? 'month' : 'day'];
    }

    public function index(Request $r): Response
    {
        [$from, $to, $group] = $this->range($r);
        $report = $this->app->container->get('profit')->report($from, $to, $group);
        $tab = in_array($r->str('gore'), ['product', 'brand', 'category', 'order'], true) ? $r->str('gore') : 'product';
        return $this->page('profit::admin/index', 'Kâr-zarar', ['r' => $report, 'from' => $from, 'to' => $to, 'group' => $group, 'tab' => $tab,
            'preset' => $r->str('donem', 'bu-ay'), 'query' => $r->query]);
    }

    public function export(Request $r): Response
    {
        [$from, $to] = $this->range($r);
        $rows = $this->app->container->get('profit')->orders($from, $to);
        $n = fn(float $v) => number_format($v, 2, ',', '');
        $out = "\xEF\xBB\xBF" . implode(';', ['Sipariş', 'Tarih', 'Müşteri', 'Ödeme', 'Tahsilat', 'KDV', 'Net satış', 'Maliyet', 'Komisyon', 'Kargo gideri', 'Diğer', 'Net kâr', 'Marj %', 'Maliyetsiz ürün']) . "\r\n";
        foreach ($rows as $o) {
            $cells = [$o['number'], $o['date'], $o['customer'], $o['method'], $n($o['gross']), $n($o['vat']), $n($o['net']), $n($o['cost']), $n($o['commission']),
                $n($o['shipping_cost']), $n($o['other']), $n($o['profit']), number_format($o['margin'], 1, ',', ''), $o['missing_cost']];
            $out .= implode(';', array_map(fn($c) => '"' . str_replace('"', '""', (string) preg_replace('/^([=+\-@])/', "'$1", (string) $c)) . '"', $cells)) . "\r\n";
        }
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="kar-zarar-' . $from . '-' . $to . '.csv"']);
    }
}
