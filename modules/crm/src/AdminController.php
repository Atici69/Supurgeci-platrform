<?php
declare(strict_types=1);

namespace Sp\Modules\Crm;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController as BaseAdmin;

final class AdminController extends BaseAdmin
{
    /* ---------------------------------------------------------------- segmentler */

    public function segments(Request $r): Response
    {
        $seg = $this->app->container->get('crm.segments');
        $code = isset(Segments::LIST[$r->str('s')]) ? $r->str('s') : 'loyal';
        return $this->page('crm::admin/segments', 'Müşteri segmentleri', ['counts' => $seg->counts(), 'code' => $code, 'members' => $seg->members($code, 300)]);
    }

    public function exportSegment(Request $r): Response
    {
        $code = (string) $r->param('code');
        if (!isset(Segments::LIST[$code])) {
            return $this->redirect('/yonetim/musteri-segmentleri', 'Segment bulunamadı.', 'error');
        }
        $out = "\xEF\xBB\xBFad;soyad;eposta;telefon;siparis;harcama;son_siparis\n";
        foreach ($this->app->container->get('crm.segments')->members($code, 100000) as $m) {
            $out .= implode(';', array_map(fn($v) => str_replace([';', "\n"], ' ', (string) $v), [$m['first_name'], $m['last_name'], $m['email'], $m['phone'], $m['orders'], number_format((float) $m['spend'], 2, '.', ''), $m['last_order']])) . "\n";
        }
        Activity::log('crm.segment_export', 'customers', 0, ['segment' => $code]);
        return new Response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="segment-' . $code . '-' . date('Y-m-d') . '.csv"']);
    }

    /* ---------------------------------------------------------------- toplu ileti */

    public function campaigns(Request $r): Response
    {
        $db = $this->app->db();
        $camp = $this->app->container->get('crm.campaigns');
        $edit = $r->int('id') ? $camp->find($r->int('id')) : null;
        return $this->page('crm::admin/campaigns', 'Toplu e-posta ve SMS', [
            'rows' => $db->all('SELECT * FROM crm_campaigns ORDER BY id DESC LIMIT 100'), 'edit' => $edit, 'audience' => $edit ? $camp->audience($edit) : null,
            'counts' => $this->app->container->get('crm.segments')->counts(), 'smsReady' => $camp->smsReady(), 'hasConsents' => $this->app->container->has('consents'),
        ]);
    }

    public function saveCampaign(Request $r): Response
    {
        $res = $this->app->container->get('crm.campaigns')->save($r->post, $r->int('id'));
        return is_string($res) ? $this->redirect('/yonetim/toplu-ileti' . ($r->int('id') ? '?id=' . $r->int('id') : ''), $res, 'error')
            : $this->redirect('/yonetim/toplu-ileti?id=' . $res, 'Taslak kaydedildi. Kaç kişiye gideceğini aşağıda görebilir, kendinize deneme gönderebilirsiniz.');
    }

    public function testCampaign(Request $r): Response
    {
        $camp = $this->app->container->get('crm.campaigns');
        $c = $camp->find((int) $r->param('id'));
        $to = (string) ($this->app->auth()->user()['email'] ?? '');
        if (!$c || $to === '') {
            return $this->redirect('/yonetim/toplu-ileti', 'Kampanya ya da e-posta adresiniz bulunamadı.', 'error');
        }
        $ok = $camp->sendTest($c, $to);
        return $this->redirect('/yonetim/toplu-ileti?id=' . $c['id'], $ok ? "Deneme $to adresine gönderildi." : 'Deneme yalnızca e-posta kampanyalarında gönderilebilir.', $ok ? 'success' : 'error');
    }

    public function startCampaign(Request $r): Response
    {
        $id = (int) $r->param('id');
        if (!$r->input('confirm')) {
            return $this->redirect('/yonetim/toplu-ileti?id=' . $id, 'Göndermek için onay kutusunu işaretleyin.', 'error');
        }
        $err = $this->app->container->get('crm.campaigns')->start($id);
        return $err ? $this->redirect('/yonetim/toplu-ileti?id=' . $id, $err, 'error') : $this->redirect('/yonetim/toplu-ileti', 'Gönderim başladı. Arka planda 50\'şer kişilik gruplarla gidiyor.');
    }

    public function smsSettings(Request $r): Response
    {
        $st = $this->app->settings();
        $st->set('sms.provider', isset(Campaigns::SMS_PROVIDERS[$r->str('provider')]) ? $r->str('provider') : '');
        foreach (array_keys(Campaigns::SMS_FIELDS) as $k) {
            if ($k === 'password') {
                if ($r->str('password') !== '') {
                    $st->setSecret('sms.password', $r->str('password'));
                }
                continue;
            }
            $st->set('sms.' . $k, mb_substr(trim($r->str($k)), 0, 60));
        }
        $st->set('sms.optout_text', mb_substr(trim($r->str('optout_text')), 0, 60));
        $st->set('sms.active', $r->input('active') ? '1' : '0');
        Activity::log('sms.settings', 'settings');
        $ready = $this->app->container->get('crm.campaigns')->smsReady();
        return $this->redirect('/yonetim/toplu-ileti', $ready ? 'SMS ayarları kaydedildi.' : 'SMS ayarları kaydedildi. Seçtiğiniz firmanın bağlantısı, firmanın teknik belgesiyle ilk deneme yapılarak tamamlanacak.');
    }

    /* ---------------------------------------------------------------- kurye */

    public function couriers(Request $r): Response
    {
        $db = $this->app->db();
        return $this->page('crm::admin/couriers', 'Kuryeler', [
            'rows' => $db->all("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id AND o.courier_status IN ('assigned', 'on_way')) AS open FROM couriers c ORDER BY c.active DESC, c.name"),
            'edit' => $r->int('id') ? $db->first('SELECT * FROM couriers WHERE id = ?', [$r->int('id')]) : null,
        ]);
    }

    public function saveCourier(Request $r): Response
    {
        $res = $this->app->container->get('crm')->saveCourier($r->str('name'), $r->str('phone'), (bool) $r->input('active'), $r->int('id'));
        return is_string($res) ? $this->redirect('/yonetim/kuryeler', $res, 'error') : $this->redirect('/yonetim/kuryeler', 'Kurye kaydedildi. Kuryenin bağlantısını listeden kopyalayıp telefonuna gönderebilirsiniz.');
    }

    public function assignCourier(Request $r): Response
    {
        $id = (int) $r->param('id');
        $err = $this->app->container->get('crm')->assign($id, $r->int('courier_id'));
        return $this->redirect('/yonetim/siparisler/' . $id, $err ?? 'Kurye ataması kaydedildi.', $err ? 'error' : 'success');
    }

    /* ---------------------------------------------------------------- müşteri dosyası */

    public function downloadFile(Request $r): Response
    {
        $item = $this->app->db()->first('SELECT custom FROM order_items WHERE id = ?', [(int) $r->param('item')]);
        $list = $item ? (array) json_decode((string) $item['custom'], true) : [];
        $f = $list[(int) $r->param('index')] ?? null;
        $path = $f && !empty($f['file']) ? $this->app->container->get('crm')->filePath((string) $f['file']) : null;
        if (!$path) {
            return $this->redirect('/yonetim/siparisler', 'Dosya bulunamadı.', 'error');
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return new Response((string) file_get_contents($path), 200, ['Content-Type' => Crm::FILE_TYPES[$ext] ?? 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="siparis-dosyasi.' . $ext . '"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
