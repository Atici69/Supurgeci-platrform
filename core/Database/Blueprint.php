<?php
declare(strict_types=1);

namespace Sp\Core\Database;

/**
 * Tablo tanımı. Aynı tanım MySQL ve SQLite için DDL üretir, böylece
 * migration'lar hem canlıda hem testte çalışır.
 *
 *   $schema->create('brands', function (Blueprint $t) {
 *       $t->id();
 *       $t->string('name', 120);
 *       $t->string('slug', 150)->unique();
 *       $t->timestamps();
 *   });
 */
final class Blueprint
{
    /** @var list<array<string, mixed>> */
    private array $columns = [];
    /** @var list<array{0: string, 1: list<string>, 2: bool}> */
    private array $indexes = [];
    private ?int $last = null;

    public function __construct(public readonly string $table)
    {
    }

    public function id(string $name = 'id'): self
    {
        return $this->add($name, 'id');
    }

    public function string(string $name, int $length = 255): self
    {
        return $this->add($name, 'string', ['length' => $length, 'default' => '']);
    }

    public function text(string $name): self
    {
        return $this->add($name, 'text', ['nullable' => true]);
    }

    public function longText(string $name): self
    {
        return $this->add($name, 'longtext', ['nullable' => true]);
    }

    public function integer(string $name): self
    {
        return $this->add($name, 'int', ['default' => 0]);
    }

    public function bigInteger(string $name): self
    {
        return $this->add($name, 'bigint', ['default' => 0]);
    }

    public function foreignId(string $name): self
    {
        return $this->add($name, 'int', ['default' => 0])->index();
    }

    public function decimal(string $name, int $precision = 12, int $scale = 2): self
    {
        return $this->add($name, 'decimal', ['precision' => $precision, 'scale' => $scale, 'default' => 0]);
    }

    public function boolean(string $name): self
    {
        return $this->add($name, 'bool', ['default' => 0]);
    }

    public function dateTime(string $name): self
    {
        return $this->add($name, 'datetime', ['nullable' => true]);
    }

    public function date(string $name): self
    {
        return $this->add($name, 'date', ['nullable' => true]);
    }

    public function timestamps(): self
    {
        $this->dateTime('created_at');
        $this->dateTime('updated_at');
        return $this;
    }

    public function nullable(): self
    {
        $this->columns[$this->last]['nullable'] = true;
        $this->columns[$this->last]['default'] = null;
        return $this;
    }

    public function default(mixed $value): self
    {
        $this->columns[$this->last]['default'] = $value;
        return $this;
    }

    public function unique(): self
    {
        $this->indexes[] = [$this->table . '_' . $this->columns[$this->last]['name'] . '_uq', [$this->columns[$this->last]['name']], true];
        return $this;
    }

    public function index(): self
    {
        $this->indexes[] = [$this->table . '_' . $this->columns[$this->last]['name'] . '_ix', [$this->columns[$this->last]['name']], false];
        return $this;
    }

    /** @param list<string> $cols */
    public function addIndex(array $cols, bool $unique = false, ?string $name = null): self
    {
        $this->indexes[] = [$name ?? ($this->table . '_' . implode('_', $cols) . ($unique ? '_uq' : '_ix')), $cols, $unique];
        return $this;
    }

    /** @return list<string> */
    public function toSql(string $driver): array
    {
        $q = fn(string $n) => $driver === 'sqlite' ? "\"$n\"" : "`$n`";
        $defs = [];
        foreach ($this->columns as $c) {
            $defs[] = $q($c['name']) . ' ' . $this->type($c, $driver);
        }
        $sql = ['CREATE TABLE IF NOT EXISTS ' . $q($this->table) . " (\n  " . implode(",\n  ", $defs) . "\n)"
            . ($driver === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci')];
        foreach ($this->indexes as [$name, $cols, $unique]) {
            $colSql = implode(', ', array_map(function ($c) use ($q, $driver) {
                // MySQL: uzun metin indekslerinde önek uzunluğu
                $col = $this->column($c);
                if ($driver !== 'sqlite' && $col && $col['type'] === 'string' && $col['length'] > 191) {
                    return $q($c) . '(191)';
                }
                return $q($c);
            }, $cols));
            $sql[] = ($unique ? 'CREATE UNIQUE INDEX ' : 'CREATE INDEX ') . ($driver === 'sqlite' ? 'IF NOT EXISTS ' : '')
                . $q($name) . ' ON ' . $q($this->table) . " ($colSql)";
        }
        return $sql;
    }

    /** @return array<string, mixed>|null */
    private function column(string $name): ?array
    {
        foreach ($this->columns as $c) {
            if ($c['name'] === $name) {
                return $c;
            }
        }
        return null;
    }

    /** @param array<string, mixed> $c */
    private function type(array $c, string $driver): string
    {
        $sqlite = $driver === 'sqlite';
        $t = match ($c['type']) {
            'id' => $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
            'string' => $sqlite ? 'TEXT' : 'VARCHAR(' . $c['length'] . ')',
            'text' => $sqlite ? 'TEXT' : 'TEXT',
            'longtext' => $sqlite ? 'TEXT' : 'MEDIUMTEXT',
            'int' => $sqlite ? 'INTEGER' : 'INT',
            'bigint' => $sqlite ? 'INTEGER' : 'BIGINT',
            'decimal' => $sqlite ? 'NUMERIC' : 'DECIMAL(' . $c['precision'] . ',' . $c['scale'] . ')',
            'bool' => $sqlite ? 'INTEGER' : 'TINYINT(1)',
            'datetime' => $sqlite ? 'TEXT' : 'DATETIME',
            'date' => $sqlite ? 'TEXT' : 'DATE',
        };
        if ($c['type'] === 'id') {
            return $t;
        }
        $t .= !empty($c['nullable']) ? ' NULL' : ' NOT NULL';
        if (array_key_exists('default', $c) && $c['default'] !== null && !in_array($c['type'], ['text', 'longtext'], true)) {
            $d = $c['default'];
            $t .= ' DEFAULT ' . (is_int($d) || is_float($d) ? $d : "'" . str_replace("'", "''", (string) $d) . "'");
        } elseif (!empty($c['nullable'])) {
            $t .= ' DEFAULT NULL';
        }
        return $t;
    }

    /** @param array<string, mixed> $opts */
    private function add(string $name, string $type, array $opts = []): self
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Geçersiz sütun adı: $name");
        }
        $this->columns[] = ['name' => $name, 'type' => $type] + $opts;
        $this->last = count($this->columns) - 1;
        return $this;
    }
}
