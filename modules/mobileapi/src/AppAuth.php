<?php
declare(strict_types=1);

namespace Sp\Modules\Mobileapi;

use Sp\Core\App;

/**
 * Uygulama oturum anahtarları. Düz anahtar yalnızca girişte bir kez döner; veritabanında SHA-256 özeti saklanır.
 * Anahtar 180 gün geçerli, her kullanımda süresi uzar.
 */
final class AppAuth
{
    public const DAYS = 180;

    public function __construct(private App $app)
    {
    }

    public function issue(int $customerId, string $device): string
    {
        $plain = 'spa_' . bin2hex(random_bytes(32));
        $db = $this->app->db();
        $db->insert('mobile_tokens', ['customer_id' => $customerId, 'token_hash' => hash('sha256', $plain), 'device' => mb_substr(trim($device) ?: 'uygulama', 0, 120),
            'last_used_at' => $db->now(), 'expires_at' => date('Y-m-d H:i:s', time() + self::DAYS * 86400), 'created_at' => $db->now(), 'updated_at' => $db->now()]);
        // eski, süresi geçmiş anahtarları temizle
        $db->query('DELETE FROM mobile_tokens WHERE expires_at < ?', [date('Y-m-d H:i:s')]);
        return $plain;
    }

    /** Authorization: Bearer spa_... başlığından müşteri kimliği (geçersizse 0) */
    public function customerId(string $header): int
    {
        if (!preg_match('/^Bearer\s+(spa_[a-f0-9]{64})$/i', trim($header), $m)) {
            return 0;
        }
        $db = $this->app->db();
        $row = $db->first('SELECT t.id, t.customer_id, t.last_used_at FROM mobile_tokens t JOIN customers c ON c.id = t.customer_id AND c.active = 1
            WHERE t.token_hash = ? AND t.expires_at > ?', [hash('sha256', strtolower($m[1])), date('Y-m-d H:i:s')]);
        if (!$row) {
            return 0;
        }
        if (!$row['last_used_at'] || strtotime((string) $row['last_used_at']) < time() - 3600) {
            $db->update('mobile_tokens', ['last_used_at' => $db->now(), 'expires_at' => date('Y-m-d H:i:s', time() + self::DAYS * 86400)], ['id' => $row['id']]);
        }
        return (int) $row['customer_id'];
    }

    public function revoke(string $header): void
    {
        if (preg_match('/^Bearer\s+(spa_[a-f0-9]{64})$/i', trim($header), $m)) {
            $this->app->db()->delete('mobile_tokens', ['token_hash' => hash('sha256', strtolower($m[1]))]);
        }
    }

    /** Sipariş durumu bildirimleri: Expo push servisine gönderir (ayar açıksa). */
    public function push(int $customerId, string $title, string $body, array $data = []): int
    {
        if ($customerId <= 0 || setting('mobile.push_enabled') !== '1') {
            return 0;
        }
        $tokens = array_column($this->app->db()->all('SELECT push_token FROM mobile_devices WHERE customer_id = ?', [$customerId]), 'push_token');
        if (!$tokens) {
            return 0;
        }
        $messages = array_map(fn($t) => ['to' => $t, 'title' => $title, 'body' => $body, 'data' => $data, 'sound' => 'default'], $tokens);
        $res = $this->app->http()->request('POST', 'https://exp.host/--/api/v2/push/send',
            ['Content-Type' => 'application/json', 'Accept' => 'application/json'], (string) json_encode($messages, JSON_UNESCAPED_UNICODE));
        $out = (array) (json_decode((string) $res['body'], true)['data'] ?? []);
        // cihazdan kaldırılmış uygulamaların anahtarlarını sil
        foreach ($out as $i => $r) {
            if (($r['details']['error'] ?? '') === 'DeviceNotRegistered' && isset($tokens[$i])) {
                $this->app->db()->delete('mobile_devices', ['push_token' => $tokens[$i]]);
            }
        }
        return count($tokens);
    }
}
