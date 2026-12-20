<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Install\Installer;
use Sp\Core\Support\Activity;

final class SystemController extends AdminController
{
    public function health(Request $r): Response
    {
        $db = $this->app->db();
        $checks = Installer::requirements();
        $disk = \Sp\Core\Support\Env::diskFree($this->app->path('storage'));
        return $this->page('system::health', 'Sistem durumu', [
            'checks' => $checks,
            'info' => [
                'Platform sürümü' => SP_VERSION,
                'PHP' => PHP_VERSION,
                'Veritabanı' => $db->driver() . ' ' . ($db->driver() === 'mysql' ? (string) $db->value('SELECT VERSION()') : ''),
                'Bellek sınırı' => \Sp\Core\Support\Env::ini('memory_limit', '—'),
                'Azami çalışma süresi' => \Sp\Core\Support\Env::ini('max_execution_time', '—') . ' sn',
                'Yükleme sınırı' => \Sp\Core\Support\Env::ini('upload_max_filesize', '—'),
                'Sunucuda kapalı fonksiyonlar' => implode(', ', \Sp\Core\Support\Env::disabledUsed()) ?: 'yok',
                'Boş disk (storage)' => $disk ? round($disk / 1073741824, 1) . ' GB' : '—',
                'Son cron' => $this->app->settings()->get('system.cron_last_run', 'hiç çalışmadı'),
            ],
            'tasks' => $db->all('SELECT * FROM scheduled_tasks ORDER BY name'),
            'scheduled' => $this->app->scheduler()->list(),
            'jobCounts' => $db->all('SELECT status, COUNT(*) AS n FROM jobs GROUP BY status'),
        ]);
    }

    public function jobs(Request $r): Response
    {
        $status = $r->str('durum');
        $where = in_array($status, ['pending', 'running', 'done', 'failed'], true) ? 'WHERE status = :s' : '';
        $vars = $where ? ['s' => $status] : [];
        $p = $this->paginate("SELECT COUNT(*) FROM jobs $where", "SELECT * FROM jobs $where ORDER BY id DESC", $vars, $r->int('sayfa', 1), 50);
        return $this->page('system::jobs', 'Arka plan işleri', $p + ['status' => $status]);
    }

    public function retryJob(Request $r): Response
    {
        $this->app->queue()->retry((int) $r->param('id'));
        Activity::log('job.retry', 'job', (int) $r->param('id'));
        return $this->redirect('/yonetim/sistem/isler', 'İş yeniden sıraya alındı.');
    }

    public function logs(Request $r): Response
    {
        $channel = preg_replace('/[^a-z0-9_-]/', '', $r->str('kanal', 'app')) ?: 'app';
        $channels = array_values(array_unique(array_map(fn($f) => (string) preg_replace('/-\d{4}-\d{2}-\d{2}\.log$/', '', basename($f)),
            glob($this->app->path('storage/logs/*.log')) ?: [])));
        return $this->page('system::logs', 'Sistem kayıtları', ['entries' => $this->app->logger()->tail($channel, 300), 'channel' => $channel, 'channels' => $channels ?: ['app']]);
    }

    public function activity(Request $r): Response
    {
        $p = $this->paginate('SELECT COUNT(*) FROM activity_log',
            'SELECT a.*, u.name AS user_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC', [], $r->int('sayfa', 1), 50);
        return $this->page('system::activity', 'İşlem geçmişi', $p);
    }

    public function redirects(Request $r): Response
    {
        $p = $this->paginate('SELECT COUNT(*) FROM redirects', 'SELECT * FROM redirects ORDER BY id DESC', [], $r->int('sayfa', 1), 50);
        return $this->page('system::redirects', 'Yönlendirmeler (301)', $p);
    }

    public function saveRedirect(Request $r): Response
    {
        $src = '/' . ltrim(trim((string) parse_url($r->str('source'), PHP_URL_PATH) . (($q = parse_url($r->str('source'), PHP_URL_QUERY)) ? "?$q" : '')), '/');
        $target = $r->str('target');
        if ($src === '/' || $target === '' || (preg_match('~^https?://~', $target) && !str_starts_with($target, url('/')))) {
            return $this->redirect('/yonetim/yonlendirmeler', 'Kaynak bir site içi yol, hedef site içi bir adres olmalı.', 'error');
        }
        $db = $this->app->db();
        if ($db->value('SELECT id FROM redirects WHERE source = ?', [$src])) {
            $db->update('redirects', ['target' => $target, 'status' => $r->int('status', 301) === 302 ? 302 : 301], ['source' => $src]);
        } else {
            $db->insert('redirects', ['source' => $src, 'target' => $target, 'status' => $r->int('status', 301) === 302 ? 302 : 301, 'hits' => 0, 'created_at' => $db->now()]);
        }
        Activity::log('redirect.save', 'redirect', 0, ['source' => $src, 'target' => $target]);
        return $this->redirect('/yonetim/yonlendirmeler', 'Yönlendirme kaydedildi.');
    }

    public function deleteRedirect(Request $r): Response
    {
        $this->app->db()->delete('redirects', ['id' => (int) $r->param('id')]);
        return $this->redirect('/yonetim/yonlendirmeler', 'Yönlendirme silindi.');
    }
}
