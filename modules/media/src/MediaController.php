<?php
declare(strict_types=1);

namespace Sp\Modules\Media;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

final class MediaController extends AdminController
{
    public function index(Request $r): Response
    {
        $p = $this->paginate('SELECT COUNT(*) FROM media', 'SELECT * FROM media ORDER BY id DESC', [], $r->int('sayfa', 1), 48);
        return $this->page('media::index', 'Medya kütüphanesi', $p + ['media' => $this->app->container->get('media')]);
    }

    public function upload(Request $r): Response
    {
        $files = self::normalizeFiles($r->files['files'] ?? []);
        $ok = 0;
        $errors = [];
        foreach ($files as $f) {
            try {
                $m = $this->app->container->get('media')->storeUpload($f, $this->app->auth()->id());
                Activity::log('media.upload', 'media', (int) $m['id']);
                $ok++;
            } catch (MediaException $e) {
                $errors[] = ($f['name'] ?? '') . ': ' . $e->getMessage();
            }
        }
        if ($r->wantsJson()) {
            return Response::json(['uploaded' => $ok, 'errors' => $errors]);
        }
        if ($errors) {
            $this->app->session()->flash(implode(' ', $errors), 'error');
        }
        return $this->redirect('/yonetim/medya', $ok ? "$ok görsel yüklendi." : '', 'success');
    }

    public function delete(Request $r): Response
    {
        $id = (int) $r->param('id');
        // Diğer modüller görselin nerede kullanıldığını bildirir (ör. katalog: ürün görselleri)
        $used = (int) $this->app->events()->filter('media.usage', 0, ['id' => $id]);
        if ($used) {
            return $this->redirect('/yonetim/medya', "Bu görsel $used yerde kullanılıyor; önce oradan kaldırın.", 'error');
        }
        $this->app->container->get('media')->delete($id);
        Activity::log('media.delete', 'media', $id);
        return $this->redirect('/yonetim/medya', 'Görsel silindi.');
    }

    /**
     * PHP'nin çoklu dosya dizisini tekil dosya listesine çevirir.
     * @param array<string, mixed> $f
     * @return list<array<string, mixed>>
     */
    public static function normalizeFiles(array $f): array
    {
        if (!isset($f['name'])) {
            return [];
        }
        if (!is_array($f['name'])) {
            return [$f];
        }
        $out = [];
        foreach (array_keys($f['name']) as $i) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i] ?? 0];
        }
        return $out;
    }
}
