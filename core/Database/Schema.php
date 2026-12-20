<?php
declare(strict_types=1);

namespace Sp\Core\Database;

use Closure;

/** Migration'larda kullanılan şema yardımcısı. */
final class Schema
{
    public function __construct(private Database $db)
    {
    }

    /** @param Closure(Blueprint): void $define */
    /** Veri onaran güncellemeler için (ör. yanlış yazılmış adları düzeltmek). */
    public function db(): Database
    {
        return $this->db;
    }

    public function create(string $table, Closure $define): void
    {
        if ($this->db->tableExists($table)) {
            return;   // tablo zaten varsa dokunma (MySQL'de CREATE INDEX IF NOT EXISTS yok)
        }
        $bp = new Blueprint($table);
        $define($bp);
        foreach ($bp->toSql($this->db->driver()) as $sql) {
            $this->db->pdo()->exec($sql);
        }
    }

    public function drop(string $table): void
    {
        $this->db->pdo()->exec('DROP TABLE IF EXISTS ' . $this->db->ident($table));
    }

    public function hasTable(string $table): bool
    {
        return $this->db->tableExists($table);
    }

    public function hasColumn(string $table, string $column): bool
    {
        if ($this->db->driver() === 'sqlite') {
            foreach ($this->db->all('PRAGMA table_info(' . $this->db->ident($table) . ')') as $c) {
                if ($c['name'] === $column) {
                    return true;
                }
            }
            return false;
        }
        return (bool) $this->db->value('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
    }

    /** Var olan tabloya sütun ekler (SQL tanımı Blueprint ile üretilir). */
    public function addColumn(string $table, Closure $define): void
    {
        $bp = new Blueprint($table);
        $define($bp);
        $sql = $bp->toSql($this->db->driver());
        // CREATE TABLE ifadesinden sütun tanımını ayıkla
        if (!preg_match('/\(\n  (.*)\n\)/s', $sql[0], $m)) {
            return;
        }
        foreach (explode(",\n  ", $m[1]) as $colDef) {
            $this->db->pdo()->exec('ALTER TABLE ' . $this->db->ident($table) . ' ADD COLUMN ' . $colDef);
        }
        foreach (array_slice($sql, 1) as $idx) {
            $this->db->pdo()->exec($idx);
        }
    }
}
