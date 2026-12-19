<?php
declare(strict_types=1);

namespace Sp\Modules\Crm;

use Sp\Core\App;
use Sp\Core\Queue\JobResult;
use Sp\Core\Support\Activity;

/**
 * Toplu e-posta ve SMS. Kampanya iletisi yalnızca o kanalda ileti izni (İYS uyumlu onay) olan müşterilere gider;
 * izin modülü yoksa hiç kimseye gönderilmez. Her e-postanın altına iletiden çıkış bağlantısı eklenir.
 * Gönderim sırada 50'şer kişilik parçalarla yapılır.
 */
final class Campaigns
{
    public const SMS_PROVIDERS = ['netgsm' => 'Netgsm', 'iletimerkezi' => 'İleti Merkezi', 'mutlucell' => 'Mutlucell', 'jetsms' => 'JetSMS', 'verimor' => 'Verimor'];
    public const SMS_FIELDS = ['username' => 'Kullanıcı adı', 'password' => 'Şifre / API anahtarı', 'sender' => 'Gönderici adı (başlık)'];

    public function __construct(private App $app)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->app->db()->first('SELECT * FROM crm_campaigns WHERE id = ?', [$id]);
    }

    /** @param array<string, mixed> $d @return int|string kampanya numarası ya da hata */
    public function save(array $d, int $id = 0): int|string
    {
        $channel = in_array($d['channel'] ?? '', ['email', 'sms'], true) ? (string) $d['channel'] : 'email';
        $segment = isset(Segments::LIST[$d['segment'] ?? '']) ? (string) $d['segment'] : '';
        $body = trim((string) ($d['body'] ?? ''));
        if (trim((string) ($d['name'] ?? '')) === '' || $segment === '' || $body === '') {
            return 'Kampanya adı, hedef kitle ve metin gerekli.';
        }
        if ($channel === 'email' && trim((string) ($d['subject'] ?? '')) === '') {
            return 'E-posta konusu gerekli.';
        }
        if ($channel === 'sms' && mb_strlen($body) > 612) {
            return 'SMS metni en fazla 612 karakter (4 SMS) olabilir.';
        }
        $db = $this->app->db();
        $row = ['name' => mb_substr(trim((string) $d['name']), 0, 160), 'channel' => $channel, 'segment' => $segment, 'subject' => mb_substr(trim((string) ($d['subject'] ?? '')), 0, 190),
            'body' => $channel === 'email' ? clean_html($body) : strip_tags($body), 'updated_at' => $db->now()];
        if ($id) {
            $c = $this->find($id);
            if (!$c || $c['status'] !== 'draft') {
                return 'Gönderimi başlamış kampanya değiştirilemez.';
            }
            $db->update('crm_campaigns', $row, ['id' => $id]);
            return $id;
        }
        return $db->insert('crm_campaigns', $row + ['status' => 'draft', 'total' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'user_id' => (int) ($this->app->auth()->id() ?? 0), 'created_at' => $db->now()]);
    }

    /** Gönderilecek kişi sayısı (izinli) ve izni olmayanlar. @return array{allowed: int, skipped: int} */
    public function audience(array $c): array
    {
        $allowed = 0;
        $skipped = 0;
        foreach ($this->recipients($c) as $r) {
            $r['allowed'] ? $allowed++ : $skipped++;
        }
        return ['allowed' => $allowed, 'skipped' => $skipped];
    }

    /** @return list<array{customer_id: int, recipient: string, allowed: bool, first_name: string}> */
    private function recipients(array $c): array
    {
        $ids = $this->app->container->get('crm.segments')->ids((string) $c['segment']);
        if (!$ids) {
            return [];
        }
        $cs = $this->app->container->has('consents') ? $this->app->container->get('consents') : null;
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($this->app->db()->all('SELECT id, email, phone, first_name FROM customers WHERE id IN (' . implode(',', $chunk) . ')') as $cu) {
                $to = $c['channel'] === 'sms' ? (string) $cu['phone'] : (string) $cu['email'];
                $out[] = ['customer_id' => (int) $cu['id'], 'recipient' => $to, 'first_name' => (string) $cu['first_name'],
                    'allowed' => $cs !== null && $to !== '' && $cs->allowed($c['channel'] === 'sms' ? 'sms' : 'email', $to)];
            }
        }
        return $out;
    }

    /** Gönderimi başlatır: alıcı listesini çıkarır, sıraya koyar. @return string|null hata */
    public function start(int $id): ?string
    {
        $c = $this->find($id);
        if (!$c || $c['status'] !== 'draft') {
            return 'Bu kampanya gönderilmiş ya da gönderiliyor.';
        }
        if ($c['channel'] === 'sms' && !$this->smsReady()) {
            $this->app->db()->update('crm_campaigns', ['status' => 'waiting_provider', 'updated_at' => $this->app->db()->now()], ['id' => $id]);
            return 'SMS firması bağlantısı henüz açık değil. Kampanya kaydedildi; bağlantı açılınca "Gönder" diyebilirsiniz.';
        }
        $db = $this->app->db();
        $rows = $this->recipients($c);
        $allowed = array_values(array_filter($rows, fn($r) => $r['allowed']));
        if (!$allowed) {
            return 'Bu kitlede ileti izni olan kimse yok, gönderilmedi.';
        }
        $db->transaction(function () use ($db, $id, $rows, $allowed) {
            $now = $db->now();
            $seen = [];
            foreach ($allowed as $r) {
                $key = mb_strtolower($r['recipient']);
                if (isset($seen[$key])) {
                    continue;   // aynı adrese iki kez gitmesin
                }
                $seen[$key] = true;
                $db->insert('crm_campaign_recipients', ['campaign_id' => $id, 'customer_id' => $r['customer_id'], 'recipient' => $r['recipient'], 'status' => 'queued', 'error' => '', 'created_at' => $now, 'updated_at' => $now]);
            }
            $db->update('crm_campaigns', ['status' => 'sending', 'total' => count($seen), 'skipped' => count($rows) - count($allowed), 'started_at' => $now, 'updated_at' => $now], ['id' => $id]);
        });
        Activity::log('crm.campaign_started', 'crm_campaigns', $id, ['recipients' => count($allowed)]);
        $this->app->queue()->push('crm.send', ['id' => $id], 0, 'crm.send.' . $id);
        return null;
    }

    /** Sıradaki 50 kişiye gönderir. */
    public function sendChunk(array $payload): JobResult
    {
        $id = (int) $payload['id'];
        $c = $this->find($id);
        if (!$c || $c['status'] !== 'sending') {
            return JobResult::done('kampanya gönderimde değil');
        }
        $db = $this->app->db();
        $cs = $this->app->container->has('consents') ? $this->app->container->get('consents') : null;
        $rows = $db->all("SELECT r.*, cu.first_name FROM crm_campaign_recipients r LEFT JOIN customers cu ON cu.id = r.customer_id WHERE r.campaign_id = ? AND r.status = 'queued' ORDER BY r.id LIMIT 50", [$id]);
        foreach ($rows as $r) {
            $channel = $c['channel'] === 'sms' ? 'sms' : 'email';
            if (!$cs || !$cs->allowed($channel, (string) $r['recipient'])) {
                $db->update('crm_campaign_recipients', ['status' => 'skipped', 'error' => 'izin geri alınmış', 'updated_at' => $db->now()], ['id' => $r['id']]);
                $db->query('UPDATE crm_campaigns SET skipped = skipped + 1 WHERE id = ?', [$id]);
                continue;
            }
            $ok = $channel === 'email' ? $this->sendEmail($c, (string) $r['recipient'], (string) ($r['first_name'] ?? ''))
                : $this->sendSms((string) $r['recipient'], $this->personalize((string) $c['body'], (string) ($r['first_name'] ?? '')));
            $db->update('crm_campaign_recipients', ['status' => $ok ? 'sent' : 'failed', 'error' => $ok ? '' : 'gönderilemedi', 'updated_at' => $db->now()], ['id' => $r['id']]);
            $db->query('UPDATE crm_campaigns SET ' . ($ok ? 'sent = sent + 1' : 'failed = failed + 1') . ' WHERE id = ?', [$id]);
        }
        if ((int) $db->value("SELECT COUNT(*) FROM crm_campaign_recipients WHERE campaign_id = ? AND status = 'queued'", [$id]) > 0) {
            return JobResult::continue($payload, count($rows), count($rows) . ' gönderildi, devam ediyor');
        }
        $db->update('crm_campaigns', ['status' => 'sent', 'finished_at' => $db->now(), 'updated_at' => $db->now()], ['id' => $id]);
        return JobResult::done('kampanya tamamlandı');
    }

    /** Yöneticiye deneme e-postası. */
    public function sendTest(array $c, string $to): bool
    {
        return $c['channel'] === 'email' ? $this->sendEmail($c, $to, 'Deneme', true) : false;
    }

    private function sendEmail(array $c, string $to, string $firstName, bool $test = false): bool
    {
        $cs = $this->app->container->has('consents') ? $this->app->container->get('consents') : null;
        $optOut = $cs ? url('/ileti-iptal/' . $cs->unsubscribeToken('email', $to)) : '';
        $html = $this->app->view()->render('crm::mail', ['body' => $this->personalize((string) $c['body'], $firstName), 'optOut' => $optOut, 'test' => $test]);
        $html = $this->app->view()->render('shop::mail/layout', ['subject' => (string) $c['subject'], 'body' => $html]);
        return $this->app->mailer()->send($to, ($test ? '[Deneme] ' : '') . (string) $c['subject'], $html);
    }

    private function personalize(string $text, string $firstName): string
    {
        return str_replace(['{ad}', '{AD}'], e($firstName !== '' ? $firstName : 'Değerli müşterimiz'), $text);
    }

    /* ------------------------------------------------------------ SMS */

    public function smsReady(): bool
    {
        return setting('sms.active') === '1' && isset(self::SMS_PROVIDERS[setting('sms.provider')]) && $this->smsProviderImplemented(setting('sms.provider'));
    }

    /** SMS firmalarının istek biçimleri firmayla yapılan anlaşmadaki teknik belgeye göre eklenecek. */
    private function smsProviderImplemented(string $code): bool
    {
        return (bool) $this->app->events()->filter('crm.sms_provider_ready', false, ['provider' => $code]);
    }

    private function sendSms(string $phone, string $text): bool
    {
        $res = $this->app->events()->filter('crm.sms_send', null, ['provider' => setting('sms.provider'), 'phone' => $phone, 'text' => $text . "\n" . setting('sms.optout_text', 'Ret icin RET yazip gonderin')]);
        return $res === true;
    }
}
