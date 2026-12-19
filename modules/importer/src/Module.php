<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

use Sp\Core\App;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('importer', fn() => new Importer($app));
        $app->queue()->handle('importer.run', fn(array $p, array $s) => $app->container->get('importer')->step($p, $s));
        $app->queue()->handle('importer.images', fn(array $p, array $s) => $app->container->get('importer')->images($p, $s));

        // Zamanı gelen kaynakları başlat (her 5 dakikada bakılır)
        $app->scheduler()->every('importer.schedule', 5, function () use ($app) {
            $db = $app->db();
            foreach ($db->all('SELECT id, schedule_minutes, last_run_at FROM import_sources WHERE active = 1 AND schedule_minutes > 0') as $s) {
                $due = !$s['last_run_at'] || strtotime((string) $s['last_run_at']) <= time() - (int) $s['schedule_minutes'] * 60;
                if ($due) {
                    $app->container->get('importer')->start((int) $s['id'], 'schedule');
                }
            }
        });
        // TCMB döviz kurları (günde bir kez yeterli; hafta sonu yayın yoksa eski kur kalır)
        $app->scheduler()->every('importer.rates', 6 * 60, fn() => Currency::refresh($app));

        $app->events()->on('admin.dashboard.cards', function (array $cards) use ($app) {
            $failed = (int) $app->db()->value("SELECT COUNT(*) FROM import_sources WHERE active = 1 AND last_status LIKE 'Hata:%'");
            if ($failed) {
                $cards[] = ['label' => 'Hatalı ürün aktarımı', 'value' => (string) $failed, 'url' => '/yonetim/aktarim', 'tone' => 'warn', 'hint' => 'Kaynakları kontrol edin', 'order' => 6];
            }
            return $cards;
        });
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/aktarim', ['auth', 'perm:importer.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index'])->name('importer.index');
            $r->post('/yeni', [AdminController::class, 'create']);
            $r->post('/kurlar', [AdminController::class, 'rates']);
            $r->get('/disari-aktar', [AdminController::class, 'export']);
            $r->get('/{id:int}', [AdminController::class, 'edit']);
            $r->post('/{id:int}', [AdminController::class, 'save']);
            $r->post('/{id:int}/analiz', [AdminController::class, 'analyze']);
            $r->post('/{id:int}/dosya', [AdminController::class, 'upload']);
            $r->post('/{id:int}/calistir', [AdminController::class, 'run']);
            $r->post('/{id:int}/sil', [AdminController::class, 'delete']);
            $r->get('/calisma/{id:int}', [AdminController::class, 'runPage']);
            $r->get('/calisma/{id:int}/durum', [AdminController::class, 'runStatus']);
            $r->post('/calisma/{id:int}/durdur', [AdminController::class, 'cancel']);
        });
        $r->group('/api/v1', ['api:catalog:write'], function (Router $r) use ($app) {
            // Örn. tedarikçi yeni dosya yayınladığında dışarıdan tetikleme
            $r->post('/imports/{id:int}/run', function (Request $q) use ($app) {
                if (!$app->container->get('importer')->source((int) $q->param('id'))) {
                    return Response::json(['error' => 'Kaynak bulunamadı.'], 404);
                }
                return Response::json(['data' => ['run_id' => $app->container->get('importer')->start((int) $q->param('id'), 'api')]], 202);
            });
        });
    }

    public function adminMenu(): array
    {
        return [
            ['label' => 'Ürün aktarımı', 'url' => '/yonetim/aktarim', 'icon' => 'upload', 'permission' => 'importer.manage', 'order' => 130, 'group' => 'Katalog'],
        ];
    }
}
