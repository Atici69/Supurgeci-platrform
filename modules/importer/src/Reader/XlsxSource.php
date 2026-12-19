<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/**
 * Excel (.xlsx) okuyucu: ilk çalışma sayfasını akış halinde okur (ek kütüphane gerekmez, PHP zip eklentisi yeterli).
 * İlk dolu satır başlıktır.
 */
final class XlsxSource implements Source
{
    /** @var list<string> */
    private array $shared = [];
    private string $sheetXml = '';

    public function __construct(private string $file)
    {
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            throw new \RuntimeException('Excel dosyası açılamadı (.xlsx olmalı).');
        }
        $sheet = 'xl/worksheets/sheet1.xml';
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb && $rels && preg_match('/<sheet[^>]*r:id="([^"]+)"/', $wb, $m) && preg_match('/<Relationship[^>]*Id="' . preg_quote($m[1], '/') . '"[^>]*Target="([^"]+)"/', $rels, $t)) {
            $target = ltrim($t[1], '/');
            $sheet = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
        }
        $ss = $zip->getFromName('xl/sharedStrings.xml');
        if ($ss) {
            $r = new \XMLReader();
            $r->XML($ss, null, LIBXML_NONET | LIBXML_PARSEHUGE);
            $cur = null;
            while ($r->read()) {
                if ($r->nodeType === \XMLReader::ELEMENT && $r->name === 'si') {
                    $cur = '';
                } elseif ($r->nodeType === \XMLReader::ELEMENT && $r->name === 't' && $cur !== null) {
                    $cur .= $r->readString();
                } elseif ($r->nodeType === \XMLReader::END_ELEMENT && $r->name === 'si') {
                    $this->shared[] = (string) $cur;
                    $cur = null;
                }
            }
        }
        $this->sheetXml = (string) $zip->getFromName($sheet);
        $zip->close();
        if ($this->sheetXml === '') {
            throw new \RuntimeException('Excel dosyasında çalışma sayfası bulunamadı.');
        }
    }

    private static function colIndex(string $ref): int
    {
        $letters = preg_replace('/\d/', '', $ref);
        $n = 0;
        foreach (str_split((string) $letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }
        return $n - 1;
    }

    /** @return \Generator<int, list<string>> */
    private function rows(): \Generator
    {
        $r = new \XMLReader();
        $r->XML($this->sheetXml, null, LIBXML_NONET | LIBXML_PARSEHUGE);
        $row = null;
        $col = 0;
        $type = '';
        while ($r->read()) {
            if ($r->nodeType === \XMLReader::ELEMENT) {
                if ($r->name === 'row') {
                    $row = [];
                } elseif ($r->name === 'c' && $row !== null) {
                    $col = self::colIndex((string) $r->getAttribute('r'));
                    $type = (string) $r->getAttribute('t');
                    if ($r->isEmptyElement) {
                        $row[$col] = '';
                    }
                } elseif (($r->name === 'v' || $r->name === 't') && $row !== null) {
                    $v = $r->readString();
                    if ($type === 's') {
                        $v = $this->shared[(int) $v] ?? '';
                    }
                    $row[$col] = ($row[$col] ?? '') . $v;
                }
            } elseif ($r->nodeType === \XMLReader::END_ELEMENT && $r->name === 'row' && $row !== null) {
                if ($row && array_filter($row, fn($c) => trim((string) $c) !== '')) {
                    $max = max(array_keys($row));
                    $out = [];
                    for ($i = 0; $i <= $max; $i++) {
                        $out[] = trim((string) ($row[$i] ?? ''));
                    }
                    yield $out;
                }
                $row = null;
            }
        }
    }

    public function count(): int
    {
        $n = -1;
        foreach ($this->rows() as $_) {
            $n++;
        }
        return max(0, $n);
    }

    public function items(int $offset = 0, int $limit = PHP_INT_MAX): \Generator
    {
        $header = null;
        $i = 0;
        $done = 0;
        foreach ($this->rows() as $row) {
            if ($header === null) {
                $header = CsvSource::uniqueHeader($row);
                continue;
            }
            if ($i++ < $offset) {
                continue;
            }
            $item = [];
            foreach ($header as $k => $h) {
                $item[$h] = $row[$k] ?? '';
            }
            yield $i - 1 => $item;
            if (++$done >= $limit) {
                break;
            }
        }
    }
}
