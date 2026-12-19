<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Install\Installer;
use Sp\Core\Support\Activity;

final class ModulesController extends AdminController
{
    public function index(Request $r): Response
    {
        $mm = $this->app->modules();
        $states = $mm->states();
        $list = [];
        foreach ($mm->discover() as $slug => $m) {
            $s = $states[$slug] ?? null;
            $list[] = [
                'm' => $m,
                'state' => $s ? ($s['enabled'] ? 'enabled' : 'disabled') : 'available',
                'installed_version' => $s['version'] ?? null,
                'update' => $s && version_compare($m->version, (string) $s['version'], '>'),
                'dependents' => $mm->dependents($slug),
            ];
        }
        return $this->page('system::modules', 'Modüller', ['list' => $list]);
    }

    public function install(Request $r): Response
    {
        return $this->act(fn() => $this->app->modules()->install($r->param('slug'), $this->app), 'module.install', $r->param('slug'), 'Modül kuruldu ve açıldı.');
    }

    public function disable(Request $r): Response
    {
        return $this->act(fn() => $this->app->modules()->disable($r->param('slug'), $this->app), 'module.disable', $r->param('slug'), 'Modül kapatıldı. Verileri korunuyor.');
    }

    public function uninstall(Request $r): Response
    {
        if ($r->str('onay') !== $r->param('slug')) {
            return $this->redirect('/yonetim/moduller', 'Kaldırmak için modülün kısa adını onay kutusuna yazın.', 'error');
        }
        return $this->act(fn() => $this->app->modules()->uninstall($r->param('slug'), $this->app), 'module.uninstall', $r->param('slug'), 'Modül ve tabloları kaldırıldı.');
    }

    public function upgrade(Request $r): Response
    {
        return $this->act(fn() => Installer::upgrade($this->app), 'system.upgrade', 'all', 'Veritabanı güncellemeleri uygulandı.');
    }

    private function act(callable $fn, string $action, string $slug, string $ok): Response
    {
        try {
            $fn();
            Activity::log($action, 'module', 0, ['slug' => $slug]);
            return $this->redirect('/yonetim/moduller', $ok);
        } catch (\Throwable $e) {
            return $this->redirect('/yonetim/moduller', $e->getMessage(), 'error');
        }
    }
}
