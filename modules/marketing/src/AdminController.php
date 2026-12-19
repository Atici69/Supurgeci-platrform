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
}
