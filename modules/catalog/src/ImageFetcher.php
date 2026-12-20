<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;
use Sp\Modules\Importer\Reader\SiteSource;

/**
 * Görseli eksik ürünlere adresten fotoğraf ekler.
 * Satırlar "ürün no;adres": adres bir görsel dosyasıysa doğrudan indirilir; bir ürün sayfasıysa sayfadaki
 * ürün fotoğrafları (JSON-LD / Open Graph ve galeri) bulunup indirilir.
 */
final class ImageFetcher
{
    public const MAX_PER_PRODUCT = 5;

    public function __construct(private App $app)
    {
    }

    /** @return array<int, list<string>> no => adresler */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = preg_split('/\s*[;\t|]\s*|\s+/u', $line, 2);
            if (!$parts || count($parts) < 2 || !ctype_digit(trim($parts[0]))) {
                continue;
            }
            $url = trim($parts[1]);
            if (preg_match('~^https://~i', $url)) {
                $out[(int) $parts[0]][] = $url;
            }
        }
        return $out;
    }

    /** CDN dönüştürme yolunu atar (ör. Ticimax "/cdn-cgi/image/width=176,.../" → özgün dosya). */
    public static function original(string $url): string
    {
        return (string) preg_replace('~/cdn-cgi/image/[^/]+/~', '/', $url);
    }

    public static function isImage(string $url): bool
    {
        return (bool) preg_match('~\.(jpe?g|png|webp|gif)(\?.*)?$~i', (string) parse_url($url, PHP_URL_PATH) . '');
    }

    /** Sayfadaki ürün fotoğrafları. @return list<string> */
    public static function imagesFromHtml(string $html, string $pageUrl): array
    {
        $found = [];
        if (class_exists(SiteSource::class)) {
            foreach ((array) (SiteSource::extract($html, $pageUrl)['images'] ?? []) as $u) {
                $found[] = (string) $u;
            }
        }
        // Ticimax ve benzeri galeriler: büyük ürün resmi klasörü
        if (preg_match_all('~https://[^"\'\s>]+/(?:uploads|Uploads)/(?:urunresimleri|UrunResimleri)/buyuk/[^"\'\s>?]+\.(?:jpe?g|png|webp)~i', $html, $m)) {
            foreach ($m[0] as $u) {
                $found[] = $u;
            }
        }
        $out = [];
        foreach ($found as $u) {
            $u = self::original(html_entity_decode($u, ENT_QUOTES, 'UTF-8'));
            $key = strtolower((string) preg_replace('~^https?://~', '', $u));
            if (str_starts_with($u, 'https://') && !isset($out[$key])) {
                $out[$key] = $u;
            }
        }
        return array_slice(array_values($out), 0, self::MAX_PER_PRODUCT);
    }

    /**
     * @param array<int, list<string>> $lines
     * @return array{products: int, images: int, failed: list<string>}
     */
    public function apply(array $lines, int $userId = 0): array
    {
        $db = $this->app->db();
        $catalog = $this->app->container->get('catalog');
        $media = $this->app->container->get('media');
        $res = ['products' => 0, 'images' => 0, 'failed' => []];
        foreach ($lines as $id => $urls) {
            $p = $db->first('SELECT id, name FROM products WHERE id = ?', [$id]);
            if (!$p) {
                $res['failed'][] = "#$id: ürün yok";
                continue;
            }
            $images = [];
            foreach ($urls as $u) {
                if (self::isImage($u)) {
                    $images[] = self::original($u);
                    continue;
                }
                $r = $this->app->http()->request('GET', $u, ['Accept' => 'text/html']);
                if ((int) $r['status'] !== 200) {
                    $res['failed'][] = "#$id: sayfa açılmadı (" . $r['status'] . ')';
                    continue;
                }
                $images = array_merge($images, self::imagesFromHtml((string) $r['body'], $u));
            }
            $added = 0;
            foreach (array_slice(array_values(array_unique($images)), 0, self::MAX_PER_PRODUCT) as $img) {
                try {
                    $m = $media->storeFromUrl($img, (string) $p['name'], $userId);
                    $catalog->attachImage((int) $id, (int) $m['id'], (string) $p['name']);
                    $added++;
                } catch (\Throwable $e) {
                    $res['failed'][] = "#$id: " . mb_substr($e->getMessage(), 0, 120);
                }
            }
            if ($added) {
                $res['products']++;
                $res['images'] += $added;
            } elseif (!$images) {
                $res['failed'][] = "#$id: fotoğraf bulunamadı";
            }
        }
        $catalog->flush();
        return $res;
    }
}
