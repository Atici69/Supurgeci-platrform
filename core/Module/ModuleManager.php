<?php
declare(strict_types=1);

namespace Sp\Core\Module;

use Sp\Core\App;
use Sp\Core\Database\Database;
use Sp\Core\Database\Migrator;

/**
 * Modülleri bulur, kurar, günceller, açar/kapatır ve kaldırır.
 * Durum `modules` tablosunda tutulur: slug, version, enabled.
 */
final class ModuleManager
{
    /** @var array<string, Manifest>|null */
    private ?array $manifests = null;
    /** @var array<string, Module> açık ve yüklenmiş modüller */
    private array $loaded = [];

    public function __construct(private string $dir, private Database $db, private Migrator $migrator)
    {
    }

    /** @return array<string, Manifest> diskteki tüm modüller */
    public function discover(): array
    {
        if ($this->manifests === null) {
            $this->manifests = [];
            foreach (glob($this->dir . '/*/module.json') ?: [] as $file) {
                $m = Manifest::fromFile($file);
                $this->manifests[$m->slug] = $m;
            }
            ksort($this->manifests);
        }
        return $this->manifests;
    }

    /** @return array<string, array<string, mixed>> veritabanındaki durum */
    public function states(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT * FROM modules') as $r) {
            $out[(string) $r['slug']] = $r;
        }
        return $out;
    }

    public function isEnabled(string $slug): bool
    {
        return (bool) ($this->states()[$slug]['enabled'] ?? false);
    }

    /** @return list<string> kurulum için bağımlılık sırası (önce bağımlı olunanlar) */
    public function order(array $slugs): array
    {
        $all = $this->discover();
        $out = [];
        $visiting = [];
        $visit = function (string $s) use (&$visit, &$out, &$visiting, $all) {
            if (in_array($s, $out, true)) {
                return;
            }
            if (isset($visiting[$s])) {
                throw new \RuntimeException("Döngüsel modül bağımlılığı: $s");
            }
            if (!isset($all[$s])) {
                throw new \RuntimeException("Modül bulunamadı: $s");
            }
            $visiting[$s] = true;
            foreach (array_keys($all[$s]->modules) as $dep) {
                $visit($dep);
            }
            unset($visiting[$s]);
            $out[] = $s;
        };
        foreach ($slugs as $s) {
            $visit($s);
        }
        return $out;
    }

    /** Kurar (gerekirse bağımlılıklarını da) ve açar. */
    public function install(string $slug, App $app): void
    {
        foreach ($this->order([$slug]) as $s) {
            $state = $this->states()[$s] ?? null;
            if ($state && $state['enabled']) {
                continue;
            }
            $m = $this->discover()[$s];
            $this->assertCompatible($m);
            $this->migrator->migrate('module:' . $s, $this->dir . '/' . $s . '/migrations');
            $module = $this->instantiate($m);
            if (!$state) {
                $this->db->insert('modules', ['slug' => $s, 'version' => $m->version, 'enabled' => 1, 'installed_at' => $this->db->now(), 'updated_at' => $this->db->now()]);
            } else {
                $this->db->update('modules', ['enabled' => 1, 'version' => $m->version, 'updated_at' => $this->db->now()], ['slug' => $s]);
            }
            $this->syncPermissions($m);
            $module->register($app);
            $this->loaded[$s] = $module;
            if (!$state) {
                $module->install($app);
            }
            $app->events()->dispatch('module.installed', ['slug' => $s, 'version' => $m->version]);
        }
    }

    public function disable(string $slug, App $app): void
    {
        $m = $this->discover()[$slug] ?? throw new \RuntimeException("Modül bulunamadı: $slug");
        if ($m->required) {
            throw new \RuntimeException("{$m->name} zorunlu modüldür, kapatılamaz.");
        }
        $dependents = $this->dependents($slug);
        if ($dependents) {
            throw new \RuntimeException("{$m->name} kapatılamaz; şu açık modüller ona bağlı: " . implode(', ', $dependents));
        }
        $this->db->update('modules', ['enabled' => 0, 'updated_at' => $this->db->now()], ['slug' => $slug]);
        unset($this->loaded[$slug]);
        $app->events()->dispatch('module.disabled', ['slug' => $slug]);
    }

    /** Kapatır, tablolarını geri alır ve kaydını siler. Veri silindiği için onay gerektirir (panelde). */
    public function uninstall(string $slug, App $app): void
    {
        $m = $this->discover()[$slug] ?? throw new \RuntimeException("Modül bulunamadı: $slug");
        if ($this->isEnabled($slug)) {
            $this->disable($slug, $app);
        }
        $this->instantiate($m)->uninstall($app);
        $this->migrator->rollbackScope('module:' . $slug, $this->dir . '/' . $slug . '/migrations');
        $this->db->delete('modules', ['slug' => $slug]);
        $app->events()->dispatch('module.uninstalled', ['slug' => $slug]);
    }

    /**
     * Diskteki sürümü kurulu sürümden yeni olan açık modülleri günceller.
     * @return array<string, string> slug => eski sürüm
     */
    /** Dosyaları güncellenmiş ama veritabanı güncellemesi uygulanmamış etkin modüller. @return list<string> */
    public function pendingUpdates(): array
    {
        $out = [];
        $all = $this->discover();
        foreach ($this->states() as $slug => $s) {
            if (!(bool) $s['enabled'] || !isset($all[$slug])) {
                continue;
            }
            if (version_compare($all[$slug]->version, (string) $s['version'], '>')
                || $this->migrator->pending('module:' . $slug, $this->dir . '/' . $slug . '/migrations')) {
                $out[] = $slug;
            }
        }
        return $out;
    }

    public function upgradeAll(App $app): array
    {
        $done = [];
        $states = $this->states();
        foreach ($this->order(array_keys(array_filter($states, fn($s) => (bool) $s['enabled']))) as $slug) {
            $m = $this->discover()[$slug] ?? null;
            if (!$m) {
                continue;
            }
            $from = (string) $states[$slug]['version'];
            $pending = $this->migrator->pending('module:' . $slug, $this->dir . '/' . $slug . '/migrations');
            if (version_compare($m->version, $from, '<=') && !$pending) {
                continue;
            }
            $this->assertCompatible($m);
            $this->migrator->migrate('module:' . $slug, $this->dir . '/' . $slug . '/migrations');
            $module = $this->loaded[$slug] ?? $this->instantiate($m);
            $module->upgrade($app, $from);
            $this->db->update('modules', ['version' => $m->version, 'updated_at' => $this->db->now()], ['slug' => $slug]);
            $this->syncPermissions($m);
            $done[$slug] = $from;
        }
        return $done;
    }

    /** Açık modülleri bağımlılık sırasıyla yükler ve register() çağırır. */
    public function boot(App $app): void
    {
        $states = $this->states();
        $enabled = array_keys(array_filter($states, fn($s) => (bool) $s['enabled']));
        $all = $this->discover();
        $enabled = array_values(array_filter($enabled, fn($s) => isset($all[$s])));
        foreach ($this->order($enabled) as $slug) {
            if (isset($this->loaded[$slug])) {
                continue;
            }
            if (!($states[$slug]['enabled'] ?? false)) {
                continue;   // bağımlılık kapalıysa bağlı modül yüklenmez
            }
            $this->loaded[$slug] = $this->instantiate($all[$slug]);
            $this->loaded[$slug]->register($app);
        }
    }

    /** @return array<string, Module> */
    public function loaded(): array
    {
        return $this->loaded;
    }

    public function get(string $slug): ?Module
    {
        return $this->loaded[$slug] ?? null;
    }

    /** @return list<string> bu modüle bağlı açık modüller */
    public function dependents(string $slug): array
    {
        $out = [];
        foreach ($this->discover() as $s => $m) {
            if (isset($m->modules[$slug]) && $this->isEnabled($s)) {
                $out[] = $s;
            }
        }
        return $out;
    }

    private function assertCompatible(Manifest $m): void
    {
        if (!Manifest::satisfies(SP_VERSION, $m->coreConstraint)) {
            throw new \RuntimeException("{$m->name} çekirdek {$m->coreConstraint} istiyor, kurulu sürüm " . SP_VERSION);
        }
        $all = $this->discover();
        foreach ($m->modules as $dep => $constraint) {
            if (!isset($all[$dep]) || !Manifest::satisfies($all[$dep]->version, (string) $constraint)) {
                throw new \RuntimeException("{$m->name} için gerekli modül uyumsuz veya yok: $dep $constraint");
            }
        }
    }

    private function instantiate(Manifest $m): Module
    {
        $class = $m->class;
        $path = $this->dir . '/' . $m->slug;
        if (!class_exists($class)) {
            throw new \RuntimeException("Modül sınıfı bulunamadı: $class");
        }
        $module = new $class($m, $path);
        if (!$module instanceof Module) {
            throw new \RuntimeException("$class, Sp\\Core\\Module\\Module sınıfını genişletmeli.");
        }
        return $module;
    }

    private function syncPermissions(Manifest $m): void
    {
        foreach ($m->permissions as $perm => $label) {
            if (!$this->db->value('SELECT COUNT(*) FROM permissions WHERE slug = ?', [$perm])) {
                $this->db->insert('permissions', ['slug' => $perm, 'label' => (string) $label, 'module' => $m->slug]);
            }
        }
    }
}
