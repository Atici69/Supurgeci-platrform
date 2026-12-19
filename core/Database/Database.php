<?php
declare(strict_types=1);

namespace Sp\Core\Database;

use PDO;
use PDOStatement;
use Throwable;

/**
 * PDO sarmalayıcı. Her sorgu hazırlanmış ifadeyle çalışır; tablo ve
 * sütun adları yalnızca kodun kendisinden gelir ve ident() ile doğrulanır.
 * Üretimde MySQL/MariaDB, testlerde SQLite (bellek) kullanılır.
 */
final class Database
{
    private PDO $pdo;
    private string $driver;
    private int $txDepth = 0;

    /** @param array<string, mixed> $cfg */
    public function __construct(array $cfg)
    {
        $this->driver = (string) ($cfg['driver'] ?? 'mysql');
        if ($this->driver === 'sqlite') {
            $this->pdo = new PDO('sqlite:' . ($cfg['path'] ?? ':memory:'));
            $this->pdo->exec('PRAGMA foreign_keys = ON');
            // SQLite'ın LOWER()'ı yalnızca ASCII çevirir; Türkçe karakterler için PHP'ye devret
            $this->pdo->sqliteCreateFunction('LOWER', fn($v) => $v === null ? null : tr_lower((string) $v), 1);
        } else {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $cfg['host'] ?? 'localhost', (int) ($cfg['port'] ?? 3306), $cfg['name'] ?? '');
            $this->pdo = new PDO($dsn, (string) ($cfg['user'] ?? ''), (string) ($cfg['pass'] ?? ''), [
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_turkish_ci, time_zone = '+03:00'",
            ]);
        }
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** @param array<int|string, mixed> $params */
    public function query(string $sql, array $params = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $type = is_int($v) ? PDO::PARAM_INT : (is_bool($v) ? PDO::PARAM_BOOL : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
            $st->bindValue(is_int($k) ? $k + 1 : $k, is_bool($v) ? (int) $v : $v, $type);
        }
        $st->execute();
        return $st;
    }

    /** @return array<string, mixed>|null */
    public function first(string $sql, array $params = []): ?array
    {
        $r = $this->query($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    /** @return list<array<string, mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @param array<string, mixed> $data */
    public function insert(string $table, array $data): int
    {
        $cols = array_map([$this, 'ident'], array_keys($data));
        $sql = 'INSERT INTO ' . $this->ident($table) . ' (' . implode(', ', $cols) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')';
        $this->query($sql, array_values($data));
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where sütun => değer (AND ile)
     */
    public function update(string $table, array $data, array $where): int
    {
        $set = implode(', ', array_map(fn($c) => $this->ident($c) . ' = ?', array_keys($data)));
        [$w, $wp] = $this->where($where);
        return $this->query('UPDATE ' . $this->ident($table) . " SET $set WHERE $w", array_merge(array_values($data), $wp))->rowCount();
    }

    /** @param array<string, mixed> $where */
    public function delete(string $table, array $where): int
    {
        [$w, $wp] = $this->where($where);
        return $this->query('DELETE FROM ' . $this->ident($table) . " WHERE $w", $wp)->rowCount();
    }

    /**
     * İşlem (transaction). İç içe çağrılar dıştaki işleme katılır.
     * @template T
     * @param callable(self): T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        if ($this->txDepth++ === 0) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $fn($this);
            if (--$this->txDepth === 0) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($this->txDepth > 0) {
                $this->txDepth = 0;
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function tableExists(string $table): bool
    {
        if ($this->driver === 'sqlite') {
            return (bool) $this->value("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
        }
        return (bool) $this->value('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
    }

    public function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** Tablo/sütun adı doğrulama: yalnızca harf, rakam, alt çizgi. */
    public function ident(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Geçersiz tanımlayıcı: $name");
        }
        return $this->driver === 'sqlite' ? '"' . $name . '"' : '`' . $name . '`';
    }

    /**
     * @param array<string, mixed> $where
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(array $where): array
    {
        if ($where === []) {
            throw new \InvalidArgumentException('Koşulsuz UPDATE/DELETE engellendi.');
        }
        $parts = [];
        $params = [];
        foreach ($where as $col => $v) {
            if ($v === null) {
                $parts[] = $this->ident($col) . ' IS NULL';
            } else {
                $parts[] = $this->ident($col) . ' = ?';
                $params[] = $v;
            }
        }
        return [implode(' AND ', $parts), $params];
    }
}
