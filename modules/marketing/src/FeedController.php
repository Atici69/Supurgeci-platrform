<?php
declare(strict_types=1);

namespace Sp\Modules\Marketing;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;

/**
 * Ürün feed'leri.
 *  /feed/google.xml   Google Merchant Center (RSS 2.0 + g: alanları). TikTok ve Meta kataloğu da bu biçimi okur.
 *  /feed/urunler.xml  Sade XML: Akakçe, Cimri ve benzeri fiyat karşılaştırma siteleri için.
 * Fotoğrafı, fiyatı veya adı olmayan ürünler feed'e girmez (Google reddeder).
 */
final class FeedController extends Controller
{
    public function google(Request $r): Response
    {
        if (setting('feed.enabled', '1') !== '1') {
            return Response::text('Feed kapalı.', 404);
        }
        $xml = $this->app->cache()->remember('marketing.feed.google', 3600, function () {
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>' . "\n"
                . '<title>' . $this->x(setting('store.name', 'Süpürgeci')) . '</title><link>' . $this->x(url('/')) . '</link><description>' . $this->x(setting('store.name', 'Süpürgeci') . ' ürünleri') . "</description>\n";
            foreach ($this->rows() as $p) {
                $out .= '<item>' . $this->tag('g:id', (string) $p['sku']) . $this->tag('g:title', mb_substr((string) $p['name'], 0, 150))
                    . $this->tag('g:description', $p['desc']) . $this->tag('g:link', $p['url']) . $this->tag('g:image_link', $p['images'][0]);
                foreach (array_slice($p['images'], 1, 10) as $img) {
                    $out .= $this->tag('g:additional_image_link', $img);
                }
                $out .= $this->tag('g:availability', $p['in_stock'] ? 'in_stock' : 'out_of_stock')
                    . $this->tag('g:condition', ['used' => 'used', 'refurbished' => 'refurbished'][$p['item_condition']] ?? 'new');
                if ($p['compare'] > 0) {
                    $out .= $this->tag('g:price', $this->money($p['compare'])) . $this->tag('g:sale_price', $this->money($p['price']));
                } else {
                    $out .= $this->tag('g:price', $this->money($p['price']));
                }
                if ($p['brand_name'] !== '') {
                    $out .= $this->tag('g:brand', $p['brand_name']);
                }
                if ($p['gtin'] !== '') {
                    $out .= $this->tag('g:gtin', $p['gtin']);
                } elseif ($p['brand_name'] !== '' && $p['model'] !== '') {
                    $out .= $this->tag('g:mpn', $p['model']);
                } else {
                    $out .= $this->tag('g:identifier_exists', 'no');
                }
                if ($p['type'] !== '') {
                    $out .= $this->tag('g:product_type', $p['type']);
                }
                if ($p['weight'] > 0) {
                    $out .= $this->tag('g:shipping_weight', number_format($p['weight'], 2, '.', '') . ' kg');
                }
                $out .= "</item>\n";
            }
            return $out . '</channel></rss>';
        });
        return Response::text($xml, 200, 'application/xml; charset=utf-8');
    }

    public function plain(Request $r): Response
    {
        if (setting('feed.enabled', '1') !== '1') {
            return Response::text('Feed kapalı.', 404);
        }
        $xml = $this->app->cache()->remember('marketing.feed.plain', 3600, function () {
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<products>\n";
            foreach ($this->rows() as $p) {
                $out .= '<product>' . $this->tag('id', (string) $p['sku']) . $this->tag('name', (string) $p['name']) . $this->tag('url', $p['url'])
                    . $this->tag('image', $p['images'][0]) . $this->tag('price', number_format($p['price'], 2, '.', ''))
                    . ($p['compare'] > 0 ? $this->tag('old_price', number_format($p['compare'], 2, '.', '')) : '')
                    . $this->tag('currency', 'TRY') . $this->tag('brand', $p['brand_name']) . $this->tag('category', $p['type'])
                    . $this->tag('barcode', $p['gtin']) . $this->tag('model', $p['model']) . $this->tag('stock', (string) $p['stock'])
                    . $this->tag('in_stock', $p['in_stock'] ? '1' : '0') . $this->tag('condition', (string) $p['item_condition'])
                    . $this->tag('shipping_price', number_format($p['shipping'], 2, '.', '')) . $this->tag('description', $p['desc']) . "</product>\n";
            }
            return $out . '</products>';
        });
        return Response::text($xml, 200, 'application/xml; charset=utf-8');
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        $media = $this->app->container->get('media');
        $free = (float) setting('store.free_shipping_limit', '0');
        $fee = (float) setting('store.shipping_fee', '0');
        $images = [];
        foreach ($db->all('SELECT pi.product_id, m.path FROM product_images pi JOIN media m ON m.id = pi.media_id JOIN products p ON p.id = pi.product_id
            WHERE p.active = 1 ORDER BY pi.product_id, pi.sort, pi.id') as $i) {
            $images[(int) $i['product_id']][] = $media->url($i['path'], 'large');
        }
        $out = [];
        $typeCache = [];
        foreach ($db->all('SELECT p.*, b.name AS brand_name FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.active = 1 AND p.price > 0 ORDER BY p.id LIMIT 50000') as $p) {
            $imgs = $images[(int) $p['id']] ?? [];
            if (!$imgs || trim((string) $p['name']) === '') {
                continue;
            }
            $cid = (int) $p['category_id'];
            $typeCache[$cid] ??= implode(' > ', array_map(fn($c) => (string) $c['name'], $catalog->categoryPath($cid)));
            $barcode = preg_replace('/\D/', '', (string) $p['barcode']) ?? '';
            $desc = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>'], [' <br', ' </p>', ' </li>'], (string) ($p['description'] ?: $p['short_description']))), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            $price = Catalog::price($p);
            $out[] = array_merge($p, [
                'url' => Catalog::productUrl($p), 'images' => $imgs, 'type' => $typeCache[$cid], 'price' => $price, 'compare' => Catalog::comparePrice($p),
                'in_stock' => Catalog::inStock($p), 'gtin' => in_array(strlen($barcode), [8, 12, 13, 14], true) ? $barcode : '',
                'desc' => mb_substr($desc !== '' ? $desc : (string) $p['name'], 0, 4900), 'brand_name' => (string) ($p['brand_name'] ?? ''),
                'model' => (string) $p['model'], 'weight' => (float) $p['weight'], 'shipping' => $free > 0 && $price >= $free ? 0.0 : $fee,
            ]);
        }
        return $out;
    }

    private function money(float $v): string
    {
        return number_format($v, 2, '.', '') . ' TRY';
    }

    private function tag(string $name, string $value): string
    {
        return '<' . $name . '>' . $this->x($value) . '</' . $name . '>';
    }

    private function x(string $v): string
    {
        $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v) ?? '';
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
