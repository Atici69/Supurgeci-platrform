<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Response;

/**
 * Yönetim paneli denetleyicilerinin temeli. Tüm modüllerin panel
 * sayfaları bunu genişletir; menü, kullanıcı ve flash mesajları
 * system::layout tarafından çizilir.
 */
abstract class AdminController extends Controller
{
    /** @param array<string, mixed> $data */
    protected function page(string $view, string $title, array $data = []): Response
    {
        $v = $this->app->view();
        $v->resetSections();
        $content = $v->render($view, $data + ['title' => $title]);
        $v->resetSections();
        return Response::html($v->render('system::layout', [
            'title' => $title,
            'content' => $content,
            'menu' => $this->menu(),
            'user' => $this->app->auth()->user(),
            'flash' => $this->app->session()->takeFlash(),
        ]));
    }

    /** @return array<string, list<array<string, mixed>>> grup => öğeler */
    protected function menu(): array
    {
        $items = [];
        foreach ($this->app->modules()->loaded() as $m) {
            foreach ($m->adminMenu() as $item) {
                if (empty($item['permission']) || $this->app->auth()->can($item['permission'])) {
                    $items[] = $item + ['order' => 500, 'group' => 'Mağaza', 'icon' => 'dot'];
                }
            }
        }
        usort($items, fn($a, $b) => $a['order'] <=> $b['order']);
        $grouped = [];
        foreach ($items as $i) {
            $grouped[$i['order'] === 0 ? '' : $i['group']][] = $i;
        }
        // grupların sırası sabit; bilinmeyen gruplar (yeni modüller) sona eklenir
        $rank = array_flip(['', 'Satış', 'Katalog', 'Kampanyalar', 'Müşteri iletişimi', 'Büyüme', 'Entegrasyonlar', 'Vitrin', 'Mağaza', 'Sistem']);
        uksort($grouped, fn($a, $b) => ($rank[$a] ?? 50) <=> ($rank[$b] ?? 50) ?: strcmp((string) $a, (string) $b));
        return $grouped;
    }

    /** @param array<string, mixed> $vars */
    protected function paginate(string $countSql, string $sql, array $vars, int $page, int $per = 25): array
    {
        $total = (int) $this->app->db()->value($countSql, $vars);
        $page = max(1, $page);
        $rows = $this->app->db()->all($sql . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $vars);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'per' => $per];
    }
}
