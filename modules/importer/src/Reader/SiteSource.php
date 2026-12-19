<?php
declare(strict_types=1);

namespace Sp\Modules\Importer\Reader;

use Sp\Core\App;

/**
 * Tedarikçi web sitesinden ürün okuma (XML'i olmayan tedarikçiler için, ör. Robogil).
 * Çalıştırma başında site haritasından ürün adresleri toplanır ve dosyaya yazılır; her ürün sayfasındaki
 * schema.org Product (JSON-LD) ve Open Graph bilgileri okunur. Sayfa yapısı değişse de çoğu site bu
 * standart bilgileri taşıdığı için okuma bozulmaz. İstekler arasında bekleme yapılır.
 */
final class SiteSource implements Source
{
    /** @var list<string> */
    private array $urls;

    /** @param string $listFile ürün adreslerinin JSON listesi */
    public function __construct(private App $app, string $listFile, private int $delayMs = 400)
    {
        $this->urls = array_values((array) json_decode((string) @file_get_contents($listFile), true));
    }

    /**
     * Site haritasından (ve alt haritalarından) ürün adreslerini topla.
     * @return list<string>
     */
    public static function collectUrls(App $app, string $sitemap, string $pattern, int $max = 5000): array
    {
        $host = parse_url($sitemap, PHP_URL_HOST);
        $queue = [$sitemap];
        $seen = [];
        $urls = [];
        while ($queue && count($seen) < 50 && count($urls) < $max) {
            $u = array_shift($queue);
            if (isset($seen[$u])) {
                continue;
            }
            $seen[$u] = true;
            $r = $app->http()->request('GET', $u, ['Accept' => 'application/xml,text/xml;q=0.9,*/*;q=0.5']);
            if ($r['status'] !== 200 || $r['body'] === '') {
                continue;
            }
            $body = str_ends_with(strtolower(parse_url($u, PHP_URL_PATH) ?: ''), '.gz') ? (string) @gzdecode($r['body']) : $r['body'];
            preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~i', $body, $m);
            $isIndex = stripos($body, '<sitemapindex') !== false;
            foreach ($m[1] as $loc) {
                $loc = html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1, 'UTF-8');
                if (parse_url($loc, PHP_URL_HOST) !== $host || !str_starts_with($loc, 'https://')) {
                    continue;
                }
                if ($isIndex) {
                    $queue[] = $loc;
                } elseif ($pattern === '' || @preg_match('~' . str_replace('~', '\~', $pattern) . '~iu', $loc)) {
                    $urls[$loc] = true;
                }
            }
        }
        return array_slice(array_keys($urls), 0, $max);
    }

    public function count(): int
    {
        return count($this->urls);
    }

    public function items(int $offset = 0, int $limit = PHP_INT_MAX): \Generator
    {
        $done = 0;
        foreach (array_slice($this->urls, $offset) as $k => $url) {
            if ($done > 0 && $this->delayMs > 0) {
                usleep($this->delayMs * 1000);
            }
            $r = $this->app->http()->request('GET', $url, ['Accept' => 'text/html']);
            $item = $r['status'] === 200 ? self::extract($r['body'], $url) : [];
            yield $offset + $k => $item + ['url' => $url, '_http' => (string) $r['status']];
            if (++$done >= $limit) {
                break;
            }
        }
    }

    /** Sayfadan ürün bilgisi (JSON-LD Product + Open Graph + breadcrumb). @return array<string, string|list<string>> */
    public static function extract(string $html, string $url = ''): array
    {
        $out = [];
        preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $m);
        $product = null;
        $crumbs = [];
        foreach ($m[1] as $json) {
            $data = json_decode(html_entity_decode(trim($json), ENT_QUOTES, 'UTF-8'), true);
            if (!is_array($data)) {
                $data = json_decode(trim($json), true);
            }
            if (!is_array($data)) {
                continue;
            }
            $nodes = isset($data['@graph']) ? (array) $data['@graph'] : (array_is_list($data) ? $data : [$data]);
            foreach ($nodes as $n) {
                $type = (array) ($n['@type'] ?? []);
                if (in_array('Product', $type, true) && !$product) {
                    $product = $n;
                }
                if (in_array('BreadcrumbList', $type, true)) {
                    foreach ((array) ($n['itemListElement'] ?? []) as $li) {
                        $name = is_array($li['item'] ?? null) ? ($li['item']['name'] ?? '') : ($li['name'] ?? '');
                        if ($name !== '') {
                            $crumbs[] = (string) $name;
                        }
                    }
                }
            }
        }
        if ($product) {
            $offers = $product['offers'] ?? [];
            if (isset($offers['@type']) && $offers['@type'] === 'AggregateOffer') {
                $offers = ['price' => $offers['lowPrice'] ?? '', 'priceCurrency' => $offers['priceCurrency'] ?? '', 'availability' => $offers['availability'] ?? ''];
            } elseif (is_array($offers) && array_is_list($offers)) {
                $offers = $offers[0] ?? [];
            }
            $brand = $product['brand'] ?? '';
            $images = array_values(array_filter(array_map(fn($i) => is_array($i) ? (string) ($i['url'] ?? $i['contentUrl'] ?? '') : (string) $i, (array) ($product['image'] ?? []))));
            $out = [
                'name' => (string) ($product['name'] ?? ''), 'sku' => (string) ($product['sku'] ?? $product['mpn'] ?? ''),
                'barcode' => (string) ($product['gtin13'] ?? $product['gtin'] ?? $product['gtin12'] ?? $product['gtin8'] ?? ''),
                'brand' => is_array($brand) ? (string) ($brand['name'] ?? '') : (string) $brand,
                'description' => (string) ($product['description'] ?? ''),
                'price' => (string) ($offers['price'] ?? ''), 'currency' => (string) ($offers['priceCurrency'] ?? ''),
                'availability' => (string) ($offers['availability'] ?? ''), 'images' => $images,
                'category' => (string) (is_string($product['category'] ?? null) ? $product['category'] : ''),
            ];
        }
        $og = [];
        preg_match_all('~<meta[^>]+(?:property|name)=["\']([^"\']+)["\'][^>]+content=["\']([^"\']*)["\']~i', $html, $mm, PREG_SET_ORDER);
        foreach ($mm as $x) {
            $og[strtolower($x[1])] = html_entity_decode($x[2], ENT_QUOTES, 'UTF-8');
        }
        $out['name'] = ($out['name'] ?? '') ?: ($og['og:title'] ?? '');
        $out['price'] = ($out['price'] ?? '') ?: ($og['product:price:amount'] ?? $og['og:price:amount'] ?? '');
        $out['currency'] = ($out['currency'] ?? '') ?: ($og['product:price:currency'] ?? '');
        if (empty($out['images']) && !empty($og['og:image'])) {
            $out['images'] = [$og['og:image']];
        }
        $out['description'] = ($out['description'] ?? '') ?: ($og['og:description'] ?? '');
        if (($out['category'] ?? '') === '' && count($crumbs) > 1) {
            // son halka genellikle ürünün kendisidir
            $name = mb_strtolower((string) ($out['name'] ?? ''));
            $last = mb_strtolower((string) end($crumbs));
            if ($name !== '' && ($last === $name || (mb_strlen($last) >= mb_strlen($name) * 0.6 && (str_contains($name, $last) || str_contains($last, $name))))) {
                array_pop($crumbs);
            }
            $out['category'] = implode(' > ', $crumbs);
        }
        $out['id'] = ($out['sku'] ?? '') !== '' ? $out['sku'] : substr(sha1($url), 0, 16);
        return array_filter($out, fn($v) => $v !== '' && $v !== []);
    }
}
