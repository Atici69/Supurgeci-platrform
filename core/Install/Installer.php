<?php
declare(strict_types=1);

namespace Sp\Core\Install;

use Sp\Core\App;
use Sp\Core\Config;
use Sp\Core\Support\Crypto;
use Sp\Core\Support\Backup;

/**
 * Kurulum ve güncelleme işlemleri (web sihirbazı ve bin/console ortak kullanır).
 */
final class Installer
{
    /** Varsayılan kurulumla gelen modüller (bağımlılık sırası otomatik çözülür). */
    public const DEFAULT_MODULES = ['system', 'media', 'catalog', 'storefront', 'shop', 'iyzico', 'paytr', 'shipping', 'compat', 'importer', 'invoice', 'profit', 'marketplace', 'export', 'marketing', 'growth', 'ai', 'crm', 'buyback', 'bankpos', 'mobileapi'];

    /**
     * @param array<string, mixed> $input url, db_*, admin_email, admin_pass, admin_name, site_name
     * @return array<string, mixed> config dizisi
     */
    public static function buildConfig(array $input): array
    {
        return [
            'app' => ['url' => rtrim((string) $input['url'], '/'), 'key' => Crypto::randomKey(), 'debug' => false, 'env' => 'production'],
            'db' => [
                'driver' => (string) ($input['db_driver'] ?? 'mysql'),
                'host' => (string) ($input['db_host'] ?? 'localhost'),
                'port' => (int) ($input['db_port'] ?? 3306),
                'name' => (string) ($input['db_name'] ?? ''),
                'user' => (string) ($input['db_user'] ?? ''),
                'pass' => (string) ($input['db_pass'] ?? ''),
                'path' => (string) ($input['db_path'] ?? ''),
            ],
            'mail' => ['from' => (string) ($input['mail_from'] ?? ''), 'from_name' => (string) ($input['site_name'] ?? 'Süpürgeci')],
        ];
    }

    public static function writeConfig(array $config, string $file): void
    {
        $php = "<?php\n// Kurulum sihirbazı tarafından " . date('Y-m-d H:i') . " tarihinde oluşturuldu.\nreturn " . var_export($config, true) . ";\n";
        if (@file_put_contents($file, $php, LOCK_EX) === false) {
            throw new \RuntimeException('config/config.php yazılamadı. Klasör izinlerini kontrol edin.');
        }
        \Sp\Core\Support\Env::chmod($file, 0640);
    }

    /**
     * Veritabanını kurar, modülleri yükler, yöneticiyi oluşturur.
     * @param list<string>|null $modules
     */
    public static function install(App $app, string $adminEmail, string $adminPass, string $adminName, string $siteName, ?array $modules = null): void
    {
        $app->migrateCore();
        foreach ($modules ?? self::DEFAULT_MODULES as $slug) {
            if (isset($app->modules()->discover()[$slug])) {
                $app->modules()->install($slug, $app);
            }
        }
        $settings = $app->settings();
        $settings->set('site.name', $siteName);
        $settings->set('theme', 'supurgeci');
        $settings->set('system.installed_at', date('Y-m-d H:i:s'));
        $settings->set('system.version', SP_VERSION);
        $settings->set('system.default_modules_seen', (string) json_encode(self::DEFAULT_MODULES));
        if (!$app->db()->value('SELECT COUNT(*) FROM users')) {
            $app->auth()->createUser($adminEmail, $adminPass, $adminName, ['admin']);
        }
    }

    /** Kod güncellendikten sonra: çekirdek + modül migration'ları. @return array<string, mixed> */
    public static function upgrade(App $app): array
    {
        // Migration öncesi veritabanını otomatik yedekle; yedek başarısızsa güncellemeyi başlatma.
        (new Backup($app))->create(max(14, (int) setting('backup.keep', '14')));
        $core = $app->migrateCore();
        $app->boot();
        $modules = $app->modules()->upgradeAll($app);
        // Sonraki sürümlerde varsayılanlara eklenen modüller bir kez kurulur. Kullanıcının kaldırdığı modül
        // yeniden kurulmaz: hangi varsayılanların görüldüğü kayıtlıdır.
        $s = $app->settings();
        $seenRaw = $s->get('system.default_modules_seen');
        if ($seenRaw === '') {
            $s->set('system.default_modules_seen', (string) json_encode(self::DEFAULT_MODULES));
        } else {
            $seen = (array) json_decode($seenRaw, true);
            $states = $app->modules()->states();
            foreach (array_diff(self::DEFAULT_MODULES, $seen) as $slug) {
                if (!isset($states[$slug]) && isset($app->modules()->discover()[$slug])) {
                    $app->modules()->install($slug, $app);
                    $modules[$slug] = 'yeni';
                }
            }
            $s->set('system.default_modules_seen', (string) json_encode(array_values(array_unique(array_merge($seen, self::DEFAULT_MODULES)))));
        }
        $app->settings()->set('system.version', SP_VERSION);
        $app->cache()->flush();
        return ['core' => $core, 'modules' => $modules];
    }

    /** @return list<array{0: string, 1: bool, 2: string}> [kontrol, geçti mi, açıklama] */
    public static function requirements(): array
    {
        $root = SP_ROOT;
        return [
            ['PHP 8.1 veya üstü', version_compare(PHP_VERSION, '8.1.0', '>='), 'Kurulu: ' . PHP_VERSION],
            ['PDO MySQL eklentisi', extension_loaded('pdo_mysql'), ''],
            ['mbstring eklentisi', extension_loaded('mbstring'), ''],
            ['cURL eklentisi', extension_loaded('curl'), 'XML ve ödeme entegrasyonları için'],
            ['GD eklentisi', extension_loaded('gd'), 'Görsel küçültme ve WebP için'],
            ['OpenSSL eklentisi', extension_loaded('openssl'), 'Gizli ayarların şifrelenmesi için'],
            ['XMLReader eklentisi', extension_loaded('xmlreader'), 'Büyük XML dosyalarını akışla okumak için'],
            ['Zip eklentisi', extension_loaded('zip'), 'Excel (xlsx) içe aktarma ve yedekler için'],
            ['Zlib sıkıştırma desteği', extension_loaded('zlib'), 'Otomatik SQL yedeklerinin sıkıştırılması için'],
            ['config/ yazılabilir', is_writable($root . '/config'), ''],
            ['storage/ yazılabilir', is_writable($root . '/storage'), ''],
        ];
    }

    public static function testDatabase(array $db): ?string
    {
        try {
            new \Sp\Core\Database\Database($db);
            return null;
        } catch (\Throwable $e) {
            return 'Veritabanına bağlanılamadı: ' . $e->getMessage();
        }
    }

    public static function configFromFile(string $file): Config
    {
        return Config::load($file);
    }
}
