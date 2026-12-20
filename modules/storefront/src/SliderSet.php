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
    /** @var list<array{file: string, title: string, position: string, links: list<string>}> Yerleşim: ana slider 4, slider yanı 2, kampanya bandı 2. */
    public const SLIDES = [
        ['file' => 'slider-5.webp', 'title' => 'Yılın en büyük süpürge kampanyası', 'position' => 'hero', 'links' => ['/kampanyalar']],
        ['file' => 'slider-4.webp', 'title' => 'Evinizdeki yeni güç', 'position' => 'hero', 'links' => ['/urunler']],
        ['file' => 'slider-7.webp', 'title' => 'Siz dinlenin, o süpürsün', 'position' => 'hero', 'links' => ['cat:istasyonlu-robot-supurge', 'cat:robot-supurgeler', 'q:robot süpürge']],
        ['file' => 'slider-8.webp', 'title' => 'Kablosuz özgürlük', 'position' => 'hero', 'links' => ['cat:kablosuz-dikey-supurge', 'cat:dikey-supurgeler', 'q:dikey süpürge']],
        ['file' => 'slider-2.webp', 'title' => 'Yüksek emiş gücü', 'position' => 'side', 'links' => ['cat:dikey-supurgeler', 'cat:kablosuz-dikey-supurge', 'q:dikey süpürge']],
        ['file' => 'slider-3.webp', 'title' => 'Yedek parçalar', 'position' => 'side', 'links' => ['cat:robot-supurge-yedek-parcalari', 'cat:yedek-parca-ve-aksesuar', '/yedek-parca']],
        ['file' => 'slider-1.webp', 'title' => 'Akıllı robot süpürgeler', 'position' => 'campaign', 'links' => ['cat:robot-supurgeler', 'cat:robot-supurge', 'q:robot süpürge']],
        ['file' => 'slider-6.webp', 'title' => 'Her markaya tam uyumlu yedek parçalar', 'position' => 'campaign', 'links' => ['/yedek-parca']],
    ];

    public function __construct(private App $app)
    {
    }

    public static function dir(): string
    {
        return dirname(__DIR__) . '/assets/sliders';
    }

    /** Eksikleri ekler; daha önce eklenmiş set görsellerinin yerini ve sırasını düzeltir (çoğaltmaz). @return array{added: int, moved: int, skipped: int, errors: list<string>} */
    public function install(int $userId): array
    {
        $db = $this->app->db();
        $media = $this->app->container->get('media');
        $added = 0;
        $moved = 0;
        $skipped = 0;
        $errors = [];
        $sorts = [];
        foreach (self::SLIDES as $s) {
            $sorts[$s['position']] = ($sorts[$s['position']] ?? 0) + 1;
            $sort = $sorts[$s['position']];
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
            $existing = $db->first('SELECT id, position, sort FROM sliders WHERE media_id = ? ORDER BY id LIMIT 1', [(int) $m['id']]);
            if ($existing) {   // zaten ekli: yalnızca yeri ve sırası düzeltilir, bağlantı ve açık/kapalı durumu korunur
                if ($existing['position'] !== $s['position'] || (int) $existing['sort'] !== $sort) {
                    $db->update('sliders', ['position' => $s['position'], 'sort' => $sort, 'updated_at' => $db->now()], ['id' => (int) $existing['id']]);
                    $moved++;
                } else {
                    $skipped++;
                }
                continue;
            }
            $now = $db->now();
            $row = ['position' => $s['position'], 'title' => $s['title'], 'subtitle' => '', 'button_text' => '', 'link' => $this->link($s['links']),
                'media_id' => (int) $m['id'], 'mobile_media_id' => 0, 'theme' => 'light', 'show_text' => 0, 'active' => 1, 'sort' => $sort,
                'starts_at' => null, 'ends_at' => null, 'created_at' => $now, 'updated_at' => $now];
            try {
                $mb = $s['position'] === 'hero' ? $media->mobileBanner((int) $m['id'], $userId) : null;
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
        return ['added' => $added, 'moved' => $moved, 'skipped' => $skipped, 'errors' => $errors];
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
