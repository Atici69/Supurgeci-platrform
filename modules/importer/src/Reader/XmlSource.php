<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

/**
 * XML okuyucu (akış halinde, büyük dosyalarda bellek dostu). Ürün düğümü verilmezse kendisi bulur:
 * en az iki kez tekrar eden ve alt elemanları olan en sığ eleman (ör. products/product, rss/channel/item, Urunler/Urun).
 * Dış varlık (XXE) ve ağ erişimi kapalıdır.
 */
final class XmlSource implements Source
{
    private string $itemPath;

    public function __construct(private string $file, string $itemPath = '')
    {
        $this->itemPath = $itemPath !== '' ? $itemPath : self::detectItemPath($file);
    }

    public function itemPath(): string
    {
        return $this->itemPath;
    }

    private static function open(string $file): \XMLReader
    {
        $r = new \XMLReader();
        if (!@$r->open($file, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new \RuntimeException('XML dosyası açılamadı.');
        }
        return $r;
    }

    public static function detectItemPath(string $file, int $maxNodes = 20000): string
    {
        $r = self::open($file);
        $stack = [];
        $counts = [];
        $children = [];
        $n = 0;
        while (@$r->read() && $n < $maxNodes) {
            if ($r->nodeType === \XMLReader::ELEMENT) {
                $n++;
                $path = implode('/', array_merge($stack, [$r->name]));
                $counts[$path] = ($counts[$path] ?? 0) + 1;
                if ($stack) {
                    $parent = implode('/', $stack);
                    $children[$parent][$r->name] = true;
                }
                if (!$r->isEmptyElement) {
                    $stack[] = $r->name;
                }
            } elseif ($r->nodeType === \XMLReader::END_ELEMENT) {
                array_pop($stack);
            }
        }
        $r->close();
        $best = '';
        $bestKey = null;
        foreach ($counts as $path => $c) {
            $kids = count($children[$path] ?? []);
            if ($c < 2 || $kids < 2) {
                continue;
            }
            $key = [substr_count($path, '/'), -$c];          // önce sığ olan, sonra çok tekrar eden
            if ($bestKey === null || $key < $bestKey) {
                $best = $path;
                $bestKey = $key;
            }
        }
        if ($best === '') {
            // tek ürünlü dosya: en çok alt elemanı olan
            arsort($children);
            $max = 0;
            foreach ($children as $path => $kids) {
                if (count($kids) > $max && substr_count($path, '/') > 0) {
                    $max = count($kids);
                    $best = $path;
                }
            }
        }
        if ($best === '') {
            throw new \RuntimeException('XML içinde ürün listesi bulunamadı.');
        }
        return $best;
    }

    public function count(): int
    {
        $n = 0;
        foreach ($this->nodes() as $_) {
            $n++;
        }
        return $n;
    }

    /** @return \Generator<int, string> ürün düğümlerinin XML'i */
    private function nodes(int $offset = 0, int $limit = PHP_INT_MAX): \Generator
    {
        $r = self::open($this->file);
        $target = explode('/', $this->itemPath);
        $depthTarget = count($target) - 1;
        $stack = [];
        $i = 0;
        $yielded = 0;
        while (@$r->read()) {
            if ($r->nodeType === \XMLReader::END_ELEMENT) {
                array_pop($stack);
                continue;
            }
            if ($r->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            if (count($stack) === $depthTarget && $r->name === $target[$depthTarget] && $stack === array_slice($target, 0, $depthTarget)) {
                if ($i++ >= $offset) {
                    yield $i - 1 => $r->readOuterXml();
                    if (++$yielded >= $limit) {
                        break;
                    }
                }
                // düğümün içine girmeden atla
                if (!$r->isEmptyElement) {
                    $r->next();
                    // next() sonrası okuyucu kardeş düğümde; yığını değiştirmeden döngüye devam et
                    while ($r->nodeType !== \XMLReader::NONE) {
                        if ($r->nodeType === \XMLReader::ELEMENT) {
                            continue 2;
                        }
                        if ($r->nodeType === \XMLReader::END_ELEMENT) {
                            array_pop($stack);
                        }
                        if (!@$r->read()) {
                            break 2;
                        }
                    }
                }
                continue;
            }
            if (!$r->isEmptyElement) {
                $stack[] = $r->name;
            }
        }
        $r->close();
    }

    public function items(int $offset = 0, int $limit = PHP_INT_MAX): \Generator
    {
        foreach ($this->nodes($offset, $limit) as $i => $xml) {
            yield $i => self::flatten($xml);
        }
    }

    /** @return array<string, string|list<string>> */
    public static function flatten(string $xml): array
    {
        $dom = new \DOMDocument();
        if (!@$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT)) {
            return [];
        }
        $out = [];
        $add = function (string $k, string $v) use (&$out) {
            $v = trim(preg_replace('/\s+/u', ' ', html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            if (!array_key_exists($k, $out)) {
                $out[$k] = $v;
            } elseif (is_array($out[$k])) {
                $out[$k][] = $v;
            } else {
                $out[$k] = [$out[$k], $v];
            }
        };
        $walk = function (\DOMElement $el, string $prefix) use (&$walk, $add) {
            foreach ($el->attributes ?? [] as $a) {
                $add(($prefix === '' ? '' : $prefix) . '@' . $a->nodeName, (string) $a->nodeValue);
            }
            $hasElement = false;
            foreach ($el->childNodes as $c) {
                if ($c instanceof \DOMElement) {
                    $hasElement = true;
                    $walk($c, ($prefix === '' ? '' : $prefix . '/') . $c->nodeName);
                }
            }
            if (!$hasElement && $prefix !== '') {
                // açıklamalarda HTML korunur (CDATA içeriği metin olarak gelir)
                $add($prefix, $el->textContent);
            }
        };
        $root = $dom->documentElement;
        if ($root) {
            $walk($root, '');
        }
        return $out;
    }
}
