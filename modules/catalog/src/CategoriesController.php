<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\Media\MediaController;
use Sp\Modules\Media\MediaException;
use Sp\Modules\System\AdminController;

final class CategoriesController extends AdminController
{
    private function catalog(): Catalog
    {
        return $this->app->container->get('catalog');
    }

    public function index(Request $r): Response
    {
        $counts = [];
        foreach ($this->app->db()->all('SELECT category_id, COUNT(*) AS n FROM products GROUP BY category_id') as $row) {
            $counts[(int) $row['category_id']] = (int) $row['n'];
        }
        return $this->page('catalog::admin/categories', 'Kategoriler', ['all' => $this->catalog()->categories(), 'options' => $this->catalog()->categoryOptions(), 'counts' => $counts]);
    }

    public function form(Request $r): Response
    {
        $id = (int) $r->param('id');
        $c = $id ? $this->app->db()->first('SELECT * FROM categories WHERE id = ?', [$id]) : null;
        if ($id && !$c) {
            return $this->redirect('/yonetim/kategoriler', 'Kategori bulunamadı.', 'error');
        }
        $options = $this->catalog()->categoryOptions();
        if ($c) {
            foreach ($this->catalog()->descendantIds($id) as $d) {
                unset($options[$d]);   // kendisi veya alt kategorisi üst olamaz
            }
        }
        $image = $c && $c['image_id'] ? $this->app->db()->value('SELECT path FROM media WHERE id = ?', [$c['image_id']]) : null;
        return $this->page('catalog::admin/category-form', $c ? $c['name'] : 'Yeni kategori', ['c' => $c, 'options' => $options, 'image' => $image, 'media' => $this->app->container->get('media')]);
    }

    public function save(Request $r): Response
    {
        $db = $this->app->db();
        $id = $r->int('id');
        if ($r->str('name') === '') {
            return $this->redirect($id ? "/yonetim/kategoriler/$id" : '/yonetim/kategoriler/yeni', 'Kategori adı zorunlu.', 'error');
        }
        $parent = $r->int('parent_id');
        if ($id && in_array($parent, $this->catalog()->descendantIds($id), true)) {
            $parent = 0;
        }
        $data = [
            'name' => mb_substr($r->str('name'), 0, 150), 'parent_id' => $parent,
            'slug' => $this->catalog()->uniqueSlug('categories', slugify($r->str('slug') ?: $r->str('name'), 'kategori'), $id),
            'description' => clean_html((string) ($r->post['description'] ?? '')), 'sort' => $r->int('sort'),
            'active' => $r->input('active') ? 1 : 0, 'in_menu' => $r->input('in_menu') ? 1 : 0,
            'seo_title' => mb_substr($r->str('seo_title'), 0, 190), 'seo_description' => mb_substr($r->str('seo_description'), 0, 320),
            'updated_at' => $db->now(),
        ];
        $files = MediaController::normalizeFiles($r->files['image'] ?? []);
        if ($files) {
            try {
                $data['image_id'] = (int) $this->app->container->get('media')->storeUpload($files[0], $this->app->auth()->id(), $data['name'])['id'];
            } catch (MediaException $e) {
                $this->app->session()->flash($e->getMessage(), 'error');
            }
        }
        if ($id) {
            $old = (string) $db->value('SELECT slug FROM categories WHERE id = ?', [$id]);
            $db->update('categories', $data, ['id' => $id]);
            if ($old !== '' && $old !== $data['slug'] && !$db->value('SELECT id FROM redirects WHERE source = ?', ['/kategori/' . $old])) {
                $db->insert('redirects', ['source' => '/kategori/' . $old, 'target' => '/kategori/' . $data['slug'], 'status' => 301, 'hits' => 0, 'created_at' => $db->now()]);
            }
        } else {
            $data['created_at'] = $db->now();
            $id = $db->insert('categories', $data);
        }
        $this->app->events()->dispatch('category.saved', ['id' => $id]);
        Activity::log('category.save', 'category', $id, ['name' => $data['name']]);
        return $this->redirect('/yonetim/kategoriler', 'Kategori kaydedildi.');
    }

    public function destroy(Request $r): Response
    {
        $id = (int) $r->param('id');
        $db = $this->app->db();
        $products = (int) $db->value('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]) + (int) $db->value('SELECT COUNT(*) FROM product_categories WHERE category_id = ?', [$id]);
        $children = (int) $db->value('SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$id]);
        if ($products || $children) {
            return $this->redirect('/yonetim/kategoriler', "Bu kategoride $products ürün ve $children alt kategori var; önce taşıyın.", 'error');
        }
        $slug = (string) $db->value('SELECT slug FROM categories WHERE id = ?', [$id]);
        $db->delete('categories', ['id' => $id]);
        if ($slug !== '') {
            $db->insert('redirects', ['source' => '/kategori/' . $slug, 'target' => '/urunler', 'status' => 301, 'hits' => 0, 'created_at' => $db->now()]);
        }
        $this->app->events()->dispatch('category.saved', ['id' => $id]);
        Activity::log('category.delete', 'category', $id, ['slug' => $slug]);
        return $this->redirect('/yonetim/kategoriler', 'Kategori silindi.');
    }
}
