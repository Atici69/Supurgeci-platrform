<?php
declare(strict_types=1);

namespace Sp\Modules\Storefront;

use Sp\Core\App;

/**
 * Süpürgeci'nin hazır kampanya görselleri (modules/storefront/assets/sliders). Panelden tek düğmeyle ana slidera eklenir.
 * Görsellerin üzerinde yazı olduğu için metin katmanı kapalı eklenir; başlık yalnızca görselin açıklaması olur.
 * Her görsel için birkaç olası bağlantı denenir ve ürünü olan ilk sayfa seçilir, böylece boş bir kategoriye gidilmez.
 */
final class SliderSet
{
    /** @var list<array{file: string, title: string, links: list<string>}> */
    public const SLIDES = [
        ['file' => 'slider-1.webp', 'title' => 'Akıllı robot süpürgeler', 'links' => ['cat:robot-supurgeler', 'cat:robot-supurge', 'q:robot süpürge']],
        ['file' => 'slider-7.webp', 'title' => 'Siz dinlenin, o süpürsün', 'links' => ['cat:istasyonlu-robot-supurge', 'cat:robot-supurgeler', 'q:robot süpürge']],
        ['file' => 'slider-6.webp', 'title' => 'Her markaya tam uyumlu yedek parçalar', 'links' => ['/yedek-parca']],
        ['file' => 'slider-3.webp', 'title' => 'Yedek parçalar', 'links' => ['cat:robot-supurge-yedek-parcalari', 'cat:yedek-parca-ve-aksesuar', '/yedek-parca']],
        ['file' => 'slider-5.webp', 'title' => 'Yılın en büyük süpürge kampanyası', 'links' => ['/kampanyalar']],
        ['file' => 'slider-8.webp', 'title' => 'Kablosuz özgürlük', 'links' => ['cat:kablosuz-dikey-supurge', 'cat:dikey-supurgeler', 'q:dikey süpürge']],
        ['file' => 'slider-2.webp', 'title' => 'Yüksek emiş gücü', 'links' => ['cat:dikey-supurgeler', 'cat:kablosuz-dikey-supurge', 'q:dikey süpürge']],
        ['file' => 'slider-4.webp', 'title' => 'Evinizdeki yeni güç', 'links' => ['/urunler']],
    ];

    public function __construct(private App $app)
    {
    }

    public static function dir(): string
    {
        return dirname(__DIR__) . '/assets/sliders';
    }

    /** @return array{added: int, skipped: int, errors: list<string>} */
    public function install(int $userId): array
    {
        $db = $this->app->db();
        $media = $this->app->container->get('media');
        $added = 0;
        $skipped = 0;
        $errors = [];
        $sort = (int) $db->value("SELECT COALESCE(MAX(sort), 0) FROM sliders WHERE position = 'hero'");
        foreach (self::SLIDES as $s) {
            $path = self::dir() . '/' . $s['file'];
            if (!is_file($path)) {
                $errors[] = $s['title'] . ': görsel dosyası yok';
                continue;
            }
            try {
                $m = $media->storeFile($path, $s['file'], $userId, $s['title']);
            } catch (\Throwable $e) {
                $errors[] = $s['title'] . ': ' . $e->getMessage();
                continue;
            }
            if ($db->value('SELECT COUNT(*) FROM sliders WHERE media_id = ?', [(int) $m['id']])) {
                $skipped++;   // aynı görsel zaten slider olarak ekli
                continue;
            }
            $now = $db->now();
            $row = ['position' => 'hero', 'title' => $s['title'], 'subtitle' => '', 'button_text' => '', 'link' => $this->link($s['links']),
                'media_id' => (int) $m['id'], 'mobile_media_id' => 0, 'theme' => 'light', 'show_text' => 0, 'active' => 1, 'sort' => ++$sort,
                'starts_at' => null, 'ends_at' => null, 'created_at' => $now, 'updated_at' => $now];
            try {
                $mb = $media->mobileBanner((int) $m['id'], $userId);
                if ($mb) {
                    $row['mobile_media_id'] = (int) $mb['id'];
                    $row['mobile_auto'] = 1;
                }
            } catch (\Throwable) {
                // telefon sürümü hazırlanamazsa yatay görsel küçülerek gösterilir
            }
            if (isset($row['mobile_auto']) && !(new \Sp\Core\Database\Schema($db))->hasColumn('sliders', 'mobile_auto')) {
                unset($row['mobile_auto']);
            }
            $db->insert('sliders', $row);
            $added++;
        }
        return ['added' => $added, 'skipped' => $skipped, 'errors' => $errors];
    }

    /** Ürünü olan ilk bağlantı; hiçbiri yoksa tüm ürünler. @param list<string> $candidates */
    public function link(array $candidates): string
    {
        $catalog = $this->app->container->get('catalog');
        foreach ($candidates as $c) {
            if (str_starts_with($c, 'cat:')) {
                $id = (int) $this->app->db()->value('SELECT id FROM categories WHERE slug = ? AND active = 1', [substr($c, 4)]);
                if ($id && $catalog->query(['category' => $id, 'in_stock' => true], 1, 1)['total'] >= 3) {
                    return '/kategori/' . substr($c, 4);
                }
            } elseif (str_starts_with($c, 'q:')) {
                $q = substr($c, 2);
                if ($catalog->query(['q' => $q, 'in_stock' => true], 1, 1)['total'] >= 3) {
                    return '/ara?q=' . rawurlencode($q);
                }
            } else {
                return $c;
            }
        }
        return '/urunler';
    }
}
