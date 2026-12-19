<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\App;
use Sp\Core\Config;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Core\Http\Session;
use Sp\Core\Install\Installer;

abstract class TestCase
{
    protected ?App $app = null;
    private ?string $tmp = null;

    public function setUp(): void
    {
    }

    public function tearDown(): void
    {
        if ($this->tmp && is_dir($this->tmp)) {
            exec('rm -rf ' . escapeshellarg($this->tmp));
        }
    }

    /** Bellek içi SQLite ile kurulmuş, temiz bir uygulama. */
    protected function installedApp(array $modules = ['system']): App
    {
        $this->tmp = sys_get_temp_dir() . '/sp-test-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
        $cfg = new Config([
            'app' => ['url' => 'http://test.local', 'key' => str_repeat('k', 64), 'debug' => true],
            'db' => self::testDb(),
            'paths' => ['cache' => $this->tmp . '/cache', 'imports' => $this->tmp . '/imports', 'invoices' => $this->tmp . '/invoices', 'backups' => $this->tmp . '/backups'],   // her test kendi önbelleğini kullanır
        ]);
        $app = new App($cfg, new Session(false));
        Installer::install($app, 'admin@test.local', 'cok-gizli-sifre-123', 'Test Yönetici', 'Test Mağaza', $modules);
        // Kurulumdan sonra temiz önyükleme için yeni örnek (aynı veritabanı bağlantısı)
        $db = $app->db();
        $fresh = new App($cfg, new Session(false));
        $fresh->container->instance('db', $db);
        $fresh->boot();
        if ($fresh->container->has('media')) {
            // Testlerde görseller geçici klasöre yazılır
            mkdir($this->tmp . '/uploads');
            $fresh->container->instance('media', new \Sp\Modules\Media\MediaService($fresh->db(), $this->tmp . '/uploads', 'http://test.local/storage/uploads'));
        }
        return $this->app = $fresh;
    }

    /**
     * Varsayılan bellek içi SQLite. MySQL/MariaDB ile denemek için:
     *   SP_TEST_MYSQL="host;veritabanı;kullanıcı;şifre" php tests/run.php
     * (veritabanındaki tüm tablolar her testte silinir — yalnızca test veritabanı verin)
     * @return array<string, mixed>
     */
    public static function testDb(): array
    {
        $spec = getenv('SP_TEST_MYSQL');
        if (!$spec) {
            return ['driver' => 'sqlite', 'path' => ':memory:'];
        }
        [$host, $name, $user, $pass] = array_pad(explode(';', $spec), 4, '');
        $cfg = ['driver' => 'mysql', 'host' => $host, 'name' => $name, 'user' => $user, 'pass' => $pass];
        $db = new \Sp\Core\Database\Database($cfg);
        $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->all('SHOW TABLES') as $t) {
            $db->pdo()->exec('DROP TABLE `' . str_replace('`', '', (string) array_values($t)[0]) . '`');
        }
        return $cfg;
    }

    /** @param array<string, mixed> $post */
    protected function request(string $method, string $path, array $post = [], array $server = [], string $body = '', array $files = []): Response
    {
        if ($method !== 'GET' && !isset($post['_csrf']) && !isset($server['HTTP_AUTHORIZATION'])) {
            $post['_csrf'] = $this->app->session()->csrfToken();
        }
        [$p, $q] = array_pad(explode('?', $path, 2), 2, '');
        parse_str($q, $query);
        return $this->app->handle(new Request($method, $p, $query, $post, $server + ['REMOTE_ADDR' => '127.0.0.1'], $files, [], $body));
    }

    /** Gerçek bir PNG üretir (GD) ve $_FILES biçiminde döndürür. @return array<string, mixed> */
    protected function fakeImage(int $w = 900, int $h = 900, string $name = 'urun.png'): array
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 240, 244, 250));
        imagefilledellipse($img, intdiv($w, 2), intdiv($h, 2), intdiv($w, 2), intdiv($w, 2), imagecolorallocate($img, 11, 95, 255));
        $path = $this->tmp . '/' . bin2hex(random_bytes(4)) . '.png';
        imagepng($img, $path);
        imagedestroy($img);
        return ['name' => $name, 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
    }

    protected function loginAsAdmin(): void
    {
        $r = $this->request('POST', '/yonetim/giris', ['email' => 'admin@test.local', 'password' => 'cok-gizli-sifre-123']);
        $this->assertSame(302, $r->status, 'giriş yönlendirmesi');
    }

    protected function assertNotSame(mixed $unexpected, mixed $actual, string $message = ''): void
    {
        if ($unexpected === $actual) {
            throw new \RuntimeException('Beklenmeyen değer: ' . var_export($actual, true) . ($message !== '' ? ' ' . $message : ''));
        }
    }

    protected function assertTrue(mixed $v, string $msg = ''): void
    {
        if ($v !== true) {
            throw new \RuntimeException('Beklenen true. ' . $msg);
        }
    }

    protected function assertFalse(mixed $v, string $msg = ''): void
    {
        if ($v !== false) {
            throw new \RuntimeException('Beklenen false. ' . $msg);
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(sprintf('Beklenen %s, gelen %s. %s', var_export($expected, true), var_export($actual, true), $msg));
        }
    }

    protected function assertContains(string $needle, string $haystack, string $msg = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new \RuntimeException("'$needle' bulunamadı. $msg\n" . mb_substr($haystack, 0, 400));
        }
    }

    protected function assertNotContains(string $needle, string $haystack, string $msg = ''): void
    {
        if (str_contains($haystack, $needle)) {
            throw new \RuntimeException("'$needle' olmamalıydı. $msg");
        }
    }

    protected function assertThrows(callable $fn, string $msg = ''): void
    {
        try {
            $fn();
        } catch (\Throwable) {
            return;
        }
        throw new \RuntimeException('Hata bekleniyordu. ' . $msg);
    }
}
