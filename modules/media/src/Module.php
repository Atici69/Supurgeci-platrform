<?php
declare(strict_types=1);

namespace Sp\Modules\Media;

use Sp\Core\App;
use Sp\Core\Http\Router;
use Sp\Core\Module\Module as BaseModule;

final class Module extends BaseModule
{
    public function register(App $app): void
    {
        $app->container->set('media', fn() => new MediaService($app->db(), $app->path('storage/uploads'), rtrim(url('/storage/uploads'), '/')));
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/medya', ['auth', 'perm:media.manage'], function (Router $r) {
            $r->get('/', [MediaController::class, 'index'])->name('admin.media');
            $r->post('/yukle', [MediaController::class, 'upload']);
            $r->post('/{id:int}/sil', [MediaController::class, 'delete']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Medya', 'url' => '/yonetim/medya', 'icon' => 'image', 'permission' => 'media.manage', 'order' => 150, 'group' => 'Katalog']];
    }
}
