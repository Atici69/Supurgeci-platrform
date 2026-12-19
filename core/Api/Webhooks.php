<?php
declare(strict_types=1);

namespace Sp\Core\Api;

use Sp\Core\Database\Database;
use Sp\Core\Events\EventDispatcher;
use Sp\Core\Queue\JobResult;
use Sp\Core\Queue\Queue;

/**
 * Giden webhook'lar. Panelden bir adres ve olay listesi (ör. "order.created
 * order.paid") tanımlanır. Olay olduğunda kuyruğa bir gönderim işi eklenir;
 * gönderi HMAC-SHA256 imzalıdır: X-Supurgeci-Signature: sha256=<hex>.
 * Yalnızca "dış dünyaya açık" olaylar gönderilir (PUBLIC_EVENTS).
 */
final class Webhooks
{
    public const PUBLIC_EVENTS = [
        'order.created', 'order.paid', 'order.status_changed', 'order.cancelled', 'order.refunded',
        'product.created', 'product.updated', 'product.deleted', 'product.stock_changed',
        'customer.registered', 'return.requested',
    ];

    public function __construct(private Database $db, private Queue $queue)
    {
    }

    public function listen(EventDispatcher $events): void
    {
        $events->onAny(function (string $event, array $payload) {
            if (!in_array($event, self::PUBLIC_EVENTS, true)) {
                return;
            }
            foreach ($this->db->all('SELECT id, events FROM webhooks WHERE active = 1') as $hook) {
                $wanted = preg_split('/\s+/', trim((string) $hook['events'])) ?: [];
                if (in_array('*', $wanted, true) || in_array($event, $wanted, true)) {
                    $this->queue->push('webhook.deliver', ['webhook_id' => (int) $hook['id'], 'event' => $event, 'data' => $payload,
                        'id' => bin2hex(random_bytes(8)), 'time' => date('c')], 0, null, 6);
                }
            }
        });
    }

    /** @param array<string, mixed> $p */
    public function deliver(array $p): JobResult
    {
        $hook = $this->db->first('SELECT * FROM webhooks WHERE id = ? AND active = 1', [(int) $p['webhook_id']]);
        if (!$hook) {
            return JobResult::done('Webhook kapalı veya silinmiş.');
        }
        $url = (string) $hook['url'];
        if (!self::safeUrl($url)) {
            return JobResult::done('Güvensiz adres, gönderilmedi.');
        }
        $body = (string) json_encode(['id' => $p['id'], 'event' => $p['event'], 'time' => $p['time'], 'data' => $p['data']], JSON_UNESCAPED_UNICODE);
        $sig = hash_hmac('sha256', $body, (string) $hook['secret']);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: Supurgeci-Webhook/1.0',
                'X-Supurgeci-Event: ' . $p['event'], 'X-Supurgeci-Signature: sha256=' . $sig]]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $this->db->update('webhooks', ['last_status' => $code ?: 0, 'last_sent_at' => $this->db->now()], ['id' => $hook['id']]);
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException("Webhook yanıtı $code $err");
        }
        return JobResult::done("HTTP $code");
    }

    /** Yerel/özel ağ adreslerine gönderimi engeller (SSRF). */
    public static function safeUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['https', 'http'], true) || empty($parts['host'])) {
            return false;
        }
        $ips = gethostbynamel($parts['host']) ?: [];
        if (!$ips) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }
}
