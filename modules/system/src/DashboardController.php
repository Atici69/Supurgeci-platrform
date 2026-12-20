<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

final class DashboardController extends AdminController
{
    public function index(Request $r): Response
    {
        // Modüller kendi kartlarını ekler: events()->filter('admin.dashboard.cards', [])
        $cards = (array) $this->app->events()->filter('admin.dashboard.cards', []);
        usort($cards, fn($a, $b) => ($a['order'] ?? 50) <=> ($b['order'] ?? 50));
        $warnings = (array) $this->app->events()->filter('admin.dashboard.warnings', $this->systemWarnings());
        return $this->page('system::dashboard', 'Panel', [
            'cards' => $cards,
            'warnings' => $warnings,
            'activity' => $this->app->db()->all('SELECT a.*, u.name AS user_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8'),
        ]);
    }

    /** @return list<array{level: string, message: string, url?: string}> */
    private function systemWarnings(): array
    {
        $w = [];
        $last = $this->app->settings()->get('system.cron_last_run');
        if ($last === '' || strtotime($last) < time() - 3600) {
            $w[] = ['level' => 'warning', 'message' => 'Zamanlanmış görev (cron) son 1 saatte çalışmadı. XML aktarımı ve e-postalar bekliyor olabilir.', 'url' => '/yonetim/sistem'];
        }
        $failed = (int) $this->app->db()->value("SELECT COUNT(*) FROM jobs WHERE status = 'failed'");
        if ($failed) {
            $w[] = ['level' => 'error', 'message' => "$failed arka plan işi başarısız oldu.", 'url' => '/yonetim/sistem/isler?durum=failed'];
        }
        try {
            $pending = $this->app->modules()->pendingUpdates();
        } catch (\Throwable) {
            $pending = [];
        }
        if ($pending) {
            $w[] = ['level' => 'error', 'message' => 'Veritabanı güncellemesi bekliyor (' . implode(', ', $pending) . '). Sistem › Modüller ekranında "Veritabanı güncellemelerini uygula"ya basın; yoksa bazı ekranlar hata verebilir.', 'url' => '/yonetim/moduller'];
        }
        if ($this->app->config->get('app.debug')) {
            $w[] = ['level' => 'warning', 'message' => 'Hata ayıklama modu açık. Canlıda kapatılmalı (config/config.php › app.debug).'];
        }
        return $w;
    }
}
