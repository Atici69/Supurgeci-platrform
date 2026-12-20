<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Ürünlerin kategorisini adına bakarak denetler ve "kendi kategorisini" önerir.
 *
 * - Cihazlar (robot süpürge, dikey süpürge, ıslak-kuru, şarjlı el süpürgesi, hava temizleyici, airfryer)
 *   mağazanın kendi ana kategorilerine gider: Robot Süpürgeler, Dikey Süpürgeler… Tedarikçinin açtığı
 *   "Ev Aletleri > Süpürgeler > Dikey Süpürge" gibi dallarda kalanlar buraya taşınır.
 * - Yedek parça ve bataryalar marka kategorisinde durmalı: "Roborock … Uyumlu Fırça" Xiaomi kategorisindeyse
 *   Roborock'unkine gider. Ürünün adında kategorinin markası geçiyorsa dokunulmaz.
 * - Deterjan gibi diğer türler ancak tamamen başka türden ürünlerin olduğu bir kategoriye düşmüşse,
 *   o türün çoğunun durduğu kategoriye önerilir.
 * Emin olunmayan ürünlere (türü anlaşılmayan) hiç dokunulmaz.
 */
final class CategoryAudit
{
    /** cihaz türü => [koşul deseni => aday kategori adresleri (öncelik sırasıyla)] */
    private const DEVICE_TARGETS = [
        'robot' => [['/istasyon/u', ['istasyonlu-robot-supurge', 'robot-supurgeler']], ['', ['robot-supurgeler']]],
        'dikey' => [['/şarjlı|kablosuz|akülü|akulu|bataryalı/u', ['kablosuz-dikey-supurge', 'dikey-supurgeler']], ['', ['dikey-supurgeler']]],
        'islak' => [['', ['islak-kuru-supurge', 'dikey-supurgeler', '@islak-kuru-supurgeler']]],
        'el' => [['', ['sarjli-el-supurgeleri']]],
        'hava' => [['', ['hava-temizleyici', '@hava-temizleyici-2']]],
        'airfryer' => [['', ['airfryer']]],
    ];

    public const TYPES = ['robot' => 'Robot süpürge', 'dikey' => 'Dikey süpürge', 'islak' => 'Islak-kuru süpürge', 'el' => 'Şarjlı el süpürgesi',
        'hava' => 'Hava temizleyici', 'airfryer' => 'Airfryer', 'part' => 'Yedek parça', 'batarya' => 'Batarya', 'deterjan' => 'Deterjan',
        'cam' => 'Cam silme robotu', 'other' => 'Diğer'];

    /** Adında geçince ürünün parça/aksesuar olduğunu gösteren kelimeler (cihaz adlarında tek başına geçmezler). */
    private const PART_NOUNS = 'fırça|fırçası|fırçaları|fırcası|filtre|filtresi|filtreleri|bez|bezi|bezleri|torba|torbası|torbaları|'
        . 'tekerlek|tekerleği|tekerlekleri|tampon|tamponu|aparat|aparatı|aparatları|hazne|haznesi|kapak|kapağı|sensör|sensörü|'
        . 'rampa|rampası|ayak|ayağı|ayakları|anakart|adaptör|adaptörü|hortum|hortumu|başlık|başlığı|ped|pedi|pedleri|conta|contası|'
        . 'lastik|lastiği|şarj istasyonu|şarj ünitesi|şarj aleti|kablosu|motoru|yedek parça';

    /** Marka kategorisi adında model sayılmayan genel kelimeler. */
    private const GENERIC_WORDS = ['robot', 'süpürge', 'süpürgeler', 'yedek', 'parça', 'parçaları', 'parçası', 'batarya', 'bataryaları',
        'uyumlu', 'serisi', 've', '-', '&', 'için', 'teknik', 'servis'];

    /** @var array<int, array<string, mixed>> */
    private array $cats = [];
    /** @var array<string, int> */
    private array $bySlug = [];
    /** @var array<int, int> kategori => doğrudan ürün sayısı */
    private array $direct = [];

    public function __construct(private App $app)
    {
    }

    private static function words(string $list): string
    {
        return '/(?<!\pL)(?:' . $list . ')(?!\pL)/u';
    }

    public static function type(string $name): string
    {
        $n = tr_lower($name);
        $n = (string) preg_replace('/^süpürgeci\s+/u', '', $n);
        if (preg_match('/deterjan|temizlik sıvısı|temizleme sıvısı|solüsyon/u', $n)) {
            return 'deterjan';
        }
        // Türkçede ürünün ne olduğu adın sonunda söylenir: "… Robot Süpürge Ana Fırça" fırçadır,
        // "… Ekstra Batarya IP3257 Şarjlı Dikey Süpürge" süpürgedir. En son geçen tür kazanır.
        $patterns = [
            'batarya' => self::words('batarya|bataryası|bataryasi|pil|pili'),
            'part' => self::words('parça|parçası|parçaları|parca|' . self::PART_NOUNS),
            'cam' => '/cam silme/u',
            'robot' => '/robot\s+süpürge|robot\s+supurge|robot vacuum/u',
            'dikey' => '/(dikey|dik)\s+(moplu\s+)?süpürge|stick vacuum|(şarjlı|kablosuz|kablolu|akülü)\s+süpürge|şarj edilebilir süpürge/u',
            'islak' => '/ıslak\s*(ve|&)?\s*kuru|islak\s*(ve|&)?\s*kuru|zemin yıkama|silme makinesi|süpürme makinesi|moplu süpürge/u',
            'el' => '/el\s+süpürge/u',
            'hava' => '/hava temizleyici/u',
            'airfryer' => '/airfryer|air fryer|fritöz/u',
        ];
        $best = 'other';
        $bestPos = -1;
        foreach ($patterns as $type => $re) {
            if (preg_match_all($re, $n, $m, PREG_OFFSET_CAPTURE)) {
                $last = end($m[0]);
                $pos = $last[1] + strlen($last[0]);   // eşleşmenin bittiği yer
                if ($pos > $bestPos) {
                    [$best, $bestPos] = [$type, $pos];
                }
            }
        }
        // "Uyumlu", "muadil", "yedek" ürünün adı değil niteliğidir: cihaz adından sonra geçiyorsa ürün o cihazın parçasıdır
        // ("Roborock S7 Robot Süpürge Uyumlu 4'lü Set"), hiç tür yoksa yine parçadır
        if (preg_match_all(self::words('uyumlu|muadil|yedek'), $n, $mm, PREG_OFFSET_CAPTURE)) {
            $modPos = end($mm[0])[1];
            if ($best === 'other' || (isset(self::DEVICE_TARGETS[$best]) && $modPos > $bestPos - 1)) {
                return 'part';
            }
        }
        // "Islak Kuru Şarjlı Dikey Süpürge" dikey süpürgedir
        if ($best === 'islak' && preg_match($patterns['dikey'], $n)) {
            return 'dikey';
        }
        return $best;
    }

    private function load(): void
    {
        if ($this->cats) {
            return;
        }
        $db = $this->app->db();
        foreach ($db->all('SELECT id, parent_id, name, slug, active FROM categories') as $c) {
            $this->cats[(int) $c['id']] = $c;
            $this->bySlug[(string) $c['slug']] = (int) $c['id'];
        }
        foreach ($db->all('SELECT category_id, COUNT(*) AS n FROM products GROUP BY category_id') as $r) {
            $this->direct[(int) $r['category_id']] = (int) $r['n'];
        }
    }

    /** @return list<int> kategori ve üstleri */
    private function ancestry(int $id): array
    {
        $out = [];
        $guard = 0;
        while ($id && isset($this->cats[$id]) && $guard++ < 20) {
            $out[] = $id;
            $id = (int) $this->cats[$id]['parent_id'];
        }
        return $out;
    }

    private function subtreeCount(int $id): int
    {
        $n = $this->direct[$id] ?? 0;
        foreach ($this->cats as $cid => $c) {
            if ((int) $c['parent_id'] === $id) {
                $n += $this->subtreeCount($cid);
            }
        }
        return $n;
    }

    /** Cihaz türü için hedef kategori (yoksa 0). "@" ile başlayan adaylardan en çok ürünü olan seçilir. */
    private function deviceTarget(string $type, string $name): int
    {
        $n = tr_lower($name);
        foreach (self::DEVICE_TARGETS[$type] ?? [] as [$cond, $slugs]) {
            if ($cond !== '' && !preg_match($cond, $n)) {
                continue;
            }
            $best = 0;
            $bestCount = -1;
            foreach ($slugs as $slug) {
                $pick = str_starts_with($slug, '@');
                $id = $this->bySlug[ltrim($slug, '@')] ?? 0;
                if (!$id || !(int) $this->cats[$id]['active']) {
                    continue;
                }
                if (!$pick) {
                    return $id;
                }
                $c = $this->subtreeCount($id);
                if ($c > $bestCount) {
                    [$best, $bestCount] = [$id, $c];
                }
            }
            if ($best) {
                return $best;
            }
        }
        return 0;
    }

    /** "Roborock Robot Süpürge Yedek Parçaları" → ['roborock']; "Eufy - Anker …" → ['eufy', 'anker']. @return list<string> */
    private static function brandKeys(string $catName): array
    {
        $n = tr_lower($catName);
        if (!preg_match('/^(.+?)\s+(robot\s+süpürge|süpürge|batarya|yedek)/u', $n, $m)) {
            return [];
        }
        $prefix = trim($m[1]);
        if (in_array($prefix, ['robot', 'dikey', 'ıslak kuru', 'şarjlı el', 'kablosuz'], true)) {
            return [];
        }
        $parts = array_map('trim', preg_split('/\s*[-–\/&]\s*/u', $prefix) ?: []);
        return array_values(array_filter(array_map(fn($p) => (string) (preg_split('/\s+/u', $p)[0] ?? ''), $parts)));
    }

    /** @param string $lowerName tr_lower ile küçültülmüş ürün adı */
    private static function mentions(string $lowerName, string $key): bool
    {
        if ($key === '' || !str_contains($lowerName, $key)) {
            return false;   // hızlı ön eleme
        }
        return (bool) preg_match('/(?<![\pL\pN])' . preg_quote($key, '/') . '(?![\pL\pN])/u', $lowerName);
    }

    /**
     * Önerilen taşımalar.
     * @return list<array{id: int, name: string, type: string, from: int, from_name: string, to: int, to_name: string, why: string}>
     */
    public function suggestions(int $limit = 5000): array
    {
        $this->load();
        $db = $this->app->db();
        $products = $db->all('SELECT id, name, category_id FROM products ORDER BY id');
        $typeOf = [];
        $catTypes = [];   // kategori => tür => sayı
        foreach ($products as $p) {
            $t = self::type((string) $p['name']);
            $typeOf[(int) $p['id']] = $t;
            $catTypes[(int) $p['category_id']][$t] = ($catTypes[(int) $p['category_id']][$t] ?? 0) + 1;
        }
        // yedek parça / batarya marka kategorileri
        $brandCats = ['part' => [], 'batarya' => []];
        foreach ($this->cats as $id => $c) {
            if (!(int) $c['active']) {
                continue;
            }
            $keys = self::brandKeys((string) $c['name']);
            if (!$keys) {
                continue;
            }
            $kind = str_contains(tr_lower((string) $c['name']), 'batarya') ? 'batarya' : (preg_match('/yedek|parça/u', tr_lower((string) $c['name'])) ? 'part' : '');
            if ($kind) {
                $words = array_values(array_filter(preg_split('/[\s()]+/u', tr_lower((string) $c['name'])) ?: [],
                    fn($w) => $w !== '' && !in_array($w, self::GENERIC_WORDS, true)));
                $brandCats[$kind][$id] = ['keys' => $keys, 'words' => $words];
            }
        }
        // diğer türler için o türün çoğunun durduğu kategori
        $home = [];
        foreach ($catTypes as $cid => $types) {
            foreach ($types as $t => $n) {
                if (!isset($home[$t]) || $n > $home[$t][1]) {
                    $home[$t] = [$cid, $n];
                }
            }
        }

        $out = [];
        $repair = [];
        foreach ($products as $p) {
            $pid = (int) $p['id'];
            $cid = (int) $p['category_id'];
            $t = $typeOf[$pid];
            $name = (string) $p['name'];
            $lname = tr_lower($name);
            $to = 0;
            $why = '';
            $repair[$cid] ??= $this->repeatedPathTarget($cid);
            if (!isset(self::DEVICE_TARGETS[$t]) && $repair[$cid]) {
                $to = $repair[$cid];
                $why = 'kategori yolu iki kez yazılmış, doğru kategoriye';
            } elseif (isset(self::DEVICE_TARGETS[$t])) {
                $target = $this->deviceTarget($t, $name);
                if ($target && !in_array($target, $this->ancestry($cid), true)) {
                    // hedefin altındaki bir kategorideyse (ör. Robot Süpürgeler > Roborock) zaten doğru yerde
                    $to = $target;
                    $why = self::TYPES[$t] . ' kendi ana kategorisine';
                }
            } elseif (isset($brandCats[$t]) && $brandCats[$t]) {
                $cur = $brandCats[$t][$cid] ?? null;
                $fits = $cur && array_filter($cur['keys'], fn($k) => self::mentions($lname, $k));
                if (!$fits) {
                    // adında hangi markanın kategorisi daha çok kelimeyle geçiyorsa
                    $best = 0;
                    $bestScore = 0;
                    foreach ($brandCats[$t] as $bid => $b) {
                        if (!array_filter($b['keys'], fn($k) => self::mentions($lname, $k))) {
                            continue;
                        }
                        // model kategorisi (ör. "Dreame Bot L10S Ultra Batarya") ancak adındaki model kelimelerinin hepsi
                        // üründe geçiyorsa seçilir; yoksa markanın genel kategorisi kalır
                        foreach ($b['words'] as $w) {
                            if (!self::mentions($lname, $w)) {
                                continue 2;
                            }
                        }
                        $score = count($b['words']) * 100000 + ($this->direct[$bid] ?? 0);
                        if ($score > $bestScore) {
                            [$best, $bestScore] = [$bid, $score];
                        }
                    }
                    $sameBranch = $best && $cid && (in_array($best, $this->ancestry($cid), true) || in_array($cid, $this->ancestry($best), true));
                    if ($best && $best !== $cid && !$sameBranch && ($cur || !$cid || $this->isWrongType($catTypes[$cid] ?? [], $t))) {
                        $to = $best;
                        $why = $cur ? 'başka markanın kategorisinde' : self::TYPES[$t] . ' marka kategorisine';
                    }
                }
            } elseif (in_array($t, ['deterjan', 'cam', 'part', 'batarya'], true) && isset($home[$t]) && $home[$t][0] !== $cid
                && $this->isWrongType($catTypes[$cid] ?? [], $t)) {
                $to = $home[$t][0];
                $why = self::TYPES[$t] . ' ürünlerinin durduğu kategoriye';
            }
            if ($to && isset($this->cats[$to])) {
                $out[] = ['id' => $pid, 'name' => $name, 'type' => $t, 'from' => $cid, 'from_name' => $this->path($cid), 'to' => $to,
                    'to_name' => $this->path($to), 'why' => $why];
                if (count($out) >= $limit) {
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * "A › B › C › A › B" gibi aynı adların yeniden geçtiği yollarda ürünün asıl yeri tekrardan önceki son kategoridir (C).
     * 0: yol düzgün.
     */
    public function repeatedPathTarget(int $cid): int
    {
        $this->load();
        $chain = array_reverse($this->ancestry($cid));   // kökten yaprağa
        $seen = [];
        foreach ($chain as $i => $id) {
            $key = slugify(tr_lower((string) $this->cats[$id]['name']), '');
            if (isset($seen[$key])) {
                return $i > 0 ? (int) $chain[$i - 1] : 0;
            }
            $seen[$key] = true;
        }
        return 0;
    }

    /** Kategoride bu türden ürün çok azsa (%15'ten az) ürün yanlış yerdedir. @param array<string, int> $types */
    private function isWrongType(array $types, string $t): bool
    {
        $total = array_sum($types);
        return $total > 0 && (($types[$t] ?? 0) / $total) < 0.15;
    }

    public function path(int $id): string
    {
        $this->load();
        if (!$id || !isset($this->cats[$id])) {
            return 'Kategorisiz';
        }
        return implode(' › ', array_reverse(array_map(fn($c) => (string) $this->cats[$c]['name'], $this->ancestry($id))));
    }

    /**
     * Seçilen önerileri uygular. Ana kategori değişir; ek kategori bağlantılarından eskisi kaldırılır.
     * @param list<int>|null $ids null: tüm öneriler
     * @return int taşınan ürün sayısı
     */
    public function apply(?array $ids = null): int
    {
        $db = $this->app->db();
        $want = $ids === null ? null : array_flip(array_map('intval', $ids));
        $moved = 0;
        $now = $db->now();
        foreach ($this->suggestions(100000) as $s) {
            if ($want !== null && !isset($want[$s['id']])) {
                continue;
            }
            $db->update('products', ['category_id' => $s['to'], 'updated_at' => $now], ['id' => $s['id']]);
            $db->query('DELETE FROM product_categories WHERE product_id = ? AND category_id = ?', [$s['id'], $s['from']]);
            $moved++;
        }
        if ($moved) {
            $this->app->container->get('catalog')->flush();
        }
        return $moved;
    }
}
