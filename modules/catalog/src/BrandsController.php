<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Media\MediaController;
use Sp\Modules\Media\MediaException;
use Sp\Modules\System\AdminController;

final class BrandsController extends AdminController
{
    public function index(Request $r): Response
    {
        $brands = $this->app->db()->all('SELECT b.*, m.path AS logo, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count
            FROM brands b LEFT JOIN media m ON m.id = b.logo_id ORDER BY b.sort, b.name');
        return $this->page('catalog::admin/brands', 'Markalar', ['brands' => $brands, 'media' => $this->app->container->get('media')]);
    }

    public function form(Request $r): Response
    {
        $id = (int) $r->param('id');
        $b = $id ? $this->app->db()->first('SELECT b.*, m.path AS logo, c.path AS card_image FROM brands b LEFT JOIN media m ON m.id = b.logo_id LEFT JOIN media c ON c.id = b.card_image_id WHERE b.id = ?', [$id]) : null;
        if ($id && !$b) {
            return $this->redirect('/yonetim/markalar', 'Marka bulunamadı.', 'error');
        }
        return $this->page('catalog::admin/brand-form', $b ? $b['name'] : 'Yeni marka', ['b' => $b, 'media' => $this->app->container->get('media')]);
    }

    public function save(Request $r): Response
    {
        $db = $this->app->db();
        $id = $r->int('id');
        if ($r->str('name') === '') {
            return $this->redirect('/yonetim/markalar', 'Marka adı zorunlu.', 'error');
        }
        $catalog = $this->app->container->get('catalog');
        $data = [
            'name' => mb_substr($r->str('name'), 0, 120), 'slug' => $catalog->uniqueSlug('brands', slugify($r->str('slug') ?: $r->str('name'), 'marka'), $id),
            'description' => clean_html((string) ($r->post['description'] ?? '')), 'active' => $r->input('active') ? 1 : 0,
            'featured' => $r->input('featured') ? 1 : 0, 'sort' => $r->int('sort'),
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $r->str('color')) ? strtolower($r->str('color')) : '',
            'seo_title' => mb_substr($r->str('seo_title'), 0, 190), 'seo_description' => mb_substr($r->str('seo_description'), 0, 320), 'updated_at' => $db->now(),
        ];
        foreach (['logo' => 'logo_id', 'card_image' => 'card_image_id'] as $field => $col) {
            $files = MediaController::normalizeFiles($r->files[$field] ?? []);
            if ($files) {
                try {
                    $data[$col] = (int) $this->app->container->get('media')->storeUpload($files[0], $this->app->auth()->id(), $data['name'])['id'];
                } catch (MediaException $e) {
                    $this->app->session()->flash($e->getMessage(), 'error');
                }
            }
        }
        if ($r->input('remove_card_image')) {
            $data['card_image_id'] = 0;
        }
        if ($id) {
            $db->update('brands', $data, ['id' => $id]);
        } else {
            $data['created_at'] = $db->now();
            $id = $db->insert('brands', $data);
        }
        $this->app->events()->dispatch('brand.saved', ['id' => $id]);
        Activity::log('brand.save', 'brand', $id, ['name' => $data['name']]);
        return $this->redirect('/yonetim/markalar', 'Marka kaydedildi.');
    }

    public function destroy(Request $r): Response
    {
        $id = (int) $r->param('id');
        $n = (int) $this->app->db()->value('SELECT COUNT(*) FROM products WHERE brand_id = ?', [$id]);
        if ($n) {
            return $this->redirect('/yonetim/markalar', "Bu markada $n ürün var; önce ürünleri başka markaya taşıyın.", 'error');
        }
        $this->app->db()->delete('brands', ['id' => $id]);
        $this->app->events()->dispatch('brand.saved', ['id' => $id]);
        Activity::log('brand.delete', 'brand', $id);
        return $this->redirect('/yonetim/markalar', 'Marka silindi.');
    }
}
