<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Core\Support\Backup;

final class BackupController extends AdminController
{
    private function b(): Backup
    {
        return new Backup($this->app);
    }

    public function index(Request $r): Response
    {
        return $this->page('system::backups', 'Yedekler', ['rows' => $this->b()->list(), 'every' => (int) setting('backup.every_hours', '24'),
            'keep' => (int) setting('backup.keep', '14')]);
    }

    public function create(Request $r): Response
    {
        try {
            $name = $this->b()->create(max(1, (int) setting('backup.keep', '14')));
        } catch (\Throwable $e) {
            $this->app->logger()->error('Yedek alınamadı: ' . $e->getMessage());
            return $this->redirect('/yonetim/yedekler', 'Yedek alınamadı: ' . $e->getMessage(), 'error');
        }
        Activity::log('backup.created', 'backups', 0, ['file' => $name]);
        return $this->redirect('/yonetim/yedekler', 'Yedek alındı.');
    }

    public function settings(Request $r): Response
    {
        $this->app->settings()->set('backup.every_hours', (string) max(0, min(168, $r->int('every_hours', 24))));
        $this->app->settings()->set('backup.keep', (string) max(1, min(90, $r->int('keep', 14))));
        return $this->redirect('/yonetim/yedekler', 'Yedekleme ayarları kaydedildi.');
    }

    public function download(Request $r): Response
    {
        $p = $this->b()->path((string) $r->param('name'));
        if (!$p) {
            return $this->redirect('/yonetim/yedekler', 'Yedek bulunamadı.', 'error');
        }
        Activity::log('backup.downloaded', 'backups', 0, ['file' => basename($p)]);
        return new Response((string) file_get_contents($p), 200, ['Content-Type' => 'application/gzip', 'Content-Disposition' => 'attachment; filename="' . basename($p) . '"',
            'Cache-Control' => 'no-store']);
    }

    public function delete(Request $r): Response
    {
        $ok = $this->b()->delete((string) $r->param('name'));
        return $this->redirect('/yonetim/yedekler', $ok ? 'Yedek silindi.' : 'Yedek bulunamadı.', $ok ? 'success' : 'error');
    }
}
