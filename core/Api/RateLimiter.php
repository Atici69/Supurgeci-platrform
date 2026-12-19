<?php
declare(strict_types=1);

namespace Sp\Core\Api;

use Sp\Core\Database\Database;

/** Sabit pencereli hız sınırlayıcı (veritabanında; çok sunuculu kurulumda da tutarlı). */
final class RateLimiter
{
    public function __construct(private Database $db)
    {
    }

    /** @return array{0: bool, 1: int, 2: int} [izin var mı, kalan, sıfırlanmaya kalan saniye] */
    public function hit(string $key, int $max, int $windowSeconds, ?int $now = null): array
    {
        $now ??= time();
        $window = intdiv($now, $windowSeconds) * $windowSeconds;
        $k = substr(hash('sha256', $key), 0, 40);
        $row = $this->db->first('SELECT hits, window_start FROM rate_limits WHERE k = ?', [$k]);
        if (!$row || (int) $row['window_start'] !== $window) {
            if ($row) {
                $this->db->update('rate_limits', ['hits' => 1, 'window_start' => $window], ['k' => $k]);
            } else {
                $this->db->insert('rate_limits', ['k' => $k, 'hits' => 1, 'window_start' => $window]);
            }
            $hits = 1;
        } else {
            $this->db->query('UPDATE rate_limits SET hits = hits + 1 WHERE k = ?', [$k]);
            $hits = (int) $row['hits'] + 1;
        }
        // Eski kayıtları ara sıra temizle
        if (random_int(1, 200) === 1) {
            $this->db->query('DELETE FROM rate_limits WHERE window_start < ?', [$now - 86400]);
        }
        return [$hits <= $max, max(0, $max - $hits), $window + $windowSeconds - $now];
    }
}
