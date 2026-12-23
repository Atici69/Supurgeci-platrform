<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\Database\Database;

/**
 * Dikey (şarjlı) süpürge yedek parçalarının açıklamalarında içe aktarılan metinden kalan
 * "robot" ifadelerini düzeltir. Örnek canlı metin: "Dyson V11 Absolute robot süpürge ile uyumlu…
 * Robotu kapatın ve yumuşak bir zemine ters çevirin." Yalnızca etiket dışındaki yazıya dokunur;
 * bağlantı adresleri ve ürün adı değişmez.
 */
final class StickPartText
{
    /** Tam cümle olarak robota özgü adımlar → dikey süpürgeye uyan genel adım */
    private const SENTENCES = [
        '~Robotu kapatın ve yumuşak bir zemine ters çevirin\.?~u' => 'Süpürgeyi kapatın ve şarjdan çıkarın.',
        '~Ana fırça kapağının mandallarına bastırıp kapağı açın\.?~u' => 'Parçanın takılı olduğu yuvayı açın.',
    ];

    /** Kelime biçimleri (küçük harfle; baş harf büyükse büyük kalır). Uzun olanlar önce. */
    private const WORDS = [
        'robot süpürgenizin' => 'süpürgenizin', 'robot süpürgeniz' => 'süpürgeniz', 'robot süpürgeye' => 'süpürgeye',
        'robot süpürgeler' => 'süpürgeler', 'robot süpürgesi' => 'süpürgesi', 'robot süpürge' => 'süpürge',
        'robotunuzun' => 'süpürgenizin', 'robotunuza' => 'süpürgenize', 'robotunuzu' => 'süpürgenizi', 'robotunuz' => 'süpürgeniz',
        'robotunun' => 'süpürgesinin', 'robotuna' => 'süpürgesine', 'robotunu' => 'süpürgesini',
        'robotlar' => 'süpürgeler', 'robottan' => 'süpürgeden', 'robotta' => 'süpürgede',
        'robotun' => 'süpürgenin', 'robota' => 'süpürgeye', 'robotu' => 'süpürgeyi', 'robot' => 'süpürge',
    ];

    public static function fix(string $text): string
    {
        if ($text === '' || !preg_match('~robot~iu', $text)) {
            return $text;
        }
        // Etiketleri ayır, yalnızca yazı parçalarını değiştir
        $parts = preg_split('~(<[^>]*>)~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        foreach ($parts as $i => $p) {
            if ($p === '' || $p[0] === '<') {
                continue;
            }
            $parts[$i] = self::fixPlain($p);
        }
        return implode('', $parts);
    }

    private static function fixPlain(string $s): string
    {
        foreach (self::SENTENCES as $re => $to) {
            $s = (string) preg_replace($re, $to, $s);
        }
        $alts = implode('|', array_map(fn($w) => preg_quote($w, '~'), array_keys(self::WORDS)));
        return (string) preg_replace_callback('~(?<![\p{L}\d-])(' . $alts . ')(?![\p{L}\d-])~iu', function (array $m) {
            $low = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $m[1]), 'UTF-8');
            $to = self::WORDS[$low] ?? $m[1];
            $first = mb_substr($m[1], 0, 1, 'UTF-8');
            return $first !== mb_strtolower($first, 'UTF-8') ? mb_strtoupper(mb_substr($to, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($to, 1, null, 'UTF-8') : $to;
        }, $s);
    }

    /** Dikey süpürge yedek parçaları kökü ve tüm alt kategorileri. @return list<int> */
    public static function categoryIds(Database $db): array
    {
        $root = (int) $db->value('SELECT id FROM categories WHERE slug = ?', [CategoryLayout::DIKEY_PARTS]);
        if (!$root) {
            return [];
        }
        $ids = [$root];
        $frontier = [$root];
        while ($frontier) {
            $rows = $db->all('SELECT id FROM categories WHERE parent_id IN (' . implode(',', array_map('intval', $frontier)) . ')');
            $frontier = array_values(array_diff(array_map(fn($r) => (int) $r['id'], $rows), $ids));
            $ids = array_merge($ids, $frontier);
        }
        return $ids;
    }

    /** Kayıtlı açıklamaları düzeltir. @return int değişen ürün sayısı */
    public static function fixStored(Database $db): int
    {
        $cats = self::categoryIds($db);
        if (!$cats) {
            return 0;
        }
        $in = implode(',', array_map('intval', $cats));
        $rows = $db->all("SELECT id, short_description, description, seo_description FROM products
            WHERE category_id IN ($in) OR id IN (SELECT product_id FROM product_categories WHERE category_id IN ($in))");
        $n = 0;
        foreach ($rows as $r) {
            $new = [];
            foreach (['short_description', 'description', 'seo_description'] as $col) {
                $v = (string) $r[$col];
                $f = self::fix($v);
                if ($f !== $v) {
                    $new[$col] = $f;
                }
            }
            if ($new) {
                $db->update('products', $new, ['id' => (int) $r['id']]);
                $n++;
            }
        }
        return $n;
    }
}
