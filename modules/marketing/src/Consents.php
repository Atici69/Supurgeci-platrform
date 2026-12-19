<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\App;

/**
 * Ticari ileti izinleri (İYS uyumlu).
 *
 * Her kanal (e-posta, SMS, arama) için alıcı başına son durum tutulur, her değişiklik ayrıca
 * consent_logs tablosuna yazılır. Kampanya e-postası ve SMS'i yalnızca allowed() true olanlara gider.
 * Sipariş ve kargo bildirimleri ticari ileti olmadığı için bu kontrolden geçmez.
 * İYS'ye bildirim, panelden bağlantı bilgileri girilip açıldığında sıradan gönderilir.
 */
final class Consents
{
    public const CHANNELS = ['email' => 'E-posta', 'sms' => 'SMS', 'call' => 'Arama'];
    public const SOURCES = ['uyelik' => 'Üyelik formu', 'siparis' => 'Sipariş formu', 'bulten' => 'E-bülten', 'hesap' => 'Hesap ayarları', 'panel' => 'Yönetim paneli', 'iys' => 'İYS', 'iptal' => 'Abonelikten çık bağlantısı'];
    public const IYS_FIELDS = [
        'iys_code' => 'İYS numarası',
        'brand_code' => 'Marka kodu',
        'username' => 'API kullanıcı adı',
        'password' => 'API şifresi',
    ];

    public function __construct(private App $app)
    {
    }

    /** E-postayı küçük harfe, telefonu +90XXXXXXXXXX biçimine getirir. Geçersizse boş döner. */
    public static function normalize(string $channel, string $recipient): string
    {
        $recipient = trim($recipient);
        if ($channel === 'email') {
            $e = mb_strtolower($recipient);
            return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
        }
        $d = preg_replace('/\D/', '', $recipient) ?? '';
        if (str_starts_with($d, '0090')) {
            $d = substr($d, 4);
        } elseif (str_starts_with($d, '90') && strlen($d) === 12) {
            $d = substr($d, 2);
        } elseif (str_starts_with($d, '0')) {
            $d = substr($d, 1);
        }
        return preg_match('/^5\d{9}$/', $d) ? '+90' . $d : '';
    }

    /** İzni kaydeder. Durum değişmediyse yeni kayıt açmaz. */
    public function record(string $channel, string $recipient, bool $on, string $source, string $ip = ''): bool
    {
        if (!isset(self::CHANNELS[$channel]) || ($recipient = self::normalize($channel, $recipient)) === '') {
            return false;
        }
        $db = $this->app->db();
        $status = $on ? 'ON' : 'OFF';
        $row = $db->first('SELECT * FROM consents WHERE channel = ? AND recipient = ?', [$channel, $recipient]);
        if ($row && $row['status'] === $status) {
            return true;
        }
        $data = ['status' => $status, 'source' => mb_substr($source, 0, 30), 'ip' => mb_substr($ip, 0, 45), 'given_at' => date('Y-m-d H:i:s'),
            'iys_status' => $source === 'iys' ? 'skipped' : 'pending', 'iys_error' => '', 'updated_at' => $db->now()];
        if ($row) {
            $db->update('consents', $data, ['id' => $row['id']]);
        } else {
            $db->insert('consents', $data + ['channel' => $channel, 'recipient' => $recipient, 'created_at' => $db->now()]);
        }
        $db->insert('consent_logs', ['channel' => $channel, 'recipient' => $recipient, 'status' => $status, 'source' => $data['source'], 'ip' => $data['ip'], 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        if ($source !== 'iys' && $this->iysActive()) {
            $this->app->queue()->push('marketing.iys', [], 60, 'marketing.iys');
        }
        $this->app->events()->dispatch('consent.changed', ['channel' => $channel, 'recipient' => $recipient, 'status' => $status, 'source' => $source]);
        return true;
    }

    /** Formlardan gelen izinleri işler (consent.given olayı). @param array<string, mixed> $p */
    public function fromForm(array $p): void
    {
        $src = (string) ($p['source'] ?? 'uyelik');
        $ip = (string) ($p['ip'] ?? '');
        if (!empty($p['email_ok']) && !empty($p['email'])) {
            $this->record('email', (string) $p['email'], true, $src, $ip);
        }
        if (!empty($p['sms_ok']) && !empty($p['phone'])) {
            $this->record('sms', (string) $p['phone'], true, $src, $ip);
        }
    }

    public function allowed(string $channel, string $recipient): bool
    {
        $recipient = self::normalize($channel, $recipient);
        return $recipient !== '' && $this->app->db()->value("SELECT status FROM consents WHERE channel = ? AND recipient = ?", [$channel, $recipient]) === 'ON';
    }

    /** Abonelikten çık bağlantısı için imzalı belirteç. */
    public function unsubscribeToken(string $channel, string $recipient): string
    {
        $recipient = self::normalize($channel, $recipient);
        return rtrim(strtr(base64_encode($channel . '|' . $recipient), '+/', '-_'), '=') . '.' . substr(hash_hmac('sha256', $channel . '|' . $recipient, $this->key()), 0, 24);
    }

    /** @return array{0: string, 1: string}|null */
    public function readToken(string $token): ?array
    {
        [$body, $sig] = array_pad(explode('.', $token, 2), 2, '');
        $raw = base64_decode(strtr($body, '-_', '+/'), true);
        if ($raw === false || !str_contains($raw, '|')) {
            return null;
        }
        [$channel, $recipient] = explode('|', $raw, 2);
        return hash_equals(substr(hash_hmac('sha256', $raw, $this->key()), 0, 24), $sig) ? [$channel, $recipient] : null;
    }

    /** @return array<string, int> kanal => onaylı alıcı sayısı */
    public function counts(): array
    {
        $out = array_fill_keys(array_keys(self::CHANNELS), 0);
        foreach ($this->app->db()->all("SELECT channel, COUNT(*) AS n FROM consents WHERE status = 'ON' GROUP BY channel") as $r) {
            $out[$r['channel']] = (int) $r['n'];
        }
        return $out;
    }

    public function iysActive(): bool
    {
        return setting('iys.active') === '1';
    }

    /** İYS bağlantısı. Gönderim isteği, İYS'nin teknik belgesine göre panelden bilgiler girildikten sonra tamamlanacak. @return array{ok: bool, message: string} */
    public function iysTest(): array
    {
        foreach (self::IYS_FIELDS as $k => $label) {
            $v = $k === 'password' ? $this->app->settings()->secret('iys.' . $k) : setting('iys.' . $k);
            if ($v === '') {
                return ['ok' => false, 'message' => $label . ' girilmemiş.'];
            }
        }
        return ['ok' => false, 'message' => 'Bilgiler kayıtlı. İYS gönderim bağlantısı, İYS hesabınızla ilk deneme yapılarak tamamlanacak; o zamana kadar izinler sitede kayıtlı kalır ve sırada bekler.'];
    }

    /** Sıradaki izinleri İYS'ye göndermeyi dener. Bağlantı tamamlanana kadar kayıtlar "pending" kalır. */
    public function pushPending(): int
    {
        $t = $this->iysTest();
        if (!$t['ok']) {
            $this->app->db()->query("UPDATE consents SET iys_error = ? WHERE iys_status = 'pending'", [mb_substr($t['message'], 0, 255)]);
            return 0;
        }
        return 0;
    }

    private function key(): string
    {
        return (string) $this->app->config->get('app.key', 'sp');
    }
}
