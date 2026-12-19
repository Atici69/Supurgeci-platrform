<?php
declare(strict_types=1);

namespace Sp\Core\Support;

use Sp\Core\App;

/** Yönetim paneli işlem kaydı: kim, neyi, ne zaman değiştirdi. */
final class Activity
{
    /** @param array<string, mixed> $details */
    public static function log(string $action, string $subjectType = '', int $subjectId = 0, array $details = []): void
    {
        $app = App::get();
        $app->db()->insert('activity_log', [
            'user_id' => $app->auth()->id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'details' => json_encode(\Sp\Core\Log\Logger::mask($details), JSON_UNESCAPED_UNICODE),
            'ip' => (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'cli'),
            'created_at' => $app->db()->now(),
        ]);
    }
}
