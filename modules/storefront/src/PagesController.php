<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Support\Activity;
use Sp\Modules\System\AdminController;

final class PagesController extends AdminController
{
    public function index(Request $r): Response
    {
        return $this->page('storefront::admin/pages', 'Sayfalar', ['pages' => $this->app->db()->all('SELECT * FROM pages ORDER BY footer_group, sort, id')]);
    }

    public function form(Request $r): Response
    {
        $id = (int) $r->param('id');
        $p = $id ? $this->app->db()->first('SELECT * FROM pages WHERE id = ?', [$id]) : null;
        return $this->page('storefront::admin/page-form', $p ? $p['title'] : 'Yeni sayfa', ['p' => $p]);
    }

    public function save(Request $r): Response
    {
        $db = $this->app->db();
        $id = $r->int('id');
        if ($r->str('title') === '') {
            return $this->redirect('/yonetim/sayfalar', 'Başlık zorunlu.', 'error');
        }
        $slug = $this->app->container->get('catalog')->uniqueSlug('pages', slugify($r->str('slug') ?: $r->str('title'), 'sayfa'), $id);
        $data = ['title' => mb_substr($r->str('title'), 0, 190), 'slug' => $slug, 'body' => clean_html((string) ($r->post['body'] ?? '')),
            'footer_group' => in_array($r->str('footer_group'), ['kurumsal', 'yardim', ''], true) ? $r->str('footer_group') : '',
            'sort' => $r->int('sort'), 'active' => $r->input('active') ? 1 : 0, 'seo_title' => mb_substr($r->str('seo_title'), 0, 190),
            'seo_description' => mb_substr($r->str('seo_description'), 0, 320), 'updated_at' => $db->now()];
        if ($id) {
            $db->update('pages', $data, ['id' => $id]);
        } else {
            $data['created_at'] = $db->now();
            $id = $db->insert('pages', $data);
        }
        Activity::log('page.save', 'page', $id, ['title' => $data['title']]);
        return $this->redirect('/yonetim/sayfalar', 'Sayfa kaydedildi.');
    }

    public function destroy(Request $r): Response
    {
        $this->app->db()->delete('pages', ['id' => (int) $r->param('id')]);
        return $this->redirect('/yonetim/sayfalar', 'Sayfa silindi.');
    }

    public function faqs(Request $r): Response
    {
        return $this->page('storefront::admin/faqs', 'Sık sorulan sorular', ['faqs' => $this->app->db()->all('SELECT * FROM faqs ORDER BY sort, id')]);
    }

    public function saveFaqs(Request $r): Response
    {
        $db = $this->app->db();
        $db->transaction(function () use ($db, $r) {
            foreach ((array) $r->input('faqs', []) as $id => $f) {
                if (!is_array($f)) {
                    continue;
                }
                $q = trim((string) ($f['question'] ?? ''));
                $row = ['grp' => mb_substr(trim((string) ($f['grp'] ?? 'Genel')), 0, 60), 'question' => mb_substr($q, 0, 255),
                    'answer' => clean_html((string) ($f['answer'] ?? '')), 'sort' => (int) ($f['sort'] ?? 0), 'active' => !empty($f['active']) ? 1 : 0];
                if ($id === 'new') {
                    if ($q !== '') {
                        $db->insert('faqs', $row);
                    }
                } elseif ($q === '') {
                    $db->delete('faqs', ['id' => (int) $id]);
                } else {
                    $db->update('faqs', $row, ['id' => (int) $id]);
                }
            }
        });
        return $this->redirect('/yonetim/sayfalar/sss', 'Sorular kaydedildi.');
    }
}
