<?php
declare(strict_types=1);

namespace Sp\Core\Database;

/**
 * Sürümlü veritabanı değişiklikleri.
 *
 * Her migration bir PHP dosyasıdır ve şu diziyi döndürür:
 *   return [
 *     'up'   => function (Schema $schema, Database $db) { ... },
 *     'down' => function (Schema $schema, Database $db) { ... },   // isteğe bağlı
 *   ];
 * Dosya adı sırayı belirler: 2026_12_19_000001_create_products.php
 * Uygulananlar `migrations` tablosunda (kapsam = core veya modül adı) tutulur.
 */
final class Migrator
{
    private Schema $schema;

    public function __construct(private Database $db)
    {
        $this->schema = new Schema($db);
        $this->ensureTable();
    }

    /** @return list<string> uygulanan dosya adları */
    public function migrate(string $scope, string $dir): array
    {
        $done = $this->applied($scope);
        $ran = [];
        $batch = (int) $this->db->value('SELECT COALESCE(MAX(batch), 0) FROM migrations') + 1;
        foreach ($this->files($dir) as $file) {
            $name = basename($file, '.php');
            if (in_array($name, $done, true)) {
                continue;
            }
            $m = require $file;
            ($m['up'])($this->schema, $this->db);
            $this->db->insert('migrations', ['scope' => $scope, 'name' => $name, 'batch' => $batch, 'ran_at' => $this->db->now()]);
            $ran[] = $name;
        }
        return $ran;
    }

    /** Bir kapsamın tüm migration'larını tersten geri alır (modül kaldırma). */
    public function rollbackScope(string $scope, string $dir): int
    {
        $n = 0;
        $done = $this->applied($scope);
        foreach (array_reverse($this->files($dir)) as $file) {
            $name = basename($file, '.php');
            if (!in_array($name, $done, true)) {
                continue;
            }
            $m = require $file;
            if (isset($m['down'])) {
                ($m['down'])($this->schema, $this->db);
            }
            $this->db->delete('migrations', ['scope' => $scope, 'name' => $name]);
            $n++;
        }
        return $n;
    }

    /** @return list<string> */
    public function pending(string $scope, string $dir): array
    {
        $done = $this->applied($scope);
        return array_values(array_filter(array_map(fn($f) => basename($f, '.php'), $this->files($dir)), fn($n) => !in_array($n, $done, true)));
    }

    /** @return list<string> */
    public function applied(string $scope): array
    {
        return array_column($this->db->all('SELECT name FROM migrations WHERE scope = ? ORDER BY id', [$scope]), 'name');
    }

    public function schema(): Schema
    {
        return $this->schema;
    }

    /** @return list<string> */
    private function files(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob(rtrim($dir, '/') . '/*.php') ?: [];
        sort($files, SORT_STRING);
        return $files;
    }

    private function ensureTable(): void
    {
        $this->schema->create('migrations', function (Blueprint $t) {
            $t->id();
            $t->string('scope', 80);
            $t->string('name', 190);
            $t->integer('batch');
            $t->dateTime('ran_at');
            $t->addIndex(['scope', 'name'], true);
        });
    }
}
