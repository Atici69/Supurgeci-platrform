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
        $app->container->set('media', function () use ($app) {
            $m = new MediaService($app->db(), $app->path('storage/uploads'), rtrim(url('/storage/uploads'), '/'));
            $m->setWatermark(self::watermark($app));
            return $m;
        });
    }

    /** Filigran ayarları: panelden kaydedilir; görsel yoksa temanın watermark.png dosyası. */
    public static function watermark(App $app): Watermark
    {
        $cfg = json_decode(setting('media.watermark', ''), true);
        $cfg = is_array($cfg) ? $cfg : [];
        if (!empty($cfg['media_path'])) {
            $cfg['image'] = $app->path('storage/uploads/' . ltrim((string) $cfg['media_path'], '/'));
        }
        return new Watermark($cfg, $app->path('themes/' . $app->view()->theme() . '/assets/img/watermark.png'));
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/medya', ['auth', 'perm:media.manage'], function (Router $r) {
            $r->get('/', [MediaController::class, 'index'])->name('admin.media');
            $r->get('/filigran', [MediaController::class, 'watermark']);
            $r->post('/filigran', [MediaController::class, 'saveWatermark']);
            $r->get('/filigran/onizleme', [MediaController::class, 'watermarkPreview']);
            $r->post('/yukle', [MediaController::class, 'upload']);
            $r->post('/{id:int}/sil', [MediaController::class, 'delete']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Medya', 'url' => '/yonetim/medya', 'icon' => 'image', 'permission' => 'media.manage', 'order' => 150, 'group' => 'Katalog']];
    }
}
