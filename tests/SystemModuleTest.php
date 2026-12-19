<?php
declare(strict_types=1);

namespace Sp\Tests;

final class SystemModuleTest extends TestCase
{
    public function testInstallCreatesAdminAndModuleState(): void
    {
        $app = $this->installedApp();
        $this->assertTrue($app->modules()->isEnabled('system'));
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM users'));
        $this->assertTrue((int) $app->db()->value("SELECT COUNT(*) FROM permissions WHERE module = 'system'") >= 5);
    }

    public function testAdminRequiresLoginAndCsrf(): void
    {
        $this->installedApp();
        $r = $this->request('GET', '/yonetim');
        $this->assertSame(302, $r->status);
        $this->assertContains('/yonetim/giris', $r->headers['Location']);

        $r = $this->request('POST', '/yonetim/giris', ['email' => 'admin@test.local', 'password' => 'yanlis', '_csrf' => 'sahte']);
        $this->assertSame(419, $r->status, 'CSRF olmadan POST reddedilmeli');

        $r = $this->request('POST', '/yonetim/giris', ['email' => 'admin@test.local', 'password' => 'yanlis']);
        $this->assertSame(302, $r->status);
        $this->assertFalse($this->app->auth()->check());

        $this->loginAsAdmin();
        $r = $this->request('GET', '/yonetim');
        $this->assertSame(200, $r->status);
        $this->assertContains('Son işlemler', $r->body);
        $this->assertContains('Modüller', $r->body);
        $this->assertSame('nosniff', $r->headers['X-Content-Type-Options']);
    }

    public function testLoginOpenRedirectBlocked(): void
    {
        $this->installedApp();
        $r = $this->request('POST', '/yonetim/giris', ['email' => 'admin@test.local', 'password' => 'cok-gizli-sifre-123', 'donus' => '//kotu.site']);
        $this->assertSame('http://test.local/yonetim', $r->headers['Location']);
    }

    public function testAllAdminPagesRender(): void
    {
        $this->installedApp();
        $this->loginAsAdmin();
        foreach (['/yonetim/moduller', '/yonetim/kullanicilar', '/yonetim/kullanicilar/yeni', '/yonetim/kullanicilar/1', '/yonetim/kullanicilar/roller',
                     '/yonetim/ayarlar', '/yonetim/entegrasyonlar', '/yonetim/sistem', '/yonetim/sistem/isler', '/yonetim/sistem/kayitlar',
                     '/yonetim/sistem/islem-gecmisi', '/yonetim/yonlendirmeler'] as $p) {
            $r = $this->request('GET', $p);
            $this->assertSame(200, $r->status, $p . ' ' . mb_substr(strip_tags($r->body), 0, 300));
        }
    }

    public function testRolePermissionsEnforced(): void
    {
        $app = $this->installedApp();
        $app->auth()->createUser('destek@test.local', 'destek-sifre-123', 'Destek', ['support']);
        $this->request('POST', '/yonetim/giris', ['email' => 'destek@test.local', 'password' => 'destek-sifre-123']);
        $this->assertSame(403, $this->request('GET', '/yonetim/ayarlar')->status);
        $this->assertSame(403, $this->request('GET', '/yonetim/moduller')->status);
        // izin verilince erişebilir
        $rid = (int) $app->db()->value("SELECT id FROM roles WHERE slug = 'support'");
        $app->db()->insert('role_permissions', ['role_id' => $rid, 'permission' => 'system.settings']);
        $fresh = new \Sp\Core\Auth\Auth($app->db(), $app->session());
        $app->container->instance('auth', $fresh);
        $this->assertSame(200, $this->request('GET', '/yonetim/ayarlar')->status);
    }

    public function testSettingsSaveAndSecretsEncrypted(): void
    {
        $app = $this->installedApp();
        $this->loginAsAdmin();
        $app->events()->on('admin.settings.sections', function (array $s) {
            $s[] = ['title' => 'Ödeme', 'fields' => [['key' => 'pay.secret', 'label' => 'Gizli', 'type' => 'secret']]];
            return $s;
        });
        $r = $this->request('POST', '/yonetim/ayarlar', ['site__name' => 'Süpürgeci', 'pay__secret' => 'abc123', 'theme' => 'yok-boyle-tema']);
        $this->assertSame(302, $r->status);
        $this->assertSame('Süpürgeci', $app->settings()->get('site.name'));
        $raw = (string) $app->db()->value("SELECT v FROM settings WHERE k = 'pay.secret'");
        $this->assertTrue(str_starts_with($raw, 'enc:'), 'gizli değer şifreli olmalı');
        $this->assertSame('abc123', $app->settings()->secret('pay.secret'));
        $this->assertSame(1, (int) $app->db()->value("SELECT COUNT(*) FROM activity_log WHERE action = 'settings.update'"));
    }

    public function testRedirectsAndHealth(): void
    {
        $app = $this->installedApp();
        $app->db()->insert('redirects', ['source' => '/eski-urun', 'target' => '/urun/yeni', 'status' => 301, 'hits' => 0, 'created_at' => $app->db()->now()]);
        $r = $this->request('GET', '/eski-urun');
        $this->assertSame(301, $r->status);
        $this->assertSame('http://test.local/urun/yeni', $r->headers['Location']);
        $this->assertSame(404, $this->request('GET', '/olmayan-sayfa')->status);
        $h = $this->request('GET', '/saglik');
        $this->assertSame(200, $h->status);
        $this->assertContains('"status":"ok"', $h->body);
    }

    public function testCannotRemoveLastAdmin(): void
    {
        $app = $this->installedApp();
        $this->loginAsAdmin();
        $r = $this->request('POST', '/yonetim/kullanicilar/1', ['name' => 'X', 'roles' => []]);
        $this->assertSame(302, $r->status);
        $this->assertSame(1, (int) $app->db()->value('SELECT COUNT(*) FROM user_roles WHERE user_id = 1'), 'yönetici rolü korunmalı');
    }

    public function testRequiredModuleCannotBeDisabled(): void
    {
        $app = $this->installedApp();
        $this->assertThrows(fn() => $app->modules()->disable('system', $app));
    }

    public function testDatabaseBackup(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog']);
        $app->container->get('catalog')->save(['name' => "Yedek Deneme 'tırnaklı' ürün", 'price' => 10]);
        $this->loginAsAdmin();
        $this->assertSame(200, $this->request('GET', '/yonetim/yedekler')->status);
        $this->assertSame(302, $this->request('POST', '/yonetim/yedekler')->status);
        $b = new \Sp\Core\Support\Backup($app);
        $list = $b->list();
        $this->assertSame(1, count($list));
        $sql = (string) gzdecode((string) file_get_contents((string) $b->path($list[0]['name'])));
        $this->assertContains('CREATE TABLE', $sql);
        $this->assertContains('Yedek Deneme', $sql);
        $dl = $this->request('GET', '/yonetim/yedekler/indir/' . $list[0]['name']);
        $this->assertSame(200, $dl->status);
        $this->assertSame(null, $b->path('../config/config.php'), 'klasör dışına çıkılamaz');
        $this->request('POST', '/yonetim/yedekler/sil/' . $list[0]['name']);
        $this->assertSame(0, count($b->list()));
        foreach (glob($b->dir() . '/*') ?: [] as $f) { @unlink($f); }
    }
}
