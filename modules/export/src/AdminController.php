<?php
declare(strict_types=1);

namespace Sp\Modules\Export;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    private function ex(): Export
    {
        return $this->app->container->get('export');
    }

    public function index(Request $r): Response
    {
        $db = $this->app->db();
        return $this->page('export::admin/index', 'Mikro ihracat', [
            'zones' => $this->ex()->zones(false), 'rates' => $this->ex()->rates(), 'edit' => $r->int('bolge') ? $db->first('SELECT * FROM export_zones WHERE id = ?', [$r->int('bolge')]) : null,
            'stats' => [
                'active' => (int) $db->value('SELECT COUNT(*) FROM products WHERE active = 1'),
                'ready' => (int) $db->value("SELECT COUNT(*) FROM products p JOIN product_export e ON e.product_id = p.id WHERE p.active = 1 AND e.exportable = 1 AND e.hs_code != '' AND (e.net_weight > 0 OR p.weight > 0)"),
                'english' => (int) $db->value("SELECT COUNT(*) FROM product_export WHERE name_en != ''"),
                'battery' => (int) $db->value("SELECT COUNT(*) FROM product_export WHERE battery != 'none'"),
            ],
        ]);
    }

    public function settings(Request $r): Response
    {
        $s = $this->app->settings();
        $s->set('export.enabled', $r->input('enabled') ? '1' : '0');
        $s->set('export.ioss', mb_substr(strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]/', '', $r->str('ioss')))), 0, 20));
        $s->set('export.markup_percent', (string) (float) str_replace(',', '.', $r->str('markup_percent')));
        $s->set('export.currency', in_array($r->str('currency'), ['EUR', 'USD', 'GBP'], true) ? $r->str('currency') : 'EUR');
        $s->set('export.block_battery_alone', $r->input('block_battery_alone') ? '1' : '0');
        return $this->redirect('/yonetim/ihracat', 'Mikro ihracat ayarları kaydedildi.');
    }

    public function saveZone(Request $r): Response
    {
        $rates = [];
        foreach (preg_split('/\R/', $r->str('rates')) ?: [] as $line) {
            if (preg_match('/^\s*([\d.,]+)\s*(?:kg)?\s*[;:=\t ]\s*([\d.,]+)/i', $line, $m)) {
                $rates[] = ['max_kg' => (float) str_replace(',', '.', $m[1]), 'price' => (float) str_replace(',', '.', $m[2])];
            }
        }
        usort($rates, fn($a, $b) => $a['max_kg'] <=> $b['max_kg']);
        $countries = implode(',', array_values(array_unique(array_filter(array_map(fn($c) => strtoupper(trim($c)), preg_split('/[\s,;]+/', $r->str('countries')) ?: []),
            fn($c) => (bool) preg_match('/^([A-Z]{2}|\*)$/', $c)))));
        if ($countries === '' || !$rates) {
            return $this->redirect('/yonetim/ihracat', 'Bölge için en az bir ülke kodu ve bir fiyat kademesi girin.', 'error');
        }
        $db = $this->app->db();
        $row = ['name' => mb_substr(trim($r->str('name')) ?: 'Bölge', 0, 120), 'countries' => $countries, 'currency' => in_array($r->str('currency'), ['EUR', 'USD', 'GBP', 'TRY'], true) ? $r->str('currency') : 'EUR',
            'rates' => json_encode($rates), 'carrier' => mb_substr(trim($r->str('carrier')), 0, 40), 'days_min' => max(0, $r->int('days_min')), 'days_max' => max(0, $r->int('days_max')),
            'active' => $r->input('active') ? 1 : 0, 'sort' => $r->int('sort'), 'updated_at' => $db->now()];
        if ($r->int('id')) {
            $db->update('export_zones', $row, ['id' => $r->int('id')]);
        } else {
            $db->insert('export_zones', $row + ['created_at' => $db->now()]);
        }
        return $this->redirect('/yonetim/ihracat', 'Kargo bölgesi kaydedildi.');
    }

    public function deleteZone(Request $r): Response
    {
        $this->app->db()->delete('export_zones', ['id' => (int) $r->param('id')]);
        return $this->redirect('/yonetim/ihracat', 'Bölge silindi.');
    }

    /** ETGB için gümrük bilgisi (CSV) */
    public function customs(Request $r): Response
    {
        $o = $this->app->container->get('orders')->find((int) $r->param('id'));
        if (!$o) {
            return $this->redirect('/yonetim/siparisler', 'Sipariş bulunamadı.', 'error');
        }
        $ship = json_decode((string) $o['shipping_address'], true) ?: [];
        $n = fn(float $v, int $d = 2) => number_format($v, $d, ',', '');
        $out = "\xEF\xBB\xBF" . implode(';', ['Sipariş', 'Alıcı', 'Ülke', 'Ürün', 'Ürün (EN)', 'Stok kodu', 'GTİP', 'Menşe', 'Adet', 'Net kg', 'Brüt kg', 'Tutar', 'Döviz', 'Pil', 'Eksik bilgi']) . "\r\n";
        foreach ($this->ex()->customsLines((int) $o['id']) as $l) {
            $cells = [$o['number'], $ship['full_name'] ?? $o['customer_name'], $ship['country'] ?? '', $l['name'], $l['name_en'], $l['sku'], $l['hs_code'], $l['origin'],
                $l['qty'], $n($l['net_kg'], 3), $n($l['gross_kg'], 3), $n($l['value']), $o['currency'], Export::BATTERY[$l['battery']] ?? $l['battery'], $l['missing'] ? 'Evet' : ''];
            $out .= implode(';', array_map(fn($c) => '"' . str_replace('"', '""', (string) preg_replace('/^([=+\-@])/', "'$1", (string) $c)) . '"', $cells)) . "\r\n";
        }
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="gumruk-' . $o['number'] . '.csv"']);
    }

    /** İhracat bilgisi eksik ürünler */
    public function missing(Request $r): Response
    {
        $rows = $this->app->db()->all("SELECT p.id, p.name, p.sku, p.weight, e.hs_code, e.net_weight, e.name_en FROM products p LEFT JOIN product_export e ON e.product_id = p.id
            WHERE p.active = 1 AND (e.id IS NULL OR e.hs_code = '' OR (e.net_weight = 0 AND p.weight = 0) OR e.name_en = '') ORDER BY p.sold_count DESC, p.id DESC LIMIT 300");
        return $this->page('export::admin/missing', 'İhracat bilgisi eksik ürünler', ['rows' => $rows]);
    }
}
