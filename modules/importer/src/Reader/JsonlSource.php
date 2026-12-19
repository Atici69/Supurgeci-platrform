<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/** Her satırı bir JSON nesnesi olan dosya (pazaryeri gibi API kaynaklarından üretilir). */
final class JsonlSource implements Source
{
    public function __construct(private string $file)
    {
    }

    public function count(): int
    {
        $n = 0;
        $fh = fopen($this->file, 'rb');
        while ($fh && ($line = fgets($fh)) !== false) {
            $n += trim($line) !== '' ? 1 : 0;
        }
        if ($fh) {
            fclose($fh);
        }
        return $n;
    }

    public function items(int $offset = 0, int $limit = PHP_INT_MAX): \Generator
    {
        $fh = fopen($this->file, 'rb');
        if (!$fh) {
            throw new \RuntimeException('Kaynak dosyası açılamadı.');
        }
        $i = 0;
        $done = 0;
        while (($line = fgets($fh)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            if ($i++ < $offset) {
                continue;
            }
            $row = json_decode($line, true);
            $item = [];
            foreach (is_array($row) ? $row : [] as $k => $v) {
                $item[(string) $k] = is_array($v) ? array_values(array_map('strval', array_filter($v, 'is_scalar'))) : (string) $v;
            }
            yield $i - 1 => $item;
            if (++$done >= $limit) {
                break;
            }
        }
        fclose($fh);
    }
}
