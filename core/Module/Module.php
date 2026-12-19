<?php
declare(strict_types=1);

namespace Sp\Core\Module;

use Sp\Core\App;
use Sp\Core\Http\Router;

/**
 * Tüm modüllerin temel sınıfı. Bir modül:
 *   modules/<kısa-ad>/module.json   manifest (ad, sürüm, bağımlılıklar, izinler)
 *   modules/<kısa-ad>/src/Module.php bu sınıfı genişleten sınıf
 *   modules/<kısa-ad>/migrations/    veritabanı değişiklikleri
 *   modules/<kısa-ad>/views/         şablonlar (tema geçersiz kılabilir)
 *
 * Yaşam döngüsü: install() → (her istekte) register() → routes() → boot()
 *                upgrade() sürüm yükselince, uninstall() kaldırılırken.
 */
abstract class Module
{
    public function __construct(public readonly Manifest $manifest, public readonly string $path)
    {
    }

    /** Servisleri ve olay dinleyicilerini kaydet. */
    public function register(App $app): void
    {
    }

    /** Vitrin, panel ve API rotaları. */
    public function routes(Router $router, App $app): void
    {
    }

    /** Tüm modüller kaydolduktan sonra çalışır (başka modüllerin servislerine erişim). */
    public function boot(App $app): void
    {
    }

    /** Migration'lar çalıştıktan sonra ilk kurulum verileri. */
    public function install(App $app): void
    {
    }

    /** @param string $fromVersion önceki kurulu sürüm */
    public function upgrade(App $app, string $fromVersion): void
    {
    }

    public function uninstall(App $app): void
    {
    }

    /**
     * Yönetim paneli menüsü.
     * @return list<array{label: string, url: string, icon?: string, permission?: string, order?: int}>
     */
    public function adminMenu(): array
    {
        return [];
    }

    public function slug(): string
    {
        return $this->manifest->slug;
    }
}
