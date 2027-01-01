<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

/**
 * Ürün açıklaması şablonu: tedarikçiden (XML) gelen dağınık açıklamayı, ürün özelliklerini ve mağaza ayarlarını
 * her üründe aynı bölümlere ayırır:
 *
 *   Ürün hakkında · Öne çıkan özellikler · Kutu / paket içeriği · Uyumlu modeller · (parçalarda) Ne işe yarar,
 *   Ne zaman değiştirilir, Nasıl takılır · Teknik özellikler · Garanti, kargo ve iade
 *
 * Kural: üründe olmayan bilgi uydurulmaz. Her bölüm yalnızca ürünün kendi açıklamasından, teknik özelliklerinden
 * ya da mağaza ayarlarından (kargo sınırı, iade süresi…) doldurulur; verisi olmayan bölüm boş döner ve sayfada gizlenir.
 * Kayıtlı açıklama değişmez; şablon sayfa gösterilirken uygulanır (yeni gelen ürünlere de kendiliğinden uygulanır).
 */
final class ProductDescription
{
    public const ROBOT = 'robot';
    public const DIKEY = 'dikey';
    public const ROBOT_PART = 'robot_part';
    public const DIKEY_PART = 'dikey_part';
    public const OTHER = 'other';

    /** Cihazlarda "öne çıkan özellikler" için teknik özelliklerden seçilecek anahtarlar (sırayla). */
    private const HIGHLIGHT_KEYS = [
        'emiş gücü', 'emme gücü', 'batarya', 'pil kapasitesi', 'çalışma süresi', 'batarya süresi', 'toz haznesi', 'toz haznesi kapasitesi',
        'su haznesi', 'temiz su', 'su tankı', 'navigasyon', 'lazer navigasyon', 'engel tanıma', 'engel algılama', 'kamera', 'baz istasyonu',
        'toz istasyonu', 'otomatik boşaltma', 'filtre tipi', 'yıkanabilir filtre', 'ses seviyesi', 'uygulama', 'özel nitelikler',
        'temizleyebileceği alan', 'etki alanı', 'ağırlık',
    ];

    /** Kutu içeriği sayılan özellik anahtarları */
    private const BOX_KEYS = '/^(kutu|paket|set)\s*içeri|^kutu içinde|^paket içinde/u';

    /**
     * @param array<string, mixed> $p Catalog::find çıktısı (name, brand_name, model, sku, barcode, short_description, description,
     *                                specs, warranty_months, item_condition)
     * @param array{free_limit?: float, dispatch?: string, exchange_days?: int, return_url?: string, parts_url?: string, parts_label?: string} $store
     * @return array<string, mixed>
     */
    public static function build(array $p, string $rootSlug, array $store = []): array
    {
        $kind = self::kind($p, $rootSlug);
        $parsed = self::parse((string) ($p['description'] ?? ''));

        // Teknik özellikler: ürün özellikleri + açıklamadaki tablo (aynı anahtar bir kez)
        $specs = self::mergeSpecs((array) ($p['specs'] ?? []), $parsed['table']);

        // Kutu / paket içeriği
        $box = $parsed['box'];
        foreach ($specs as $i => $s) {
            if (preg_match(self::BOX_KEYS, tr_lower($s['k']))) {
                if (!$box) {
                    $box = self::splitList($s['v']);
                }
                unset($specs[$i]);
            }
        }
        $specs = array_values($specs);

        // Garanti bilgisi özelliklerde yazıyorsa garanti bölümüne alınır
        $makerWarranty = '';
        foreach ($specs as $i => $s) {
            if (preg_match('/^(üretici garantisi|garanti süresi|garanti)$/u', tr_lower($s['k']))) {
                $makerWarranty = $s['v'];
                unset($specs[$i]);
            }
        }
        $specs = array_values($specs);

        // Açıklamadaki "Emiş gücü: 10000 Pa" gibi satırlar tabloda yoksa tabloya da eklenir
        $specs = self::mergeSpecs($specs, $parsed['features_kv']);

        // Kimlik satırları (yalnızca üründe yazanlar)
        $specs = self::identityRows($p, $specs);

        // Öne çıkanlar: önce açıklamanın kendi özellik listesi, yoksa teknik özelliklerden seçilenler
        $highlights = [];
        foreach ($parsed['features_kv'] as $f) {
            $highlights[] = $f['k'] . ': ' . $f['v'];
        }
        $highlights = array_merge($highlights, $parsed['features']);
        if (!$highlights && in_array($kind, [self::ROBOT, self::DIKEY, self::OTHER], true)) {
            $highlights = self::highlightsFromSpecs($specs);
        }
        $highlights = array_slice(self::unique($highlights), 0, 8);

        // Tanıtım: kısa açıklama, yoksa açıklamanın ilk paragrafları (ürün adını tekrar eden satır atlanır)
        $intro = [];
        $short = trim(strip_tags((string) ($p['short_description'] ?? '')));
        if ($short !== '' && !self::repeatsName($short, (string) $p['name'])) {
            $intro[] = $short;
        }
        foreach ($parsed['intro'] as $line) {
            if (!self::repeatsName($line, (string) $p['name']) && !in_array($line, $intro, true)) {
                $intro[] = $line;
            }
        }

        $sections = [];
        if ($intro) {
            $sections[] = ['id' => 'urun-hakkinda', 'title' => 'Ürün hakkında', 'type' => 'paras', 'items' => $intro];
        }
        if ($highlights) {
            $sections[] = ['id' => 'one-cikanlar', 'title' => 'Öne çıkan özellikler', 'type' => 'bullets', 'items' => $highlights];
        }
        if ($box) {
            $sections[] = ['id' => 'kutu-icerigi', 'title' => self::isPart($kind) ? 'Paket içeriği' : 'Kutu içeriği', 'type' => 'bullets', 'items' => $box];
        }
        if ($parsed['compat'] !== []) {
            $sections[] = ['id' => 'uyumlu-modeller', 'title' => 'Uyumlu modeller', 'type' => 'paras', 'items' => $parsed['compat']];
        }
        foreach ($parsed['blocks'] as $b) {
            $sections[] = $b;
        }
        if ($specs) {
            $sections[] = ['id' => 'teknik-ozellikler', 'title' => 'Teknik özellikler', 'type' => 'table', 'items' => $specs];
        }
        if ($service = self::service($p, $kind, $store, $makerWarranty)) {
            $sections[] = ['id' => 'garanti-kargo', 'title' => 'Garanti, kargo ve iade', 'type' => 'service', 'items' => $service];
        }
        if (self::isPart($kind) && !empty($store['parts_url']) && !empty($store['parts_label'])) {
            $sections[] = ['id' => 'diger-parcalar', 'title' => '', 'type' => 'link', 'items' => [['label' => (string) $store['parts_label'], 'url' => (string) $store['parts_url']]]];
        }

        // Dikey süpürge parçalarında içe aktarmadan kalan "robot" ifadeleri düzeltilir (bizim yazdıklarımız zaten doğru)
        if ($kind === self::DIKEY_PART) {
            $sections = self::mapText($sections, fn(string $s) => StickPartText::fix($s));
        }
        $summary = '';
        foreach ($sections as $sec) {
            if ($sec['id'] === 'urun-hakkinda' || $sec['id'] === 'one-cikanlar') {
                $summary = $sec['id'] === 'urun-hakkinda' ? $sec['items'][0] : implode(', ', array_slice($sec['items'], 0, 4));
                break;
            }
        }
        return ['kind' => $kind, 'sections' => $sections, 'summary' => $summary];
    }

    /** Ürünün türü: ana kategori kökünden, kök yoksa adından. */
    public static function kind(array $p, string $rootSlug): string
    {
        $byRoot = [
            CategoryLayout::ROBOT => self::ROBOT, CategoryLayout::DIKEY => self::DIKEY,
            CategoryLayout::ROBOT_PARTS => self::ROBOT_PART, CategoryLayout::DIKEY_PARTS => self::DIKEY_PART,
            CategoryLayout::OTHER => self::ROBOT_PART,
        ];
        if (isset($byRoot[$rootSlug])) {
            return $byRoot[$rootSlug];
        }
        return match (CategoryAudit::type((string) ($p['name'] ?? ''))) {
            'robot', 'cam' => self::ROBOT,
            'dikey', 'islak', 'el' => self::DIKEY,
            'part', 'batarya', 'deterjan' => self::ROBOT_PART,
            default => self::OTHER,
        };
    }

    public static function isPart(string $kind): bool
    {
        return $kind === self::ROBOT_PART || $kind === self::DIKEY_PART;
    }

    /* ------------------------------------------------------------------ açıklamayı ayrıştırma */

    /**
     * @return array{intro: list<string>, features: list<string>, features_kv: list<array{k: string, v: string}>, box: list<string>,
     *               compat: list<string>, blocks: list<array<string, mixed>>, table: list<array{k: string, v: string}>}
     */
    public static function parse(string $html): array
    {
        $out = ['intro' => [], 'features' => [], 'features_kv' => [], 'box' => [], 'compat' => [], 'blocks' => [], 'table' => []];
        $html = trim($html);
        if ($html === '') {
            return $out;
        }
        // Çift kodlanmış HTML ("&lt;br&gt;")
        if (substr_count($html, '&lt;') >= 1 && substr_count($html, '<') < substr_count($html, '&lt;')) {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $html = (string) preg_replace('~<(script|style|iframe|object|embed|form|svg)\b[^>]*>.*?</\1>~isu', '', $html);

        // Tablolar → teknik özellik satırları
        if (preg_match_all('~<table\b.*?</table>~isu', $html, $tables)) {
            foreach ($tables[0] as $t) {
                preg_match_all('~<tr\b[^>]*>(.*?)</tr>~isu', $t, $rows);
                foreach ($rows[1] as $row) {
                    preg_match_all('~<t[hd]\b[^>]*>(.*?)</t[hd]>~isu', $row, $cells);
                    $c = array_map(fn($x) => self::plain($x), $cells[1]);
                    if (count($c) >= 2 && $c[0] !== '' && $c[1] !== '') {
                        $out['table'][] = ['k' => $c[0], 'v' => $c[1]];
                    }
                }
            }
            $html = (string) preg_replace('~<table\b.*?</table>~isu', "\n", $html);
        }

        // Yapıyı satırlara çevir: başlıklar "## ", madde "- "
        $html = (string) preg_replace('~<h[1-6]\b[^>]*>(.*?)</h[1-6]>~isu', "\n## $1\n", $html);
        $html = (string) preg_replace('~<li\b[^>]*>(.*?)</li>~isu', "\n- $1\n", $html);
        $html = (string) preg_replace_callback('~<p\b[^>]*>\s*<(strong|b)\b[^>]*>(.*?)</\1>\s*</p>~isu',
            fn($m) => mb_strlen(self::plain($m[2])) <= 70 ? "\n## " . $m[2] . "\n" : $m[0], $html);
        $html = (string) preg_replace('~<br\s*/?>|</p>|</div>|</ul>|</ol>|</blockquote>~iu', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r", "\xc2\xa0"], ["\n", ' '], $text);
        // İçe aktarmadan kalan yazı hâlinde "br" (ör. "Temel Özellikler br Emiş Gücü: …")
        if (preg_match_all('~(?<![\p{L}\d])br(?![\p{L}\d])~u', $text) >= 2) {
            $text = (string) preg_replace('~[ \t]*(?<![\p{L}\d])br(?![\p{L}\d])[ \t]*~u', "\n", $text);
        }

        $lines = [];
        foreach (explode("\n", $text) as $l) {
            $l = trim((string) preg_replace('/[ \t]+/u', ' ', $l));
            if ($l !== '' && $l !== '-' && $l !== '##') {
                $lines[] = $l;
            }
        }

        // Başlıklara göre bloklar
        $blocks = [['title' => '', 'lines' => []]];
        foreach ($lines as $l) {
            if (str_starts_with($l, '## ')) {
                $blocks[] = ['title' => trim(substr($l, 3)), 'lines' => []];
                continue;
            }
            if (self::looksLikeHeading($l)) {
                $blocks[] = ['title' => rtrim($l, ': '), 'lines' => []];
                continue;
            }
            $blocks[count($blocks) - 1]['lines'][] = $l;
        }

        foreach ($blocks as $b) {
            self::classify($b['title'], $b['lines'], $out);
        }
        $out['features_kv'] = self::uniqueKv($out['features_kv']);
        $out['features'] = self::unique($out['features']);
        return $out;
    }

    /** @param list<string> $lines @param array<string, mixed> $out */
    private static function classify(string $title, array $lines, array &$out): void
    {
        $t = tr_lower($title);
        $items = array_map(fn($l) => ltrim($l, "-•*· \t"), $lines);
        $items = array_values(array_filter($items, fn($l) => $l !== '' && !self::isPromoLine($l)));

        if ($title !== '' && self::isPromoLine($title)) {
            return;   // "… için başka parça mı lazım?" ve "Tümünü gör →" satırları: yerine gerçek bağlantı konur
        }
        if (preg_match('/teknik özellik/u', $t)) {
            foreach ($items as $l) {
                if ($kv = self::kv($l)) {
                    $out['table'][] = $kv;
                }
            }
            return;
        }
        if (preg_match('/(kutu|paket|set)\s*içeri|kutu içinde|paket içinde/u', $t)) {
            foreach ($items as $l) {
                $out['box'] = array_merge($out['box'], self::splitList($l));
            }
            return;
        }
        if (preg_match('/uyumlu (model|cihaz)|uyumluluk/u', $t)) {
            $out['compat'] = array_merge($out['compat'], $items);
            return;
        }
        if (preg_match('/^(temel |öne çıkan |ürün |genel )?özellik(ler)?i?$/u', $t)) {
            self::features($items, $out);
            return;
        }
        if ($title !== '') {
            $isSteps = (bool) preg_match('/nasıl takılır|nasıl değiştirilir|kurulum|montaj|takma|kullanım (adımları|şekli)/u', $t);
            if ($isSteps) {
                $steps = [];
                foreach ($items as $l) {
                    $steps = array_merge($steps, self::sentences($l));
                }
                if ($steps) {
                    $out['blocks'][] = ['id' => 'nasil-takilir', 'title' => self::sentenceCase($title), 'type' => 'steps', 'items' => $steps];
                }
                return;
            }
            if (!$items) {
                return;
            }
            $allKv = array_filter($items, fn($l) => self::kv($l) !== null);
            $out['blocks'][] = ['id' => self::slug($title), 'title' => self::sentenceCase($title),
                'type' => count($allKv) === count($items) && count($items) > 1 ? 'bullets' : 'paras', 'items' => $items];
            return;
        }
        // Başlıksız ilk bölüm
        foreach ($items as $l) {
            $kv = self::kv($l);
            if ($kv && preg_match('/^(kutu|paket|set)\s*içeri/u', tr_lower($kv['k']))) {
                $out['box'] = array_merge($out['box'], self::splitList($kv['v']));
            } elseif ($kv && preg_match('/^uyumlu (model|cihaz)/u', tr_lower($kv['k']))) {
                $out['compat'][] = $kv['v'];
            } elseif ($kv) {
                $out['features_kv'][] = $kv;
            } else {
                $out['intro'][] = $l;
            }
        }
    }

    /** @param list<string> $items @param array<string, mixed> $out */
    private static function features(array $items, array &$out): void
    {
        foreach ($items as $l) {
            $kv = self::kv($l);
            if ($kv && preg_match('/^(kutu|paket|set)\s*içeri/u', tr_lower($kv['k']))) {
                $out['box'] = array_merge($out['box'], self::splitList($kv['v']));
            } elseif ($kv) {
                $out['features_kv'][] = $kv;
            } elseif (!preg_match('/:\s*$/u', $l)) {
                $out['features'][] = $l;
            }
        }
    }

    /** "Emiş Gücü: 10000 pa" → [k, v]; boş değerli ("Boyut :") satırlar null */
    public static function kv(string $line): ?array
    {
        if (!preg_match('/^([^:.!?]{2,45}?)\s*:\s*(.+)$/u', $line, $m)) {
            return null;
        }
        $k = trim($m[1]);
        $v = trim($m[2]);
        if ($v === '' || mb_strlen($v) > 200 || preg_match('~^//~', $v) || str_word_count($k) > 7) {
            return null;
        }
        return ['k' => $k, 'v' => $v];
    }

    private static function looksLikeHeading(string $l): bool
    {
        $low = tr_lower(rtrim($l, ': '));
        if (preg_match('/^(temel özellikler|özellikler|öne çıkan özellikler|teknik özellikler|kutu içeriği|paket içeriği|set içeriği|uyumlu modeller|nasıl takılır|kullanım)$/u', $low)) {
            return true;
        }
        // Kısa soru satırı: "Ne Zaman Değiştirilir?", "Setteki Parçalar Ne İşe Yarar?"
        return mb_strlen($l) <= 80 && str_ends_with($l, '?') && !preg_match('/[.!]/u', rtrim($l, '?'));
    }

    private static function isPromoLine(string $l): bool
    {
        $low = tr_lower($l);
        return str_contains($l, '→') || (bool) preg_match('/başka parça mı lazım|parçalarını gör|tümünü gör|tüm .* gör$/u', $low);
    }

    /* ------------------------------------------------------------------ bölümler */

    /** @param list<array{k: string, v: string}> $specs @return list<string> */
    private static function highlightsFromSpecs(array $specs): array
    {
        $out = [];
        foreach (self::HIGHLIGHT_KEYS as $want) {
            foreach ($specs as $s) {
                $k = tr_lower($s['k']);
                if (!str_contains($k, $want) || isset($out[$k])) {
                    continue;
                }
                $v = trim($s['v']);
                $vl = tr_lower($v);
                if (in_array($vl, ['hayır', 'yok', '-', '0'], true)) {
                    continue;
                }
                if (in_array($vl, ['evet', 'var', 'mevcut'], true)) {
                    // "Yıkanabilir filtre: Evet", "Filtre tipi: Yıkanabilir" zaten yazıyorsa tekrar etmez
                    $said = tr_lower(implode(' ', $out));
                    $words = preg_split('/\s+/u', $k) ?: [];
                    if ($said !== '' && !array_filter($words, fn($w) => !str_contains($said, $w))) {
                        continue;
                    }
                    $out[$k] = $s['k'];               // "Lazer navigasyon"
                } elseif (preg_match('/^[\d.,]+$/u', $v)) {
                    continue;                          // birimi yazmayan sayı: birimi uydurmayalım
                } else {
                    $out[$k] = $s['k'] . ': ' . $v;
                }
                break;
            }
            if (count($out) >= 6) {
                break;
            }
        }
        return array_values($out);
    }

    /** @return list<array{k: string, v: string}> */
    private static function identityRows(array $p, array $specs): array
    {
        $have = array_map(fn($s) => tr_lower($s['k']), $specs);
        $rows = [];
        $add = function (string $k, string $v, array $aliases) use (&$rows, $have) {
            $v = trim($v);
            if ($v === '' || array_intersect(array_map('tr_lower', $aliases), $have)) {
                return;
            }
            $rows[] = ['k' => $k, 'v' => $v];
        };
        $add('Marka', (string) ($p['brand_name'] ?? ''), ['marka', 'üretici firma', 'üretici']);
        $add('Model', (string) ($p['model'] ?? ''), ['model', 'model adı']);
        if (preg_match('/parça kodu[:\s-]*([A-Z0-9][A-Z0-9\/.-]{2,})/iu', (string) $p['name'], $m)) {
            $add('Parça kodu', $m[1], ['parça kodu', 'parça no', 'manufacturer part number (mpn)', 'mpn']);
        }
        // Stok kodu ve durum sayfanın üstünde zaten yazıyor. Yalnızca marka varsa tablo tek satırlık boş görünür: gizlenir.
        if (!$specs && count($rows) === 1 && $rows[0]['k'] === 'Marka') {
            return [];
        }
        return array_merge($rows, $specs);
    }

    /** @return list<array{icon: string, title: string, text: string, url?: string}> */
    private static function service(array $p, string $kind, array $store, string $makerWarranty): array
    {
        $out = [];
        $months = (int) ($p['warranty_months'] ?? 0);
        $w = [];
        if ($months > 0) {
            $w[] = $months . ' ay garanti';
        }
        if ($makerWarranty !== '') {
            $w[] = 'Üretici garantisi: ' . $makerWarranty;
        }
        if ($w) {
            $out[] = ['icon' => 'shield', 'title' => 'Garanti', 'text' => implode('. ', $w) . '. Faturalı olarak gönderilir.'];
        }
        $cond = (string) ($p['item_condition'] ?? 'new');
        if ($cond === 'used' || $cond === 'refurbished') {
            $out[] = ['icon' => 'check', 'title' => Catalog::CONDITIONS[$cond] ?? 'İkinci el', 'text' => 'Bu ürün ' . tr_lower(Catalog::CONDITIONS[$cond] ?? 'ikinci el')
                . ' olarak satılmaktadır. Görünüm ve aksesuar durumu için fotoğraflara bakabilir, WhatsApp hattımızdan sorabilirsiniz.'];
        }
        $free = (float) ($store['free_limit'] ?? 0);
        $ship = [];
        if ($free > 0) {
            $ship[] = ((float) $p['price'] >= $free ? 'Bu üründe kargo ücretsizdir.' : number_format($free, floor($free) == $free ? 0 : 2, ',', '.') . ' TL ve üzeri siparişlerde kargo ücretsizdir.');
        } else {
            $ship[] = 'Kargo ücreti sepette gösterilir.';
        }
        if (!empty($store['dispatch'])) {
            $ship[] = 'Kargoya veriliş: ' . $store['dispatch'] . '.';
        }
        $ship[] = 'Kargo takip numarası e-posta ile gönderilir.';
        $out[] = ['icon' => 'truck', 'title' => 'Kargo', 'text' => implode(' ', $ship)];
        if (self::isPart($kind)) {
            $whose = $kind === self::DIKEY_PART ? 'süpürgenize' : 'robotunuza';
            $out[] = ['icon' => 'swap', 'title' => 'Uymazsa ücretsiz değişim', 'text' => 'Parça ' . $whose
                . ' uymazsa kullanılmamış olarak geri gönderin; doğru parçayı ek ücret almadan gönderelim.'];
        }
        $days = (int) ($store['exchange_days'] ?? 14);
        $ret = ['icon' => 'lock', 'title' => 'İade', 'text' => 'Teslimattan itibaren ' . $days . ' gün içinde iade talebi oluşturabilirsiniz.'];
        if (!empty($store['return_url'])) {
            $ret['url'] = (string) $store['return_url'];
        }
        $out[] = $ret;
        return $out;
    }

    /* ------------------------------------------------------------------ yardımcılar */

    /** @param list<array{k?: mixed, v?: mixed}> $a @param list<array{k?: mixed, v?: mixed}> $b @return list<array{k: string, v: string}> */
    private static function mergeSpecs(array $a, array $b): array
    {
        $out = [];
        $seen = [];
        foreach (array_merge($a, $b) as $s) {
            $k = trim((string) ($s['k'] ?? ''));
            $v = trim((string) ($s['v'] ?? ''));
            $key = tr_lower($k);
            if ($k === '' || $v === '' || $v === '-' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = ['k' => $k, 'v' => $v];
        }
        return $out;
    }

    /** "1 adet ana fırça, 2 adet HEPA filtre ve 2 adet yan fırça" → 3 madde @return list<string> */
    private static function splitList(string $s): array
    {
        $parts = preg_split('/\s*(?:,|;|\+|\s\/\s|\sve\s)\s*/u', trim($s, " .\t")) ?: [];
        return array_values(array_filter(array_map(fn($x) => self::ucfirst(trim($x, " .\t")), $parts), fn($x) => $x !== ''));
    }

    /** @return list<string> */
    private static function sentences(string $s): array
    {
        $parts = preg_split('/(?<=[.!])\s+(?=[\p{Lu}\d])/u', trim($s)) ?: [];
        return array_values(array_filter(array_map('trim', $parts), fn($x) => $x !== ''));
    }

    private static function repeatsName(string $line, string $name): bool
    {
        $l = tr_lower(trim($line, " .:"));
        return mb_strlen($l) < 80 && $l !== '' && str_contains(tr_lower($name), $l);
    }

    private static function plain(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** "NE ZAMAN DEĞİŞTİRİLİR?" / "Ne Zaman Değiştirilir?" → "Ne zaman değiştirilir?" */
    private static function sentenceCase(string $s): string
    {
        $s = trim($s, " :");
        $words = preg_split('/\s+/u', $s) ?: [];
        foreach ($words as $i => $w) {
            if ($i === 0) {
                $words[$i] = self::ucfirst(tr_lower($w));
                continue;
            }
            // Marka/model gibi büyük harf ve rakam içeren kelimeler korunur (HEPA, S7, V11)
            if (preg_match('/\d/u', $w) || (mb_strlen($w) <= 5 && $w === mb_strtoupper($w))) {
                continue;
            }
            $words[$i] = tr_lower($w);
        }
        return implode(' ', $words);
    }

    private static function ucfirst(string $s): string
    {
        $f = mb_substr($s, 0, 1);
        return ($f === 'i' ? 'İ' : mb_strtoupper($f)) . mb_substr($s, 1);
    }

    private static function slug(string $s): string
    {
        $s = strtr(tr_lower($s), ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u']);
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-') ?: 'bolum';
    }

    /** @param list<string> $a @return list<string> */
    private static function unique(array $a): array
    {
        $seen = [];
        $out = [];
        foreach ($a as $x) {
            $k = tr_lower(trim($x));
            if ($k !== '' && !isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = trim($x);
            }
        }
        return $out;
    }

    /** @param list<array{k: string, v: string}> $a @return list<array{k: string, v: string}> */
    private static function uniqueKv(array $a): array
    {
        $seen = [];
        $out = [];
        foreach ($a as $x) {
            $k = tr_lower($x['k']);
            if (!isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $x;
            }
        }
        return $out;
    }

    /** Bölümlerdeki bütün yazılara işlev uygular. @param list<array<string, mixed>> $sections */
    private static function mapText(array $sections, callable $fn): array
    {
        foreach ($sections as &$sec) {
            foreach ($sec['items'] as &$it) {
                if (is_string($it)) {
                    $it = $fn($it);
                } elseif (is_array($it)) {
                    foreach (['k', 'v', 'text', 'title', 'label'] as $f) {
                        if (isset($it[$f]) && is_string($it[$f])) {
                            $it[$f] = $fn($it[$f]);
                        }
                    }
                }
            }
            unset($it);
            if (!empty($sec['title'])) {
                $sec['title'] = $fn($sec['title']);
            }
        }
        unset($sec);
        return $sections;
    }
}
