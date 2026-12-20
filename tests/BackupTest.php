<?php
declare(strict_types=1);

namespace Sp\Tests;

use Sp\Core\Install\Installer;
use Sp\Core\Support\Backup;

final class BackupTest extends TestCase
{
    public function testCreateProducesReadableCompressedSqlBackup(): void
    {
        $app = $this->installedApp();
        $backup = new Backup($app);
        $name = $backup->create();

        $path = $backup->path($name);
        $this->assertTrue(is_string($path) && is_file($path), 'Yedek dosyası oluşturulmalı.');

        $compressed = file_get_contents((string) $path);
        $sql = is_string($compressed) ? gzdecode($compressed) : false;
        $this->assertTrue(is_string($sql) && str_contains($sql, 'CREATE TABLE'), 'Gzip SQL yedeği okunabilir tablo şeması içermeli.');
        $this->assertTrue(count($backup->list()) === 1, 'Yeni yedek listede görünmeli.');
    }

    public function testUpgradeCreatesBackupBeforeMigrationWork(): void
    {
        $app = $this->installedApp();
        Installer::upgrade($app);

        $backups = (new Backup($app))->list();
        $this->assertTrue(count($backups) === 1, 'Güncelleme öncesinde otomatik SQL yedeği alınmalı.');
    }
}
