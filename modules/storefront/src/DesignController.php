<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Database\Schema;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Media\MediaController;
use Sp\Modules\Media\MediaException;
use Sp\Modules\System\AdminController;

/** Ana sayfa bölüm düzenleyicisi ve slider/banner yönetimi. */
final class DesignController extends AdminController
{
    /** @return array<string, string> */
    private function sectionTypes(): array
    {
        return (array) $this->app->events()->filter('storefront.section_types', self::SECTION_TYPES);
    }

    public const SECTION_TYPES = [
        'hero' => 'Ana slider (büyük kampanya görselleri + yan bannerlar)',
        'trust' => 'Hizmet şeridi (kargo, değişim, garanti, destek)',
        'categories' => 'Kategori vitrini',
        'secondhand' => 'Robotunu sat / ikinci el bandı',
        'products' => 'Ürün vitrini (sekmeli veya tek liste)',
        'banners' => 'Kampanya bannerları',
        'brands' => 'Marka şeridi',
        'why' => 'Neden Süpürgeci?',
        'faq' => 'Sık sorulan sorular',
        'newsletter' => 'E-bülten',
    ];
    public const POSITIONS = ['hero' => 'Ana slider (1750×750, 7:3)', 'side' => 'Slider yanı (1750×750, 7:3)', 'campaign' => 'Kampanya bandı (1750×750, 7:3)'];

    public function index(Request $r): Response
    {
        $db = $this->app->db();
        $this->fillMobileImages();
        return $this->page('storefront::admin/design', 'Ana sayfa ve slider', [
            'sections' => $db->all('SELECT * FROM home_sections ORDER BY sort, id'),
            'sliders' => $db->all('SELECT s.*, m.path AS image FROM sliders s LEFT JOIN media m ON m.id = s.media_id ORDER BY s.position, s.sort, s.id'),
            'types' => $this->sectionTypes(), 'positions' => self::POSITIONS, 'media' => $this->app->container->get('media'),
        ]);
    }

    private ?bool $mobileAuto = null;

    /** Veritabanı güncellemesi uygulanmadan yeni dosyalar yüklendiyse sütun henüz yoktur: o durumda özellik atlanır. */
    private function hasMobileAuto(): bool
    {
        if ($this->mobileAuto === null) {
            try {
                $this->mobileAuto = (new Schema($this->app->db()))->hasColumn('sliders', 'mobile_auto');
            } catch (\Throwable) {
                $this->mobileAuto = false;
            }
        }
        return $this->mobileAuto;
    }

    /**
     * Mobil görseli olmayan sliderlar için (ör. güncellemeden önce eklenenler) kare sürümü hazırla.
     * Bir görsel hatası bu ekranı asla açılmaz hâle getirmez: hata günlüğe yazılır, ekran açılır.
     */
    private function fillMobileImages(): void
    {
        if (!$this->hasMobileAuto()) {
            return;
        }
        $db = $this->app->db();
        try {
            $rows = $db->all('SELECT id, media_id FROM sliders WHERE media_id > 0 AND mobile_media_id = 0 AND mobile_auto = 0 ORDER BY id LIMIT 4');
        } catch (\Throwable $e) {
            $this->app->logger()->log('error', 'Slider mobil görsel listesi okunamadı', ['error' => $e->getMessage()], 'media');
            return;
        }
        foreach ($rows as $s) {
            // önce işaretle: üretim yarıda kesilse (bellek, süre) bir sonraki açılışta aynı görsel yeniden denenmez
            $db->update('sliders', ['mobile_auto' => 1], ['id' => $s['id']]);
            try {
                $mb = $this->app->container->get('media')->mobileBanner((int) $s['media_id'], (int) $this->app->auth()->id());
                if ($mb) {
                    $db->update('sliders', ['mobile_media_id' => (int) $mb['id']], ['id' => $s['id']]);
                }
            } catch (\Throwable $e) {
                $this->app->logger()->log('error', 'Slider mobil görseli hazırlanamadı', ['slider' => $s['id'], 'error' => $e->getMessage()], 'media');
            }
        }
        // eski ölçüyle (kare) hazırlanmış otomatik telefon görsellerini yeni ölçüyle yenile
        try {
            $old = $db->all("SELECT s.id, s.media_id FROM sliders s JOIN media mm ON mm.id = s.mobile_media_id
                WHERE s.mobile_auto = 1 AND s.position = 'hero' AND s.media_id > 0 AND mm.height <> ? ORDER BY s.id LIMIT 4", [\Sp\Modules\Media\MobileBanner::H]);
        } catch (\Throwable) {
            return;
        }
        foreach ($old as $s) {
            try {
                $mb = $this->app->container->get('media')->mobileBanner((int) $s['media_id'], (int) $this->app->auth()->id());
            } catch (\Throwable) {
                $mb = null;
            }
            // olmazsa eski görsel kalır ve bir daha denenmez
            $db->update('sliders', $mb ? ['mobile_media_id' => (int) $mb['id']] : ['mobile_auto' => 0], ['id' => $s['id']]);
        }
    }

    public function saveSections(Request $r): Response
    {
        $db = $this->app->db();
        foreach ((array) $r->input('sections', []) as $id => $s) {
            if (!is_array($s)) {
                continue;
            }
            $row = $db->first('SELECT * FROM home_sections WHERE id = ?', [(int) $id]);
            if (!$row) {
                continue;
            }
            $config = json_decode((string) $row['config'], true) ?: [];
            if (isset($s['limit'])) {
                $config['limit'] = max(1, min(24, (int) $s['limit']));
            }
            $db->update('home_sections', ['title' => mb_substr(trim((string) ($s['title'] ?? $row['title'])), 0, 150), 'sort' => (int) ($s['sort'] ?? 0),
                'active' => !empty($s['active']) ? 1 : 0, 'config' => json_encode($config, JSON_UNESCAPED_UNICODE)], ['id' => (int) $id]);
        }
        if ($type = $r->str('add_type')) {
            if (isset($this->sectionTypes()[$type])) {
                $db->insert('home_sections', ['type' => $type, 'title' => $this->sectionTypes()[$type], 'config' => '{}',
                    'sort' => (int) $db->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM home_sections'), 'active' => 1]);
            }
        }
        if ($del = $r->int('delete_section')) {
            $db->delete('home_sections', ['id' => $del]);
        }
        $this->app->cache()->flush('storefront.');
        Activity::log('storefront.sections', 'home_sections');
        return $this->redirect('/yonetim/vitrin', 'Ana sayfa düzeni kaydedildi.');
    }

    public function sliderForm(Request $r): Response
    {
        $id = (int) $r->param('id');
        $s = $id ? $this->app->db()->first('SELECT s.*, m.path AS image, mm.path AS mobile_image FROM sliders s LEFT JOIN media m ON m.id = s.media_id LEFT JOIN media mm ON mm.id = s.mobile_media_id WHERE s.id = ?', [$id]) : null;
        return $this->page('storefront::admin/slider-form', $s ? 'Slider: ' . ($s['title'] ?: '#' . $id) : 'Yeni slider / banner',
            ['s' => $s, 'positions' => self::POSITIONS, 'media' => $this->app->container->get('media')]);
    }

    public function saveSlider(Request $r): Response
    {
        $db = $this->app->db();
        $id = $r->int('id');
        $link = $r->str('link');
        if ($link !== '' && !str_starts_with($link, '/') && !str_starts_with($link, url('/'))) {
            return $this->redirect($id ? "/yonetim/vitrin/slider/$id" : '/yonetim/vitrin/slider/yeni', 'Bağlantı site içi bir adres olmalı (ör. /kategori/robot-supurge).', 'error');
        }
        $data = [
            'position' => array_key_exists($r->str('position'), self::POSITIONS) ? $r->str('position') : 'hero',
            'title' => mb_substr($r->str('title'), 0, 150), 'subtitle' => mb_substr($r->str('subtitle'), 0, 255),
            'button_text' => mb_substr($r->str('button_text'), 0, 60), 'link' => $link,
            'theme' => $r->str('theme') === 'light' ? 'light' : 'dark', 'show_text' => $r->input('show_text') ? 1 : 0, 'sort' => $r->int('sort'), 'active' => $r->input('active') ? 1 : 0,
            'starts_at' => $r->str('starts_at') !== '' ? date('Y-m-d H:i:s', (int) strtotime($r->str('starts_at'))) : null,
            'ends_at' => $r->str('ends_at') !== '' ? date('Y-m-d H:i:s', (int) strtotime($r->str('ends_at'))) : null,
            'updated_at' => $db->now(),
        ];
        $uploaded = [];
        foreach (['image' => 'media_id', 'mobile_image' => 'mobile_media_id'] as $field => $col) {
            $files = MediaController::normalizeFiles($r->files[$field] ?? []);
            if ($files) {
                try {
                    $data[$col] = (int) $this->app->container->get('media')->storeUpload($files[0], $this->app->auth()->id(), $data['title'])['id'];
                    $uploaded[$col] = true;
                } catch (MediaException $e) {
                    $this->app->session()->flash($e->getMessage(), 'error');
                }
            }
        }
        // Mobil görsel: elle yüklenen önceliklidir; yoksa masaüstü görselinden kendiliğinden hazırlanır
        // ve masaüstü görseli değiştiğinde yenilenir. Hazırlanamazsa slider yine kaydedilir.
        if ($this->hasMobileAuto()) {
            try {
                $old = $id ? $db->first('SELECT media_id, mobile_media_id, mobile_auto FROM sliders WHERE id = ?', [$id]) : null;
                if (isset($uploaded['mobile_media_id'])) {
                    $data['mobile_auto'] = 0;
                } else {
                    $reset = (bool) $r->input('mobile_reset');
                    $noMobile = !$old || !(int) $old['mobile_media_id'];
                    $autoStale = $old && (int) $old['mobile_auto'] && isset($uploaded['media_id']);
                    $desktop = (int) ($data['media_id'] ?? ($old['media_id'] ?? 0));
                    if ($desktop && ($reset || $noMobile || $autoStale)) {
                        $mb = $this->app->container->get('media')->mobileBanner($desktop, (int) $this->app->auth()->id());
                        if ($mb) {
                            $data['mobile_media_id'] = (int) $mb['id'];
                            $data['mobile_auto'] = 1;
                        } elseif ($autoStale || $reset) {
                            $data['mobile_media_id'] = 0;
                            $data['mobile_auto'] = 0;
                        }
                    }
                }
            } catch (\Throwable $e) {
                $this->app->logger()->log('error', 'Slider mobil görseli hazırlanamadı', ['error' => $e->getMessage()], 'media');
            }
        }
        if ($data['title'] === '') {
            return $this->redirect($id ? "/yonetim/vitrin/slider/$id" : '/yonetim/vitrin/slider/yeni', 'Başlık gerekli: görselde yazı olsa bile arama motorları ve ekran okuyucular için kullanılır.', 'error');
        }
        if (!$id && empty($data['media_id'])) {
            return $this->redirect('/yonetim/vitrin/slider/yeni', 'Slider için gerçek bir kampanya/ürün fotoğrafı yükleyin.', 'error');
        }
        if ($id) {
            $db->update('sliders', $data, ['id' => $id]);
        } else {
            $data['created_at'] = $db->now();
            $id = $db->insert('sliders', $data);
        }
        Activity::log('storefront.slider', 'slider', $id, ['title' => $data['title']]);
        return $this->redirect('/yonetim/vitrin', 'Slider kaydedildi.');
    }

    /** Süpürgeci'nin hazır kampanya görsellerini ana slidera ekler (zaten ekli olanları atlar). */
    public function installSliderSet(Request $r): Response
    {
        $res = (new SliderSet($this->app))->install((int) $this->app->auth()->id());
        Activity::log('storefront.slider.set', 'slider', 0, $res);
        $parts = [];
        if ($res['added']) {
            $parts[] = $res['added'] . ' kampanya görseli eklendi';
        }
        if ($res['moved']) {
            $parts[] = $res['moved'] . ' görselin yeri düzeltildi';
        }
        $msg = $parts ? implode(', ', $parts) . ': ana slider 4, slider yanı 2, kampanya bandı 2 görsel.' : 'Hazır set zaten yerinde.';
        if ($res['errors']) {
            $msg .= ' Eklenemeyenler: ' . implode('; ', $res['errors']);
        }
        return $this->redirect('/yonetim/vitrin', $msg);
    }

    public function deleteSlider(Request $r): Response
    {
        $this->app->db()->delete('sliders', ['id' => (int) $r->param('id')]);
        Activity::log('storefront.slider.delete', 'slider', (int) $r->param('id'));
        return $this->redirect('/yonetim/vitrin', 'Slider silindi.');
    }
}
