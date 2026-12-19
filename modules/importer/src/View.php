<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

/** Yönetim ekranları için küçük biçimlendiriciler */
final class View
{
    public const SCHEDULES = [0 => 'Yalnızca elle', 30 => '30 dakikada bir', 60 => 'Saatte bir', 120 => '2 saatte bir', 180 => '3 saatte bir',
        360 => '6 saatte bir', 720 => '12 saatte bir', 1440 => 'Günde bir'];

    public static function every(int $minutes): string
    {
        return match (true) {
            $minutes % 1440 === 0 => ($minutes / 1440 === 1 ? 'gün' : ($minutes / 1440) . ' günde bir'),
            $minutes % 60 === 0 => ($minutes / 60 === 1 ? 'saat' : ($minutes / 60) . ' saatte bir'),
            default => "$minutes dakikada bir",
        };
    }

    public static function status(string $s): string
    {
        return ['queued' => 'Sırada', 'running' => 'Çalışıyor', 'done' => 'Tamamlandı', 'failed' => 'Hata', 'cancelled' => 'Durduruldu'][$s] ?? $s;
    }
}
