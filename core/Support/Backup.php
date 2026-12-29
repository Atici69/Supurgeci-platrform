<?php
declare(strict_types=1);

namespace Sp\Core\Support;

use Sp\Core\App;
use Throwable;

/**
 * Veritabanı yedeği: tabloları tek bir sıkıştırılmış SQL dosyasına yazar.
 * Görsel ve dosyalar bu yedeğe girmez; onlar için ayrıca cPanel dosya yedeği gerekir.
 */
final class Backup
{
    public function __construct(private App $app)
    {
    }

    public function dir(): string
    {
        $dir = (string) ($this->app->config->get('paths.backups') ?: $this->app->path('storage/backups'));
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Veritabanı yedek klasörü oluşturulamadı.');
        }
        if (!is_writable($dir)) {
            throw new \RuntimeException('Veritabanı yedek klasörüne yazılamıyor.');
        }
        $guard = $dir . '/.htaccess';
        if (!is_file($guard) && @file_put_contents($guard, "Require all denied\n", LOCK_EX) === false) {
            throw new \RuntimeException('Yedek klasörü erişim koruması oluşturulamadı.');
        }
        return $dir;
    }

    /** @return list<array{name: string, size: int, time: int}> en yeniden eskiye */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/db-*.sql.gz') ?: [] as $file) {
            $out[] = ['name' => basename($file), 'size' => (int) filesize($file), 'time' => (int) filemtime($file)];
        }
        usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
        return $out;
    }

    public function path(string $name): ?string
    {
        if (!preg_match('/^db-\d{8}-\d{6}(-[a-z0-9]{4})?\.sql\.gz$/', $name)) {
            return null;
        }
        $path = $this->dir() . '/' . $name;
        return is_file($path) ? $path : null;
    }

    /** Yedek alır, en fazla $keep yedek bırakır. @return string dosya adı */
    public function create(int $keep = 14): string
    {
        if (!function_exists('gzopen') || !function_exists('gzwrite')) {
            throw new \RuntimeException('Otomatik veritabanı yedeği için PHP zlib desteği gerekli.');
        }

        $db = $this->app->db();
        $dir = $this->dir();
        $name = 'db-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4) . '.sql.gz';
        $tmp = $dir . '/' . $name . '.part';
        $final = $dir . '/' . $name;
        $gz = gzopen($tmp, 'wb6');
        if (!$gz) {
            throw new \RuntimeException('Yedek dosyası açılamadı.');
        }

        try {
            $mysql = $db->driver() === 'mysql';
            $this->write($gz, "-- Süpürgeci veritabanı yedeği\n-- " . date('c') . "\n-- sürücü: " . $db->driver() . "\n"
                . ($mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n" : "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n"));

            $pdo = $db->pdo();
            foreach ($this->tables() as $table) {
                $quotedTable = $db->ident($table);
                if ($mysql) {
                    $create = (array) $db->first('SHOW CREATE TABLE ' . $quotedTable);
                    $createSql = (string) end($create);
                } else {
                    $createSql = (string) $db->value("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
                }
                if (trim($createSql) === '') {
                    throw new \RuntimeException("Tablo yapısı yedeklenemedi: $table");
                }
                $this->write($gz, "\nDROP TABLE IF EXISTS $quotedTable;\n" . $createSql . ";\n");

                $offset = 0;
                do {
                    $rows = $db->all("SELECT * FROM $quotedTable LIMIT 500 OFFSET $offset");
                    foreach ($rows as $row) {
                        $values = array_map(
                            fn($value) => $value === null ? 'NULL' : (is_int($value) || is_float($value) ? (string) $value : $pdo->quote((string) $value)),
                            array_values($row)
                        );
                        $columns = implode(', ', array_map([$db, 'ident'], array_keys($row)));
                        $this->write($gz, "INSERT INTO $quotedTable ($columns) VALUES (" . implode(', ', $values) . ");\n");
                    }
                    $offset += 500;
                } while (count($rows) === 500);
            }

            $this->write($gz, $mysql ? "\nSET FOREIGN_KEY_CHECKS=1;\n" : "\nCOMMIT;\n");
            if (!gzclose($gz)) {
                $gz = null;
                throw new \RuntimeException('Yedek dosyası düzgün kapatılamadı.');
            }
            $gz = null;

            if (!is_file($tmp) || (int) filesize($tmp) < 32 || !@rename($tmp, $final)) {
                throw new \RuntimeException('Oluşturulan yedek dosyası doğrulanamadı veya kaydedilemedi.');
            }

            foreach (array_slice($this->list(), max(1, $keep)) as $old) {
                @unlink($dir . '/' . $old['name']);
            }
            return $name;
        } catch (Throwable $e) {
            if (is_resource($gz)) {
                @gzclose($gz);
            }
            @unlink($tmp);
            @unlink($final);
            throw new \RuntimeException('Veritabanı yedeği oluşturulamadı: ' . $e->getMessage(), 0, $e);
        }
    }

    public function delete(string $name): bool
    {
        $path = $this->path($name);
        return $path !== null && @unlink($path);
    }

    /** @return list<string> */
    private function tables(): array
    {
        $db = $this->app->db();
        if ($db->driver() === 'mysql') {
            return array_map(fn($row) => (string) reset($row), $db->all('SHOW TABLES'));
        }
        return array_map(
            fn($row) => (string) $row['name'],
            $db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
        );
    }

    /** @param resource $gz */
    private function write($gz, string $content): void
    {
        if ($content !== '' && gzwrite($gz, $content) !== strlen($content)) {
            throw new \RuntimeException('Yedek dosyasına yazma tamamlanamadı.');
        }
    }
}
