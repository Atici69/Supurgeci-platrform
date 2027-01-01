<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        // Eski adreslerden 301 yönlendirme (FriSay'den taşınan SEO adresleri dahil)
        $app->events()->on('http.not_found', function ($value, array $ctx) use ($app) {
            /** @var Request $r */
            $r = $ctx['request'];
            $full = $r->path . ($r->query ? '?' . http_build_query($r->query) : '');
            $row = $app->db()->first('SELECT id, target, status FROM redirects WHERE source = ? OR source = ? LIMIT 1', [$full, $r->path]);
            if (!$row) {
                return $value;
            }
            $app->db()->query('UPDATE redirects SET hits = hits + 1 WHERE id = ?', [$row['id']]);
            return Response::redirect(url((string) $row['target']), (int) $row['status'] ?: 301);
        });

        // Otomatik veritabanı yedeği (varsayılan her gün, son 14 yedek saklanır)
        $app->scheduler()->every('system.backup', 60, function () use ($app) {
            $hours = (int) setting('backup.every_hours', '24');
            if ($hours <= 0) {
                return;
            }
            $b = new \Sp\Core\Support\Backup($app);
            $last = $b->list()[0]['time'] ?? 0;
            if ($last < time() - $hours * 3600 + 300) {
                $b->create(max(1, (int) setting('backup.keep', '14')));
            }
        });

        // Bakım: eski iş ve kayıtları temizle
        $app->scheduler()->every('system.cleanup', 24 * 60, function () use ($app) {
            $app->db()->query("DELETE FROM jobs WHERE status = 'done' AND finished_at < ?", [date('Y-m-d H:i:s', time() - 14 * 86400)]);
            $app->db()->query('DELETE FROM activity_log WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 365 * 86400)]);
            foreach (glob($app->path('storage/logs/*.log')) ?: [] as $f) {
                if (filemtime($f) < time() - 60 * 86400) {
                    @unlink($f);
                }
            }
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->get('/yonetim/giris', [AuthController::class, 'loginForm'])->name('admin.login');
        $r->post('/yonetim/giris', [AuthController::class, 'login'])->middleware('throttle:8,300');
        $r->post('/yonetim/cikis', [AuthController::class, 'logout'])->name('admin.logout');

        $r->group('/yonetim', ['auth'], function (Router $r) {
            $r->get('/', [DashboardController::class, 'index'])->name('admin.dashboard')->middleware('perm:system.dashboard');
            $r->get('/arama', [SearchController::class, 'index'])->name('admin.search');

            $r->group('/moduller', ['perm:system.modules'], function (Router $r) {
                $r->get('/', [ModulesController::class, 'index'])->name('admin.modules');
                $r->post('/{slug}/kur', [ModulesController::class, 'install']);
                $r->post('/{slug}/kapat', [ModulesController::class, 'disable']);
                $r->post('/{slug}/kaldir', [ModulesController::class, 'uninstall']);
                $r->post('/guncelle', [ModulesController::class, 'upgrade']);
            });

            $r->group('/kullanicilar', ['perm:system.users'], function (Router $r) {
                $r->get('/', [UsersController::class, 'index'])->name('admin.users');
                $r->get('/yeni', [UsersController::class, 'create']);
                $r->post('/yeni', [UsersController::class, 'store']);
                $r->get('/{id:int}', [UsersController::class, 'edit']);
                $r->post('/{id:int}', [UsersController::class, 'update']);
                $r->get('/roller', [UsersController::class, 'rolesPage'])->name('admin.roles');
                $r->post('/roller', [UsersController::class, 'saveRoles']);
            });

            $r->get('/ayarlar', [SettingsController::class, 'index'])->name('admin.settings')->middleware('perm:system.settings');
            $r->post('/ayarlar', [SettingsController::class, 'save'])->middleware('perm:system.settings');

            $r->group('/entegrasyonlar', ['perm:system.integrations'], function (Router $r) {
                $r->get('/', [IntegrationsController::class, 'index'])->name('admin.integrations');
                $r->post('/api-anahtari', [IntegrationsController::class, 'createKey']);
                $r->post('/api-anahtari/{id:int}/iptal', [IntegrationsController::class, 'revokeKey']);
                $r->post('/webhook', [IntegrationsController::class, 'createWebhook']);
                $r->post('/webhook/{id:int}/sil', [IntegrationsController::class, 'deleteWebhook']);
            });

            $r->group('/sistem', ['perm:system.logs'], function (Router $r) {
                $r->get('/', [SystemController::class, 'health'])->name('admin.health');
                $r->get('/isler', [SystemController::class, 'jobs'])->name('admin.jobs');
                $r->post('/isler/{id:int}/tekrar', [SystemController::class, 'retryJob']);
                $r->get('/kayitlar', [SystemController::class, 'logs'])->name('admin.logs');
                $r->get('/islem-gecmisi', [SystemController::class, 'activity'])->name('admin.activity');
            });

            $r->group('/yedekler', ['perm:system.backups'], function (Router $r) {
                $r->get('/', [BackupController::class, 'index'])->name('admin.backups');
                $r->post('/', [BackupController::class, 'create'])->middleware('throttle:6,300');
                $r->post('/ayarlar', [BackupController::class, 'settings']);
                $r->get('/indir/{name}', [BackupController::class, 'download']);
                $r->post('/sil/{name}', [BackupController::class, 'delete']);
            });

            $r->group('/yonlendirmeler', ['perm:system.seo'], function (Router $r) {
                $r->get('/', [SystemController::class, 'redirects'])->name('admin.redirects');
                $r->post('/', [SystemController::class, 'saveRedirect']);
                $r->post('/{id:int}/sil', [SystemController::class, 'deleteRedirect']);
            });
        });

        // Sağlık kontrolü (izleme servisleri için, gizli bilgi içermez)
        $r->get('/saglik', function () use ($app): Response {
            try {
                $app->db()->value('SELECT 1');
                $db = true;
            } catch (\Throwable) {
                $db = false;
            }
            return Response::json(['status' => $db ? 'ok' : 'degraded', 'version' => SP_VERSION, 'time' => date('c')], $db ? 200 : 503);
        });
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Panel', 'url' => '/yonetim', 'icon' => 'home', 'permission' => 'system.dashboard', 'order' => 0],
            ['label' => 'Modüller', 'url' => '/yonetim/moduller', 'icon' => 'puzzle', 'permission' => 'system.modules', 'order' => 900, 'group' => 'Sistem'],
            ['label' => 'Kullanıcılar ve roller', 'url' => '/yonetim/kullanicilar', 'icon' => 'users', 'permission' => 'system.users', 'order' => 910, 'group' => 'Sistem'],
            ['label' => 'Ayarlar', 'url' => '/yonetim/ayarlar', 'icon' => 'settings', 'permission' => 'system.settings', 'order' => 920, 'group' => 'Sistem'],
            ['label' => 'API ve webhook', 'url' => '/yonetim/entegrasyonlar', 'icon' => 'plug', 'permission' => 'system.integrations', 'order' => 930, 'group' => 'Sistem'],
            ['label' => 'Yönlendirmeler', 'url' => '/yonetim/yonlendirmeler', 'icon' => 'redirect', 'permission' => 'system.seo', 'order' => 940, 'group' => 'Sistem'],
            ['label' => 'Yedekler', 'url' => '/yonetim/yedekler', 'icon' => 'upload', 'permission' => 'system.backups', 'order' => 945, 'group' => 'Sistem'],
            ['label' => 'Sistem durumu', 'url' => '/yonetim/sistem', 'icon' => 'activity', 'permission' => 'system.logs', 'order' => 950, 'group' => 'Sistem'],
        ];
    }
}
