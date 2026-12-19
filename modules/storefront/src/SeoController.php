<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\Http\Controller;
use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Catalog\Catalog;

final class SeoController extends Controller
{
    public function sitemap(Request $r): Response
    {
        $xml = $this->app->cache()->remember('storefront.sitemap', 3600, function () {
            $db = $this->app->db();
            $urls = [[url('/'), date('Y-m-d'), '1.0']];
            foreach ($db->all('SELECT slug, updated_at FROM categories WHERE active = 1') as $c) {
                $urls[] = [url('/kategori/' . $c['slug']), substr((string) $c['updated_at'], 0, 10), '0.8'];
            }
            foreach ($db->all('SELECT slug, updated_at FROM brands WHERE active = 1') as $b) {
                $urls[] = [url('/marka/' . $b['slug']), substr((string) $b['updated_at'], 0, 10), '0.6'];
            }
            foreach ($db->all('SELECT slug, updated_at FROM products WHERE active = 1 ORDER BY id DESC LIMIT 45000') as $p) {
                $urls[] = [url('/urun/' . $p['slug']), substr((string) $p['updated_at'], 0, 10), '0.9'];
            }
            foreach ($db->all('SELECT slug, updated_at FROM pages WHERE active = 1') as $p) {
                $urls[] = [url('/sayfa/' . $p['slug']), substr((string) $p['updated_at'], 0, 10), '0.3'];
            }
            $urls = (array) $this->app->events()->filter('storefront.sitemap_urls', $urls);   // modüller kendi sayfalarını ekler: [adres, tarih, öncelik]
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ($urls as [$loc, $mod, $prio]) {
                $out .= '<url><loc>' . e($loc) . '</loc>' . ($mod ? '<lastmod>' . e($mod) . '</lastmod>' : '') . '<priority>' . $prio . '</priority></url>' . "\n";
            }
            return $out . '</urlset>';
        });
        return Response::text($xml, 200, 'application/xml');
    }

    public function robots(Request $r): Response
    {
        $txt = "User-agent: *\nDisallow: /yonetim\nDisallow: /sepet\nDisallow: /odeme\nDisallow: /hesabim\nDisallow: /ara\nDisallow: /api/\n\nSitemap: " . url('/sitemap.xml') . "\n";
        if ($this->app->config->get('app.env') === 'staging') {
            $txt = "User-agent: *\nDisallow: /\n";   // test ortamı arama motorlarına kapalı
        }
        return Response::text($txt);
    }
}
