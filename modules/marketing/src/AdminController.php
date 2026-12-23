<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    public function coupons(Request $r): Response
    {
        $db = $this->app->db();
        return $this->page('marketing::admin/coupons', 'Kuponlar', [
            'rows' => $db->all('SELECT * FROM coupons ORDER BY active DESC, id DESC LIMIT 300'),
            'edit' => $r->int('id') ? $db->first('SELECT * FROM coupons WHERE id = ?', [$r->int('id')]) : null,
            'categoryOptions' => $this->app->container->get('catalog')->categoryOptions(), 'brands' => $db->all('SELECT id, name FROM brands ORDER BY name'),
        ]);
    }

    public function saveCoupon(Request $r): Response
    {
        $db = $this->app->db();
        $id = $r->int('id');
        $code = Coupons::normalize($r->str('code'));
        if ($r->input('generate') || $code === '') {
            $code = 'SPG' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        }
        if (!preg_match('/^[A-Z0-9ÇĞİÖŞÜ_-]{3,60}$/u', $code)) {
            return $this->redirect('/yonetim/kuponlar', 'Kupon kodu 3-60 karakter, harf/rakam olmalı.', 'error');
        }
        if ($db->value('SELECT id FROM coupons WHERE code = ? AND id != ?', [$code, $id])) {
            return $this->redirect('/yonetim/kuponlar', 'Bu kod başka bir kuponda kullanılıyor.', 'error');
        }
        $dt = fn(string $k) => ($v = trim($r->str($k))) !== '' && strtotime($v) ? date('Y-m-d H:i:s', strtotime($v)) : null;
        $num = fn(string $k) => max(0, (float) str_replace(',', '.', $r->str($k)));
        $type = isset(Coupons::TYPES[$r->str('type')]) ? $r->str('type') : 'percent';
        if ($type === 'percent' && $num('value') > 100) {
            return $this->redirect('/yonetim/kuponlar', 'Yüzde indirim 100\'den büyük olamaz.', 'error');
        }
        $row = ['code' => $code, 'type' => $type, 'value' => $num('value'), 'min_total' => $num('min_total'), 'max_discount' => $num('max_discount'),
            'starts_at' => $dt('starts_at'), 'ends_at' => $dt('ends_at'), 'usage_limit' => max(0, $r->int('usage_limit')), 'per_customer' => max(0, $r->int('per_customer')),
            'first_order_only' => $r->input('first_order_only') ? 1 : 0,
            'category_ids' => implode(',', array_filter(array_map('intval', (array) $r->input('category_ids', [])))),
            'brand_ids' => implode(',', array_filter(array_map('intval', (array) $r->input('brand_ids', [])))),
            'note' => mb_substr(trim($r->str('note')), 0, 190), 'active' => $r->input('active') ? 1 : 0, 'updated_at' => $db->now()];
        if ($id) {
            $db->update('coupons', $row, ['id' => $id]);
        } else {
            $row += ['used_count' => 0, 'created_at' => $db->now()];
            $id = $db->insert('coupons', $row);
        }
        Activity::log('marketing.coupon_saved', 'coupon', $id, ['code' => $code]);
        return $this->redirect('/yonetim/kuponlar', "$code kuponu kaydedildi.");
    }

    public function deleteCoupon(Request $r): Response
    {
        $this->app->db()->update('coupons', ['active' => 0], ['id' => (int) $r->param('id')]);
        return $this->redirect('/yonetim/kuponlar', 'Kupon kapatıldı (geçmiş siparişlerdeki kayıtlar korunur).');
    }

    public function reviews(Request $r): Response
    {
        $status = in_array($r->str('durum'), ['pending', 'approved', 'rejected'], true) ? $r->str('durum') : 'pending';
        $rows = $this->app->db()->all('SELECT r.*, p.name AS product_name FROM product_reviews r LEFT JOIN products p ON p.id = r.product_id WHERE r.status = ? ORDER BY r.id DESC LIMIT 200', [$status]);
        return $this->page('marketing::admin/reviews', 'Yorumlar', ['rows' => $rows, 'status' => $status]);
    }

    public function reviewAction(Request $r): Response
    {
        $this->app->container->get('reviews')->setStatus((int) $r->param('id'), $r->str('status'), $r->str('reply'));
        return $this->redirect('/yonetim/yorumlar?durum=' . rawurlencode($r->str('back', 'pending')), 'Yorum güncellendi.');
    }

    public function alerts(Request $r): Response
    {
        $rows = $this->app->db()->all('SELECT a.product_id, a.type, COUNT(*) AS n, p.name, p.stock, p.price FROM product_alerts a JOIN products p ON p.id = a.product_id
            WHERE a.notified_at IS NULL GROUP BY a.product_id, a.type, p.name, p.stock, p.price ORDER BY n DESC LIMIT 200');
        return $this->page('marketing::admin/alerts', 'Stok ve fiyat alarmları', ['rows' => $rows]);
    }

    /* ------------------------------------------------------------ saatlik fırsat */

    public function deals(Request $r): Response
    {
        $deals = $this->app->container->get('deals');
        $deals->tick(true);
        $db = $this->app->db();
        $rows = $this->dealRows();
        if ($r->str('parca') === 'liste') {   // panel açıkken listeyi sayfa yenilemeden günceller
            return Response::html($this->app->view()->render('marketing::admin/deals-table', ['rows' => $rows]));
        }
        return $this->page('marketing::admin/deals', 'Saatlik fırsatlar', [
            'rows' => $rows,
            'edit' => $r->int('id') ? $db->first('SELECT d.*, p.name, p.sku FROM deals d JOIN products p ON p.id = d.product_id WHERE d.id = ?', [$r->int('id')]) : null,
            'product' => $r->int('urun') ? $db->first('SELECT id, name, sku, price FROM products WHERE id = ?', [$r->int('urun')]) : null,
            'auto' => $deals->autoConfig(), 'autoStats' => $deals->autoStats(), 'next' => array_slice($deals->autoCandidates($deals->autoConfig(), 5), 0, 5),
            'categoryOptions' => $this->app->container->get('catalog')->categoryOptions(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function dealRows(): array
    {
        return $this->app->db()->all('SELECT d.*, p.name, p.sku, p.price AS current_price FROM deals d JOIN products p ON p.id = d.product_id
            ORDER BY CASE d.status WHEN \'running\' THEN 0 WHEN \'scheduled\' THEN 1 ELSE 2 END, d.starts_at DESC, d.id DESC LIMIT 200');
    }

    public function restartDeal(Request $r): Response
    {
        $err = $this->app->container->get('deals')->restart((int) $r->param('id'));
        return $err ? $this->redirect('/yonetim/firsatlar', $err, 'error')
            : $this->redirect('/yonetim/firsatlar', 'Fırsat aynı süre ve aynı indirim oranıyla yeniden başladı.');
    }

    public function saveAutoDeals(Request $r): Response
    {
        $s = $this->app->settings();
        $int = fn(string $k, int $min, int $max) => (string) max($min, min($max, $r->int($k)));
        $minPct = (int) $int('min_pct', 1, 50);
        $maxPct = max($minPct, (int) $int('max_pct', 1, 50));
        $s->set('marketing.auto_deals', $r->input('enabled') ? '1' : '0');
        $s->set('marketing.auto_deals_parallel', $int('parallel', 1, 30));
        $s->set('marketing.auto_deals_minutes', $int('minutes', 10, 1440));
        $s->set('marketing.auto_deals_min_pct', (string) $minPct);
        $s->set('marketing.auto_deals_max_pct', (string) $maxPct);
        $s->set('marketing.auto_deals_min_margin', $int('min_margin', 0, 200));
        $s->set('marketing.auto_deals_stock', $int('stock', 0, 100000));
        $s->set('marketing.auto_deals_title', mb_substr(trim($r->str('title')), 0, 120) ?: '2 Saatlik Fırsat');
        $s->set('marketing.auto_deals_exclude', implode(',', array_filter(array_map('intval', (array) $r->input('exclude', [])))));
        $s->set('marketing.auto_deals_no_cost', $r->input('no_cost') ? '1' : '0');
        Activity::log('deal.auto_settings', 'settings', 0);
        $this->app->container->get('deals')->tick(true);
        return $this->redirect('/yonetim/firsatlar', $r->input('enabled') ? 'Otomatik fırsat sırası kaydedildi. Alan boş kalmayacak.' : 'Otomatik fırsat sırası kapatıldı. Yayındaki fırsatlar süreleri dolunca biter.');
    }

    public function saveDeal(Request $r): Response
    {
        $db = $this->app->db();
        $pid = $r->int('product_id');
        if (!$pid && ($q = trim($r->str('product'))) !== '') {
            $pid = (int) $db->value('SELECT id FROM products WHERE sku = ? OR barcode = ? ORDER BY id LIMIT 1', [$q, $q]);
        }
        $err = $this->app->container->get('deals')->save([
            'product_id' => $pid, 'deal_price' => (float) self::num($r->str('deal_price')),
            'starts_at' => $r->str('starts_at'), 'ends_at' => $r->str('ends_at'), 'stock_limit' => $r->int('stock_limit'), 'title' => $r->str('title'),
        ], $r->int('id'));
        return $err ? $this->redirect('/yonetim/firsatlar' . ($r->int('id') ? '?id=' . $r->int('id') : ''), $err, 'error')
            : $this->redirect('/yonetim/firsatlar', 'Fırsat kaydedildi. Başlangıç saatinde fiyat kendiliğinden değişecek.');
    }

    public function cancelDeal(Request $r): Response
    {
        $this->app->container->get('deals')->cancel((int) $r->param('id'));
        return $this->redirect('/yonetim/firsatlar', 'Fırsat iptal edildi, ürünün eski fiyatı geri yüklendi.');
    }

    /** "1.299,90" ve "1299.90" biçimlerini sayıya çevirir. */
    private static function num(string $v): string
    {
        $v = trim(str_replace(['₺', 'TL', ' '], '', $v));
        if (str_contains($v, ',')) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        }
        return is_numeric($v) ? $v : '0';
    }

    /* ------------------------------------------------------------ ileti izinleri */

    public function consents(Request $r): Response
    {
        $db = $this->app->db();
        $q = trim($r->str('q'));
        $where = '1 = 1';
        $p = [];
        if ($q !== '') {
            $where .= ' AND recipient LIKE ?';
            $p[] = '%' . mb_strtolower($q) . '%';
        }
        if (isset(Consents::CHANNELS[$r->str('kanal')])) {
            $where .= ' AND channel = ?';
            $p[] = $r->str('kanal');
        }
        $cs = $this->app->container->get('consents');
        return $this->page('marketing::admin/consents', 'İleti izinleri (İYS)', [
            'rows' => $db->all("SELECT * FROM consents WHERE $where ORDER BY updated_at DESC, id DESC LIMIT 300", $p),
            'counts' => $cs->counts(), 'pending' => (int) $db->value("SELECT COUNT(*) FROM consents WHERE iys_status = 'pending'"),
            'iys' => array_map(fn($k) => $k === 'password' ? '' : setting('iys.' . $k), array_combine(array_keys(Consents::IYS_FIELDS), array_keys(Consents::IYS_FIELDS))),
            'hasPassword' => $this->app->settings()->secret('iys.password') !== '', 'active' => $cs->iysActive(), 'test' => $r->str('dene') === '1' ? $cs->iysTest() : null,
        ]);
    }

    public function saveConsent(Request $r): Response
    {
        $ok = $this->app->container->get('consents')->record($r->str('channel'), $r->str('recipient'), $r->str('status') === 'ON', 'panel', $r->ip());
        Activity::log('consent.manual', 'consents', 0, ['channel' => $r->str('channel'), 'status' => $r->str('status')]);
        return $ok ? $this->redirect('/yonetim/ileti-izinleri', 'İzin kaydedildi.') : $this->redirect('/yonetim/ileti-izinleri', 'Geçerli bir e-posta veya cep telefonu girin.', 'error');
    }

    public function saveIys(Request $r): Response
    {
        $st = $this->app->settings();
        foreach (array_keys(Consents::IYS_FIELDS) as $k) {
            if ($k === 'password') {
                if ($r->str('password') !== '') {
                    $st->setSecret('iys.password', $r->str('password'));
                }
                continue;
            }
            $st->set('iys.' . $k, mb_substr(trim($r->str($k)), 0, 120));
        }
        $st->set('iys.active', $r->input('active') ? '1' : '0');
        Activity::log('iys.settings', 'settings');
        return $this->redirect('/yonetim/ileti-izinleri?dene=1', 'İYS bilgileri kaydedildi.');
    }

    public function exportConsents(Request $r): Response
    {
        $out = "\xEF\xBB\xBFkanal;alici;durum;kaynak;tarih;ip;iys\n";
        foreach ($this->app->db()->all('SELECT * FROM consents ORDER BY id') as $c) {
            $out .= implode(';', [$c['channel'], $c['recipient'], $c['status'] === 'ON' ? 'ONAY' : 'RET', $c['source'], $c['given_at'], $c['ip'], $c['iys_status']]) . "\n";
        }
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="ileti-izinleri-' . date('Y-m-d') . '.csv"']);
    }

    /* ------------------------------------------------------------ feed'ler */

    public function feeds(Request $r): Response
    {
        $db = $this->app->db();
        $total = (int) $db->value('SELECT COUNT(*) FROM products WHERE active = 1 AND price > 0');
        $withImg = (int) $db->value('SELECT COUNT(DISTINCT p.id) FROM products p JOIN product_images pi ON pi.product_id = p.id WHERE p.active = 1 AND p.price > 0');
        return $this->page('marketing::admin/feeds', 'Ürün feed\'leri', ['total' => $total, 'withImg' => $withImg, 'enabled' => setting('feed.enabled', '1') === '1',
            'noGtin' => (int) $db->value("SELECT COUNT(*) FROM products WHERE active = 1 AND price > 0 AND (barcode = '' OR barcode IS NULL)")]);
    }
}
