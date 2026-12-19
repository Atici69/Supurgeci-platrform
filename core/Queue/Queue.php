<?php
declare(strict_types=1);

namespace Sp\Core\Queue;

use Sp\Core\Database\Database;
use Throwable;

/**
 * Veritabanı tabanlı iş kuyruğu. Uzun işler (XML aktarımı, görsel indirme,
 * webhook gönderimi, e-posta) web isteğinde değil cron ile çalışır.
 *
 * Bir iş işleyicisi parça parça çalışabilir: kendine verilen $job['state']
 * ile kaldığı yerden devam eder ve
 *   - JobResult::done()           bitti,
 *   - JobResult::continue($state) sırada kalsın, bir sonraki turda devam,
 * döndürür. Hata olursa yeniden denenir (üstel bekleme), en sonunda 'failed'.
 */
final class Queue
{
    /** @var array<string, callable(array<string, mixed>, array<string, mixed>): JobResult> */
    private array $handlers = [];

    public function __construct(private Database $db)
    {
    }

    /** @param callable(array<string, mixed> $payload, array<string, mixed> $state): JobResult $handler */
    public function handle(string $type, callable $handler): void
    {
        $this->handlers[$type] = $handler;
    }

    /** @param array<string, mixed> $payload */
    public function push(string $type, array $payload = [], int $delaySeconds = 0, ?string $uniqueKey = null, int $maxAttempts = 5): int
    {
        if ($uniqueKey !== null) {
            $existing = $this->db->value("SELECT id FROM jobs WHERE unique_key = ? AND status IN ('pending', 'running')", [$uniqueKey]);
            if ($existing) {
                return (int) $existing;
            }
        }
        return $this->db->insert('jobs', [
            'type' => $type,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'state' => '{}',
            'status' => 'pending',
            'attempts' => 0,
            'max_attempts' => $maxAttempts,
            'unique_key' => $uniqueKey,
            'available_at' => date('Y-m-d H:i:s', time() + $delaySeconds),
            'created_at' => $this->db->now(),
            'updated_at' => $this->db->now(),
        ]);
    }

    /**
     * Süre dolana kadar iş çalıştırır.
     * @return array{done: int, continued: int, failed: int}
     */
    public function work(int $maxSeconds = 50, ?string $onlyType = null): array
    {
        $stats = ['done' => 0, 'continued' => 0, 'failed' => 0];
        $deadline = microtime(true) + $maxSeconds;
        // Takılı kalmış işleri kurtar (10 dk'dan uzun 'running')
        $this->db->query("UPDATE jobs SET status = 'pending' WHERE status = 'running' AND updated_at < ?", [date('Y-m-d H:i:s', time() - 600)]);
        while (microtime(true) < $deadline) {
            $job = $this->reserve($onlyType);
            if (!$job) {
                break;
            }
            $handler = $this->handlers[$job['type']] ?? null;
            if (!$handler) {
                $this->fail($job, 'İşleyici kayıtlı değil: ' . $job['type'], final: true);
                $stats['failed']++;
                continue;
            }
            try {
                $result = $handler((array) json_decode((string) $job['payload'], true), (array) json_decode((string) $job['state'], true));
                if ($result->finished) {
                    $this->db->update('jobs', ['status' => 'done', 'state' => json_encode($result->state, JSON_UNESCAPED_UNICODE),
                        'progress' => 100, 'message' => $result->message, 'updated_at' => $this->db->now(), 'finished_at' => $this->db->now()], ['id' => $job['id']]);
                    $stats['done']++;
                } else {
                    $this->db->update('jobs', ['status' => 'pending', 'state' => json_encode($result->state, JSON_UNESCAPED_UNICODE),
                        'progress' => $result->progress, 'message' => $result->message, 'attempts' => 0, 'updated_at' => $this->db->now()], ['id' => $job['id']]);
                    $stats['continued']++;
                }
            } catch (Throwable $e) {
                $this->fail($job, $e->getMessage());
                $stats['failed']++;
            }
        }
        return $stats;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->first('SELECT * FROM jobs WHERE id = ?', [$id]);
    }

    public function retry(int $id): void
    {
        $this->db->update('jobs', ['status' => 'pending', 'attempts' => 0, 'available_at' => $this->db->now(), 'updated_at' => $this->db->now()], ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    private function reserve(?string $onlyType): ?array
    {
        $sql = "SELECT * FROM jobs WHERE status = 'pending' AND available_at <= ?" . ($onlyType ? ' AND type = ?' : '') . ' ORDER BY id LIMIT 1';
        $params = [$this->db->now()];
        if ($onlyType) {
            $params[] = $onlyType;
        }
        $job = $this->db->first($sql, $params);
        if (!$job) {
            return null;
        }
        // İyimser kilit: başka bir cron aynı işi almışsa atla
        $n = $this->db->query("UPDATE jobs SET status = 'running', attempts = attempts + 1, updated_at = ? WHERE id = ? AND status = 'pending'",
            [$this->db->now(), $job['id']])->rowCount();
        return $n === 1 ? $job : $this->reserve($onlyType);
    }

    /** @param array<string, mixed> $job */
    private function fail(array $job, string $error, bool $final = false): void
    {
        $attempts = (int) $job['attempts'] + 1;
        $final = $final || $attempts >= (int) $job['max_attempts'];
        $this->db->update('jobs', [
            'status' => $final ? 'failed' : 'pending',
            'message' => mb_substr($error, 0, 500),
            'available_at' => date('Y-m-d H:i:s', time() + min(3600, 30 * (2 ** $attempts))),
            'updated_at' => $this->db->now(),
        ], ['id' => $job['id']]);
    }
}
