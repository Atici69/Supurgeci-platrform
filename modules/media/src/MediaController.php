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
            // boş bırakılan isteğe bağlı dosya alanı hata değildir
            return (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$f];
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

    /* ---------------------------------------------------------------- filigran */

    public function watermark(Request $r): Response
    {
        $media = $this->app->container->get('media');
        $sample = $this->app->db()->tableExists('product_images')
            ? (string) $this->app->db()->value('SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id ORDER BY pi.id DESC LIMIT 1') : '';
        return $this->page('media::watermark', 'Ürün görseli filigranı', ['cfg' => $media->watermark()?->config() ?? Watermark::DEFAULTS,
            'hasImage' => ($media->watermark()?->imagePath() ?? '') !== '', 'custom' => json_decode(setting('media.watermark', ''), true)['media_path'] ?? '',
            'sample' => $sample, 'media' => $media]);
    }

    public function saveWatermark(Request $r): Response
    {
        $old = json_decode(setting('media.watermark', ''), true) ?: [];
        $cfg = ['enabled' => $r->input('enabled') ? 1 : 0, 'position' => isset(Watermark::POSITIONS[$r->str('position')]) ? $r->str('position') : 'bottom-center',
            'width_percent' => max(5, min(80, $r->int('width_percent', 26))), 'opacity' => max(5, min(100, $r->int('opacity', 35))),
            'margin_percent' => max(0, min(20, $r->int('margin_percent', 4))), 'sizes' => ['medium', 'large'], 'media_path' => (string) ($old['media_path'] ?? '')];
        $f = $r->files['image'] ?? null;
        if (is_array($f) && (int) ($f['error'] ?? 4) === UPLOAD_ERR_OK) {
            if ((string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $f['tmp_name']) !== 'image/png') {
                return $this->redirect('/yonetim/medya/filigran', 'Filigran görseli saydam arka planlı PNG olmalı.', 'error');
            }
            try {
                $m = $this->app->container->get('media')->storeUpload($f, $this->app->auth()->id(), 'Filigran');
                $cfg['media_path'] = (string) $m['path'];
            } catch (MediaException $e) {
                return $this->redirect('/yonetim/medya/filigran', $e->getMessage(), 'error');
            }
        }
        if ($r->input('reset_image')) {
            $cfg['media_path'] = '';
        }
        $this->app->settings()->set('media.watermark', json_encode($cfg, JSON_UNESCAPED_UNICODE));
        // yeni ayarla servis yeniden kurulur, eski kopyalar silinir; yenileri sayfalar açıldıkça üretilir
        $media = $this->app->container->get('media');
        $media->setWatermark(Module::watermark($this->app));
        $n = $media->purgeWatermarks();
        Activity::log('media.watermark', 'settings', 0, ['enabled' => $cfg['enabled']]);
        return $this->redirect('/yonetim/medya/filigran', 'Filigran ayarları kaydedildi.' . ($n ? " $n eski kopya silindi." : ''));
    }

    /** Ayarların örnek ürün görselinde nasıl duracağını gösterir (filigran kapalıyken de). */
    public function watermarkPreview(Request $r): Response
    {
        $path = (string) $this->app->db()->value('SELECT m.path FROM product_images pi JOIN media m ON m.id = pi.media_id ORDER BY pi.id DESC LIMIT 1');
        $media = $this->app->container->get('media');
        $src = $path !== '' ? $media->absPath($media->variantPath($path, 'medium')) : '';
        if ($src === '' || !is_file($src)) {
            return new Response('', 404);
        }
        $cfg = $this->app->container->get('media')->watermark()?->config() ?? Watermark::DEFAULTS;
        $w = new Watermark(['enabled' => 1] + $cfg, $this->app->path('themes/' . $this->app->view()->theme() . '/assets/img/watermark.png'));
        $tmp = \Sp\Core\Support\Env::tmpFile('wm', 'webp');
        if (!$w->apply($src, $tmp)) {
            return new Response('', 500);
        }
        $body = (string) file_get_contents($tmp);
        @unlink($tmp);
        return new Response($body, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'no-store']);
    }
}
