<?php
declare(strict_types=1);

namespace Sp\Core\Support;

use Sp\Core\App;

/**
 * Veritabanı yedeği: bütün tablolar tek bir sıkıştırılmış SQL dosyasına (storage/backups, web'den erişilemez).
 * Paylaşımlı hostingde mysqldump olmayabilir; bu yüzden saf PHP ile, tablo tablo ve parça parça yazılır.
 * Görsel ve dosyalar bu yedeğe girmez; onlar için hosting panelinin (cPanel) tam yedeği kullanılır.
 */
final class Backup
{
    public function __construct(private App $app)
    {
    }

    public function dir(): string
    {
        $d = (string) ($this->app->config->get('paths.backups') ?: $this->app->path('storage/backups'));
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        if (!is_file($d . '/.htaccess')) {
            @file_put_contents($d . '/.htaccess', "Require all denied\n");
        }
        return $d;
    }

    /** @return list<array{name: string, size: int, time: int}> en yeniden eskiye */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/db-*.sql.gz') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'time' => (int) filemtime($f)];
        }
        usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    public function path(string $name): ?string
    {
        if (!preg_match('/^db-\d{8}-\d{6}(-[a-z0-9]{4})?\.sql\.gz$/', $name)) {
            return null;
        }
        $p = $this->dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }

    /** Yedek alır, en fazla $keep yedek bırakır. @return string dosya adı */
    public function create(int $keep = 14): string
    {
        $db = $this->app->db();
        $name = 'db-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4) . '.sql.gz';
        $tmp = $this->dir() . '/' . $name . '.part';
        $gz = gzopen($tmp, 'wb6');
        if (!$gz) {
            throw new \RuntimeException('Yedek dosyası açılamadı.');
        }
        $mysql = $db->driver() === 'mysql';
        gzwrite($gz, "-- Süpürgeci veritabanı yedeği\n-- " . date('c') . "\n-- sürücü: " . $db->driver() . "\n"
            . ($mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n" : "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n"));
        $pdo = $db->pdo();
        foreach ($this->tables() as $table) {
            $q = $db->ident($table);
            if ($mysql) {
                $create = (array) $db->first('SHOW CREATE TABLE ' . $q);
                gzwrite($gz, "\nDROP TABLE IF EXISTS $q;\n" . (string) end($create) . ";\n");
            } else {
                $sql = (string) $db->value("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
                gzwrite($gz, "\nDROP TABLE IF EXISTS $q;\n$sql;\n");
            }
            $offset = 0;
            do {
                $rows = $db->all("SELECT * FROM $q LIMIT 500 OFFSET $offset");
                foreach ($rows as $row) {
                    $vals = array_map(fn($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), array_values($row));
                    $cols = implode(', ', array_map([$db, 'ident'], array_keys($row)));
                    gzwrite($gz, "INSERT INTO $q ($cols) VALUES (" . implode(', ', $vals) . ");\n");
                }
                $offset += 500;
            } while (count($rows) === 500);
        }
        gzwrite($gz, $mysql ? "\nSET FOREIGN_KEY_CHECKS=1;\n" : "\nCOMMIT;\n");
        gzclose($gz);
        rename($tmp, $this->dir() . '/' . $name);
        foreach (array_slice($this->list(), max(1, $keep)) as $old) {
            @unlink($this->dir() . '/' . $old['name']);
        }
        return $name;
    }

    public function delete(string $name): bool
    {
        $p = $this->path($name);
        return $p !== null && @unlink($p);
    }

    /** @return list<string> */
    private function tables(): array
    {
        $db = $this->app->db();
        if ($db->driver() === 'mysql') {
            return array_map(fn($r) => (string) reset($r), $db->all('SHOW TABLES'));
        }
        return array_map(fn($r) => (string) $r['name'], $db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"));
    }
}
