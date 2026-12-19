<?php
declare(strict_types=1);

namespace Sp\Core\Queue;

use Sp\Core\Database\Database;

/**
 * Zamanlanmış görevler. cPanel'de tek bir cron (her 5 dk) cron.php'yi
 * çağırır; Scheduler vadesi gelen görevleri kuyruğa ekler, ardından kuyruk
 * çalışır. Görevler modüllerce kaydedilir:
 *   $scheduler->every('xml-hub.sync', 30, fn() => $queue->push('xml.sync', ...));
 */
final class Scheduler
{
    /** @var array<string, array{minutes: int, run: callable}> */
    private array $tasks = [];

    public function __construct(private Database $db)
    {
    }

    public function every(string $name, int $minutes, callable $run): void
    {
        $this->tasks[$name] = ['minutes' => max(1, $minutes), 'run' => $run];
    }

    /** @return list<string> çalışan görev adları */
    public function runDue(?int $now = null): array
    {
        $now ??= time();
        $ran = [];
        foreach ($this->tasks as $name => $t) {
            $last = $this->db->value('SELECT last_run_at FROM scheduled_tasks WHERE name = ?', [$name]);
            if ($last !== null && strtotime((string) $last) + $t['minutes'] * 60 > $now) {
                continue;
            }
            $stamp = date('Y-m-d H:i:s', $now);
            if ($last === null) {
                $this->db->insert('scheduled_tasks', ['name' => $name, 'last_run_at' => $stamp, 'last_status' => 'running']);
            } else {
                $this->db->update('scheduled_tasks', ['last_run_at' => $stamp, 'last_status' => 'running'], ['name' => $name]);
            }
            try {
                ($t['run'])();
                $this->db->update('scheduled_tasks', ['last_status' => 'ok'], ['name' => $name]);
            } catch (\Throwable $e) {
                $this->db->update('scheduled_tasks', ['last_status' => 'hata: ' . mb_substr($e->getMessage(), 0, 200)], ['name' => $name]);
            }
            $ran[] = $name;
        }
        return $ran;
    }

    /** @return array<string, int> görev adı => dakika */
    public function list(): array
    {
        return array_map(fn($t) => $t['minutes'], $this->tasks);
    }
}
