<?php
declare(strict_types=1);

namespace Sp\Core\Log;

/**
 * Yapılandırılmış günlük: storage/logs/<kanal>-YYYY-MM-DD.log, satır başına JSON.
 * Parola, token ve kart bilgisi gibi alanlar otomatik maskelenir.
 */
final class Logger
{
    private const SECRET_KEYS = ['password', 'pass', 'token', 'secret', 'api_key', 'card', 'cvv', 'cvc', 'pan', 'authorization'];

    public function __construct(private string $dir)
    {
    }

    /** @param array<string, mixed> $context */
    public function log(string $level, string $message, array $context = [], string $channel = 'app'): void
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        $line = json_encode([
            'time' => date('c'),
            'level' => $level,
            'message' => $message,
            'context' => self::mask($context),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $channel = preg_replace('/[^a-z0-9_-]/', '', strtolower($channel)) ?: 'app';
        @file_put_contents($this->dir . '/' . $channel . '-' . date('Y-m-d') . '.log', $line . "\n", FILE_APPEND | LOCK_EX);
    }

    public function info(string $m, array $c = [], string $ch = 'app'): void
    {
        $this->log('info', $m, $c, $ch);
    }

    public function warning(string $m, array $c = [], string $ch = 'app'): void
    {
        $this->log('warning', $m, $c, $ch);
    }

    public function error(string $m, array $c = [], string $ch = 'app'): void
    {
        $this->log('error', $m, $c, $ch);
    }

    /** @return list<array<string, mixed>> son N kayıt (yeniden eskiye) */
    public function tail(string $channel = 'app', int $limit = 200): array
    {
        $files = glob($this->dir . '/' . $channel . '-*.log') ?: [];
        rsort($files);
        $out = [];
        foreach ($files as $f) {
            $lines = array_reverse(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
            foreach ($lines as $l) {
                $out[] = (array) json_decode($l, true);
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function mask(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::mask($v);
            } elseif (is_string($k)) {
                foreach (self::SECRET_KEYS as $s) {
                    if (str_contains(strtolower($k), $s)) {
                        $data[$k] = '***';
                        break;
                    }
                }
            }
        }
        return $data;
    }
}
