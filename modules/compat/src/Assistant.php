<?php
declare(strict_types=1);

namespace Sp\Modules\Compat;

use Sp\Core\App;

/**
 * Parça asistanı: müşterinin serbest yazdığı soruyu ("Roborock S7'me hangi yan fırça uyar?") marka, model ve
 * parça türüne ayırır, katalogda o modele uyan parçaları bulur.
 *
 * Model bilgisi iki yerden gelir:
 *  1. Ürün adları. Tedarikçi parçaları "Süpürgeci Roborock S7 Robot Süpürge Uyumlu Yan Fırça" düzeninde adlandırıyor;
 *     marka ile "Uyumlu / Robot / Süpürge / parça adı" arasındaki kelimeler modeldir. Model listesi girilmemiş
 *     sitelerde de çalışır.
 *  2. Parça bulucunun model listesi (device_models ve diğer adları) ve elle yapılan eşleştirmeler.
 *
 * Sonuçlar yalnızca katalogdan gelir; hiçbir ürün, fiyat ya da uyumluluk uydurulmaz.
 * İsteğe bağlı yapay zeka yalnızca kurallarla anlaşılamayan soruda marka, model ve parça türünü ayıklamak için
 * çağrılır (Parça bulucu ayarlarından açılır, varsayılan kapalı). Ürün seçimi yine kurallarla yapılır.
 */
final class Assistant
{
    /** Parça türleri: anahtar => [etiket, sorudaki desen, ürün adındaki desen]. Desenler sadeleştirilmiş (aksansız, küçük harf) metinde aranır. Sıra önemli: özelden genele. */
    public const PARTS = [
        'yan_firca' => ['Yan fırça', '/\byan ?firca/', '/\byan ?firca/'],
        'ana_firca' => ['Ana fırça', '/\b(ana|silindir|merkez|rulo|orta|kauçuk|kaucuk) ?firca|\bana ?firca/', '/\b(ana|silindir|merkez|rulo|orta) ?firca/'],
        'firca' => ['Fırça', '/\bfirca/', '/\bfirca/'],
        'filtre' => ['Filtre', '/\b(filtre|hepa)/', '/\b(filtre|hepa)/'],
        'torba' => ['Toz torbası', '/\btorba/', '/\btorba/'],
        'mop' => ['Mop / paspas bezi', '/\b(mop|paspas|bez|bezi|ped|pedi)\b|\bpaspas|\bmop/', '/\b(mop|paspas|bez|bezi|bezleri|ped|pedi|pedleri)\b|\bpaspas|\bmop/'],
        'batarya' => ['Batarya', '/\b(batarya|pil|pili|aku|sarj tutmuyor|sarj olmuyor|cabuk bitiyor)/', '/\b(batarya|pil|pili)\b|\bbatarya/'],
        'tekerlek' => ['Tekerlek', '/\b(teker|tekerlek)/', '/\b(teker|tekerlek)/'],
        'sarj' => ['Şarj ve adaptör', '/\b(adaptor|sarj aleti|sarj unitesi|sarj istasyonu|sarj kablosu|kablo)/', '/\b(adaptor|sarj|kablo)/'],
        'hazne' => ['Hazne / su tankı', '/\b(hazne|haznesi|tank|tanki|toz kutusu)/', '/\b(hazne|tank|kutu|kutusu)/'],
        'sensor' => ['Sensör / kart', '/\b(sensor|lidar|lazer|anakart|kart)/', '/\b(sensor|lidar|lazer|anakart|kart|karti)\b/'],
        'fan' => ['Fan / motor', '/\b(fan|motor)/', '/\b(fan|fani|motor)/'],
        'deterjan' => ['Deterjan', '/\b(deterjan|solusyon|temizlik sivisi)/', '/\b(deterjan|solusyon)/'],
        'set' => ['Bakım seti', '/\b(set|seti|kit|paket|bakim)\b/', '/\b(set|seti|kit|paket)\b/'],
    ];

    /** Model adını bitiren kelimeler (ürün adında modelden sonra gelenler). */
    private const STOP = ['uyumlu', 'uyumludur', 'robot', 'robotu', 'dikey', 'supurge', 'supurgesi', 'supurgeler', 'islak', 'kuru', 'sarjli', 'kablosuz',
        'el', 'icin', 'ile', 'yedek', 'parca', 'parcasi', 'yan', 'ana', 'firca', 'fircasi', 'filtre', 'filtresi', 'hepa', 'mop', 'paspas', 'bez', 'bezi',
        'ped', 'pedi', 'batarya', 'bataryasi', 'pil', 'pili', 'toz', 'tekerlek', 'teker', 'set', 'seti', 'kit', 'paket', 'orijinal', 'muadil', 'yuksek',
        'kaliteli', 'beyaz', 'siyah', 'gri', 'adet', 'li', 'lu', 'lı', 'silindir', 'merkez', 'rulo', 'adaptor', 'sarj', 'hazne', 'tank', 'kutu',
        'sensor', 'fan', 'motor', 'deterjan', 'solusyon', 'aparat', 'aparati', 'baslik', 'hortum', 'boru', 'kapak', 'tutucu', 'temizlik', 'bakim',
        'serisi', 'series', 'model', 'modeli', 'modelleri', 'tum', 'icindir', 've', 'veya', 'cift', 'tekli', 'yeni', 'nesil'];

    /** Sorudan atılan dolgu kelimeleri. */
    private const FILLER = ['merhaba', 'selam', 'iyi', 'gunler', 'hangi', 'hangisi', 'uyar', 'uyuyor', 'uyarmi', 'olur', 'olurmu', 'mi', 'mu', 'mı', 'mü',
        'benim', 'bende', 'evimde', 'evdeki', 'robotum', 'robotuma', 'robotumun', 'supurgem', 'supurgeme', 'supurgemin', 'cihaz', 'cihazim', 'cihazima',
        'lazim', 'gerek', 'gerekiyor', 'ariyorum', 'istiyorum', 'almak', 'alabilir', 'miyim', 'var', 'varmi', 'yok', 'bir', 'bu', 'su', 'o', 'ne',
        'nedir', 'kac', 'fiyat', 'fiyati', 'para', 'tl', 'lira', 'acaba', 'lutfen', 'tesekkurler', 'sizde', 'sitede', 'uygun', 'uyumlu', 'parca',
        'parcasi', 'parcalari', 'yedek', 'icin', 'ile', 'robot', 'supurge', 'dikey', 'model', 'modeli', 'marka', 'markasi', 've', 'veya', 'de', 'da',
        'ki', 'en', 'cok', 'satan', 'iyi', 'kaliteli', 'orijinal', 'muadil', 'degisim', 'degistirmek', 'yenisi', 'bozuldu', 'kirildi', 'koptu',
        'eskidi', 'yipranmis', 'dondurmuyor', 'donmuyor', 'calismiyor', 'tutmuyor', 'olmuyor', 'bitiyor', 'cabuk', 'sarj', 'aleti', 'unitesi',
        'istasyonu', 'kablosu', 'kutusu', 'sivisi', 'li', 'lu', 'adet', 'tane', 'yan', 'ana', 'tum', 'butun', 'hepsi'];

    /** Model adının başındaki seri/ürün kelimeleri: "Deebot T9" ile "T9", "Vacuum S12" ile "S12" aynı model sayılır. */
    private const PREFIX = ['robot', 'vacuum', 'cleaner', 'deebot', 'mijia', 'roomba', 'braava', 'mi'];

    private const ALIASES = ['roomba' => 'irobot', 'deebot' => 'ecovacs', 'mijia' => 'xiaomi', 'roidmi' => 'xiaomi', 'braava' => 'irobot'];

    public function __construct(private App $app)
    {
    }

    private function compat(): Compat
    {
        return $this->app->container->get('compat');
    }

    /** Aksansız, küçük harf, yalnızca harf/rakam ve tek boşluk. "S7+" → "s7 plus". */
    public static function fold(string $s): string
    {
        $s = strtr(tr_lower($s), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'é' => 'e', 'è' => 'e', 'ç' => 'c', 'ş' => 's', 'ğ' => 'g', 'ı' => 'i', 'â' => 'a',
            'î' => 'i', 'û' => 'u', '’' => "'", '‘' => "'", '`' => "'"]);
        $s = (string) preg_replace('/\+/u', ' plus ', $s);
        $s = (string) preg_replace("/'/u", '', $s);
        $s = (string) preg_replace('/[^\pL\pN]+/u', ' ', $s);
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /** Model anahtarı: sade biçim, baştaki "Deebot", "Vacuum", "Mijia"… olmadan. */
    public static function modelKey(string $label): string
    {
        $t = explode(' ', self::fold($label));
        while ($t && in_array($t[0], self::PREFIX, true) && count($t) > 1) {
            array_shift($t);
        }
        return implode(' ', $t);
    }

    /** Boşluksuz biçim: "s7 max v" ve "s7maxv" aynı kabul edilir. */
    private static function compact(string $folded): string
    {
        return str_replace(' ', '', $folded);
    }

    /**
     * Ürün adından modelleri çıkarır. "Süpürgeci Roborock S7 / S7 MaxV Robot Süpürge Uyumlu Yan Fırça" → ["S7", "S7 MaxV"].
     * @return list<string> görünen ad
     */
    public static function modelsFromName(string $name, string $brandName): array
    {
        $brand = self::fold($brandName);
        if ($brand === '') {
            return [];
        }
        // özgün yazımı korumak için kelime kelime yürü: [görünen, sade]
        // parantez içindeki kodlar ("X10+ (B101GL)", "(Parça Kodu 966871-01)") model adına katılmaz
        $name = (string) preg_replace('/\([^)]*\)/u', ' ', $name);
        $raw = preg_split('/\s+/u', trim((string) preg_replace('/\s*([\/,])\s*/u', ' $1 ', $name))) ?: [];
        $words = [];
        foreach ($raw as $w) {
            $words[] = [$w, $w === '/' || $w === ',' ? $w : self::fold($w)];
        }
        $bw = explode(' ', $brand);
        $start = -1;
        for ($i = 0; $i + count($bw) <= count($words); $i++) {
            $ok = true;
            foreach ($bw as $k => $part) {
                if ($words[$i + $k][1] !== $part) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $start = $i + count($bw);
                break;
            }
        }
        if ($start < 0) {
            return [];
        }
        $models = [];
        $cur = [];
        $flush = function () use (&$cur, &$models) {
            $core = array_values(array_filter($cur, fn($w) => $w[1] !== ''));
            $all = $cur;
            $cur = $core;
            if ($core && count($core) <= 5) {
                $label = trim(implode(' ', array_column($all, 0)), " \t-.");
                $key = self::modelKey($label);
                // tek harf, sırf sayı ya da dolgu kelimesi model değildir
                if (mb_strlen($key) >= 2 && !preg_match('/^\d+$/', $key) && !in_array($key, self::STOP, true)) {
                    $models[] = $label;
                }
            }
            $cur = [];
        };
        for ($i = $start; $i < count($words); $i++) {
            [$orig, $f] = $words[$i];
            if ($f === '/' || $f === ',') {
                $flush();
                continue;
            }
            // modelin başındaki "Robot", "Vacuum", "Deebot"… atlanır (görünen adda "Robot" dışındakiler kalır)
            if (!array_filter($cur, fn($w) => $w[1] !== '') && in_array($f, self::PREFIX, true)) {
                if ($f !== 'robot') {
                    $cur[] = [$orig, '', true];
                }
                continue;
            }
            // "2'li", "5200mAh", "3 adet" ve durak kelimeleri modeli bitirir
            if (in_array($f, self::STOP, true) || preg_match('/^\d+(li|lu|lı|lü|adet|mah|w|v|ml|cm|mm)$/u', $f) || preg_match('/^\d+\s?(mah)$/', $f)) {
                break;
            }
            // yazım hatalı durak kelimeleri ("Robor Süpürge", "Supurg") de modeli bitirir
            if (strlen($f) >= 4 && !preg_match('/\d/', $f)) {
                foreach (['robot', 'supurge', 'uyumlu', 'dikey'] as $sw) {
                    if (levenshtein($f, $sw) <= 1 || (strlen($f) >= 5 && str_starts_with($sw, $f))) {
                        break 2;
                    }
                }
            }
            foreach (explode(' ', $f) as $piece) {
                if (in_array($piece, self::STOP, true)) {
                    $flush();
                    break 2;
                }
            }
            $cur[] = [$orig, $f];
        }
        $flush();
        return array_values(array_unique($models));
    }

    /**
     * Marka → model → ürünler dizini (10 dakika önbellekte).
     * @return array<int, array{name: string, key: string, models: array<string, array{name: string, ids: list<int>, dm: int}>}>
     */
    public function index(): array
    {
        return $this->app->cache()->remember('compat.assistant', 600, function () {
            $db = $this->app->db();
            $brands = [];
            foreach ($db->all('SELECT id, name, slug FROM brands WHERE active = 1') as $b) {
                $brands[(int) $b['id']] = $b;
            }
            $out = [];
            $add = function (int $bid, string $label, int $pid, int $dm = 0) use (&$out, $brands) {
                $key = self::modelKey($label);
                if ($key === '' || !isset($brands[$bid])) {
                    return;
                }
                $bn = (string) $brands[$bid]['name'];
                // tedarikçi markaları büyük harfle yazıyor (XIAOMI): sohbette "Xiaomi" görünsün; TCL gibi kısalar kalır
                if (mb_strlen($bn) > 3 && $bn === mb_strtoupper($bn) && preg_match('/\pL/u', $bn)) {
                    $bn = mb_convert_case($bn, MB_CASE_TITLE, 'UTF-8');
                }
                $out[$bid] ??= ['name' => $bn, 'slug' => (string) $brands[$bid]['slug'], 'key' => self::fold((string) $brands[$bid]['name']), 'models' => []];
                $m = &$out[$bid]['models'][self::compact($key)];
                $m ??= ['name' => $label, 'key' => $key, 'ids' => [], 'dm' => 0];
                if ($dm) {
                    $m['dm'] = $dm;
                    $m['name'] = $label;   // parça bulucudaki yazım öncelikli
                }
                if ($pid) {
                    $m['ids'][$pid] = $pid;
                }
                unset($m);
            };
            // 1) ürün adlarından
            $map = $this->compat()->partBrandMap();
            $names = [];
            $all = array_merge(...array_values($map ?: [[]]));
            foreach (array_chunk($all, 800) as $chunk) {
                foreach ($db->all('SELECT id, name FROM products WHERE id IN (' . implode(',', array_map('intval', $chunk)) . ')') as $p) {
                    $names[(int) $p['id']] = (string) $p['name'];
                }
            }
            foreach ($map as $bid => $pids) {
                if (!isset($brands[$bid])) {
                    continue;
                }
                foreach ($pids as $pid) {
                    foreach (self::modelsFromName($names[$pid] ?? '', (string) $brands[$bid]['name']) as $label) {
                        $add((int) $bid, $label, (int) $pid);
                    }
                }
            }
            // 2) parça bulucunun model listesi ve eşleştirmeleri (diğer adlar da aranabilsin diye ayrı anahtar)
            if ($db->tableExists('device_models')) {
                $links = [];
                foreach ($db->all('SELECT pm.model_id, pm.product_id FROM product_models pm JOIN products p ON p.id = pm.product_id WHERE pm.rejected = 0 AND p.active = 1') as $l) {
                    $links[(int) $l['model_id']][] = (int) $l['product_id'];
                }
                foreach ($db->all('SELECT id, brand_id, name, aliases FROM device_models WHERE active = 1') as $d) {
                    $labels = array_merge([(string) $d['name']], array_filter(array_map('trim', explode(',', (string) $d['aliases'])), 'strlen'));
                    foreach ($labels as $i => $label) {
                        $add((int) $d['brand_id'], $label, 0, $i === 0 ? (int) $d['id'] : 0);
                        foreach ($links[(int) $d['id']] ?? [] as $pid) {
                            $add((int) $d['brand_id'], $label, $pid);
                        }
                    }
                }
            }
            foreach ($out as &$b) {
                foreach ($b['models'] as $k => &$m) {
                    $m['ids'] = array_values($m['ids']);
                    if (!$m['ids']) {
                        unset($b['models'][$k]);
                    }
                }
                unset($m);
            }
            unset($b);
            return array_filter($out, fn($b) => $b['models']);
        });
    }

    /** @return string|null sorudaki parça türü anahtarı */
    public static function partOf(string $folded): ?string
    {
        foreach (self::PARTS as $k => [, $q]) {
            if (preg_match($q, $folded)) {
                return $k;
            }
        }
        return null;
    }

    /** Ürün adı bu parça türünden mi. */
    public static function nameIsPart(string $name, string $part): bool
    {
        $f = self::fold($name);
        if (!preg_match(self::PARTS[$part][2], $f)) {
            return false;
        }
        // "fırça" sorusunda yan/ana fırça da olur; "ana fırça" sorusunda yan fırça olmaz
        if ($part === 'ana_firca' && preg_match(self::PARTS['yan_firca'][2], $f) && !preg_match('/\b(ana|silindir|merkez|rulo|orta) ?firca/', $f)) {
            return false;
        }
        return true;
    }

    /**
     * Soruyu çözümler.
     * @param array{b?: int, m?: string} $ctx önceki cevaptaki marka/model (yalnızca "filtre de var mı?" gibi devam soruları için)
     * @return array{status: string, brand: ?int, model: ?string, part: ?string, options: list<array{b: int, m: string}>}
     *   status: found | part_only | brand_only | choose_model | choose_brand | none
     */
    public function resolve(string $text, array $ctx = []): array
    {
        $index = $this->index();
        // kesme işaretiyle gelen ekler: "S7'me", "MaxV'ye", "Roborock'un"
        $f = self::fold((string) preg_replace("/['’`‘]\\pL+/u", '', $text));
        $part = self::partOf($f);
        $tokens = $f === '' ? [] : explode(' ', $f);

        // marka
        $brand = null;
        $brandTokens = [];
        $byKey = [];
        foreach ($index as $bid => $b) {
            $byKey[$b['key']][] = $bid;
        }
        $padded = ' ' . $f . ' ';
        $bestPos = PHP_INT_MAX;
        foreach ($byKey as $key => $ids) {
            $pos = strpos($padded, ' ' . $key . ' ');
            if ($pos !== false && $pos < $bestPos) {
                $bestPos = $pos;
                usort($ids, fn($x, $y) => count($index[$y]['models']) <=> count($index[$x]['models']));
                $brand = $ids[0];
                $brandTokens = explode(' ', $key);
            }
        }
        if ($brand === null) {
            foreach (self::ALIASES as $alias => $key) {
                if (in_array($alias, $tokens, true) && isset($byKey[$key])) {
                    $brand = $byKey[$key][0];
                    // "mijia 1c" gibi adlarda takma ad modelin parçası olabilir; atma
                    break;
                }
            }
        }

        // model kelimeleri: marka, parça ve dolgu kelimeleri dışında kalanlar
        $q = [];
        foreach ($tokens as $i => $t) {
            if (in_array($t, $brandTokens, true) || in_array($t, self::FILLER, true) || in_array($t, self::PREFIX, true) || $t === 'cleaner') {
                continue;
            }
            if (in_array($t, self::STOP, true) && !preg_match('/\d/', $t)) {
                continue;
            }
            if (preg_match('/^(firca|fircasi|fircayi|fircalar|filtre|filtresi|filtreyi|hepa|mop|mopu|paspas|paspasi|bez|bezi|ped|pedi|torba|torbasi|batarya|bataryasi|pil|pili|aku|teker|tekerlek|tekerlegi|adaptor|adaptoru|kablo|hazne|haznesi|tank|tanki|sensor|lidar|lazer|anakart|kart|fan|motor|motoru|deterjan|solusyon|set|seti|kit|paket|bakim|silindir|merkez|rulo|orta|kaucuk)$/', $t)) {
                continue;
            }
            // "s7ye", "s7me" gibi kesme işaretsiz ekler: rakamla biten kökü koru
            if (preg_match('/^([a-z]*\d+)(ye|ya|me|ma|nin|in|un|yi|yu|e|a|i)$/', $t, $m2) && !$this->modelExists($index, $brand, $t)) {
                $t = $m2[1];
            }
            $q[] = $t;
        }
        $qKey = implode(' ', $q);

        if ($qKey === '') {
            if ($brand !== null) {
                return ['status' => 'brand_only', 'brand' => $brand, 'model' => null, 'part' => $part, 'options' => []];
            }
            if ($part !== null && !empty($ctx['b']) && !empty($ctx['m']) && isset($index[(int) $ctx['b']]['models'][(string) $ctx['m']])) {
                return ['status' => 'found', 'brand' => (int) $ctx['b'], 'model' => (string) $ctx['m'], 'part' => $part, 'options' => []];
            }
            return ['status' => $part !== null ? 'part_only' : 'none', 'brand' => null, 'model' => null, 'part' => $part, 'options' => []];
        }

        $scope = $brand !== null ? [$brand => $index[$brand]] : $index;
        $exact = [];
        $partial = [];
        $qc = self::compact($qKey);
        foreach ($scope as $bid => $b) {
            foreach ($b['models'] as $mk => $m) {
                if ($mk === $qc) {
                    $exact[] = ['b' => $bid, 'm' => $mk, 'extra' => 0, 'n' => count($m['ids'])];
                    continue;
                }
                $mt = explode(' ', $m['key']);
                $all = true;
                foreach ($q as $t) {
                    if (!self::tokenIn($t, $mt)) {
                        $all = false;
                        break;
                    }
                }
                if ($all) {
                    $partial[] = ['b' => $bid, 'm' => $mk, 'extra' => max(0, count($mt) - count($q)), 'n' => count($m['ids'])];
                }
            }
        }
        $sort = fn($x, $y) => [$x['extra'], -$x['n']] <=> [$y['extra'], -$y['n']];
        if ($exact) {
            usort($exact, $sort);
            if (count($exact) === 1 || $brand !== null) {
                $e = $exact[0];
                usort($partial, $sort);
                return ['status' => 'found', 'brand' => $e['b'], 'model' => $e['m'], 'part' => $part,
                    'options' => array_map(fn($o) => ['b' => $o['b'], 'm' => $o['m']], array_slice($partial, 0, 8))];
            }
            return ['status' => 'choose_brand', 'brand' => null, 'model' => null, 'part' => $part,
                'options' => array_map(fn($o) => ['b' => $o['b'], 'm' => $o['m']], array_slice($exact, 0, 10))];
        }
        if ($partial) {
            usort($partial, $sort);
            if (count($partial) === 1) {
                return ['status' => 'found', 'brand' => $partial[0]['b'], 'model' => $partial[0]['m'], 'part' => $part, 'options' => []];
            }
            return ['status' => 'choose_model', 'brand' => $brand, 'model' => null, 'part' => $part,
                'options' => array_map(fn($o) => ['b' => $o['b'], 'm' => $o['m']], array_slice($partial, 0, 12))];
        }
        if ($brand !== null) {
            return ['status' => 'brand_only', 'brand' => $brand, 'model' => null, 'part' => $part, 'options' => [], 'unknown' => $qKey];
        }
        return ['status' => $part !== null ? 'part_only' : 'none', 'brand' => null, 'model' => null, 'part' => $part, 'options' => [], 'unknown' => $qKey];
    }

    /**
     * Sorudaki kelime model adında geçiyor mu. Rakamlı kelime birebir ya da harf ekiyle geçmeli ("s7" → "S7MaxV" olur, "S70" olmaz);
     * harfli kelime en az 3 harfle başlangıç olarak geçebilir ("qrevo" → "Qrevo S").
     * @param list<string> $modelTokens
     */
    private static function tokenIn(string $t, array $modelTokens): bool
    {
        foreach ($modelTokens as $mt) {
            if ($mt === $t) {
                return true;
            }
            if (str_starts_with($mt, $t) && (preg_match('/\d/', $t) ? !ctype_digit($mt[strlen($t)] ?? 'x') : strlen($t) >= 3)) {
                return true;
            }
        }
        return false;
    }

    /** @param array<int, array<string, mixed>> $index */
    private function modelExists(array $index, ?int $brand, string $token): bool
    {
        foreach ($brand !== null ? [$index[$brand] ?? ['models' => []]] : $index as $b) {
            if (isset($b['models'][$token])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Modele uyan ürünler (isteğe bağlı parça türüyle süzülmüş).
     * @return array{ids: list<int>, all: list<int>, types: array<string, int>}
     *   ids: gösterilecekler, all: modele uyan tüm ürünler, types: parça türü => adet (seçenek düğmeleri için)
     */
    public function products(int $brand, string $model, ?string $part): array
    {
        $m = $this->index()[$brand]['models'][$model] ?? null;
        if (!$m) {
            return ['ids' => [], 'all' => [], 'types' => []];
        }
        $all = $m['ids'];
        $names = [];
        foreach (array_chunk($all, 800) as $chunk) {
            foreach ($this->app->db()->all('SELECT id, name FROM products WHERE active = 1 AND id IN (' . implode(',', array_map('intval', $chunk)) . ')') as $p) {
                $names[(int) $p['id']] = (string) $p['name'];
            }
        }
        $all = array_values(array_filter($all, fn($id) => isset($names[$id])));
        $types = [];
        foreach (['yan_firca', 'ana_firca', 'filtre', 'mop', 'torba', 'batarya', 'tekerlek', 'hazne', 'sarj', 'set', 'deterjan'] as $k) {
            $n = 0;
            foreach ($all as $id) {
                $n += self::nameIsPart($names[$id], $k) ? 1 : 0;
            }
            if ($n) {
                $types[$k] = $n;
            }
        }
        $ids = $part === null ? $all : array_values(array_filter($all, fn($id) => self::nameIsPart($names[$id], $part)));
        return ['ids' => $ids, 'all' => $all, 'types' => $types];
    }

    /** Markanın en çok parçası olan modelleri. @return list<string> model anahtarları */
    public function topModels(int $brand, int $limit = 12): array
    {
        $models = $this->index()[$brand]['models'] ?? [];
        uasort($models, fn($a, $b) => count($b['ids']) <=> count($a['ids']));
        return array_slice(array_keys($models), 0, $limit);
    }

    /** "Roborock S7" @return string */
    public function label(int $brand, string $model): string
    {
        $b = $this->index()[$brand] ?? null;
        return $b ? trim($b['name'] . ' ' . ($b['models'][$model]['name'] ?? '')) : '';
    }

    public function brandName(int $brand): string
    {
        return (string) ($this->index()[$brand]['name'] ?? '');
    }

    /** Parça bulucuda modeli varsa onun sayfası. */
    public function modelPageUrl(int $brand, string $model): ?string
    {
        $dm = (int) ($this->index()[$brand]['models'][$model]['dm'] ?? 0);
        if (!$dm) {
            return null;
        }
        $row = $this->app->db()->first('SELECT d.slug, b.slug AS bslug FROM device_models d JOIN brands b ON b.id = d.brand_id WHERE d.id = ? AND d.active = 1', [$dm]);
        return $row ? Compat::modelUrl(['slug' => $row['bslug']], ['slug' => $row['slug']]) : null;
    }

    /**
     * Ürün adlarından bulunan modelleri parça bulucunun model listesine ekler ve ürünleri eşleştirir
     * (yönetici düğmeyle çalıştırır). Var olan model atlanır, hiçbir şey silinmez.
     * @return array{models: int, links: int}
     */
    public function importModels(int $minProducts = 2): array
    {
        $db = $this->app->db();
        $added = 0;
        $links = 0;
        foreach ($this->index() as $bid => $b) {
            foreach ($b['models'] as $mk => $m) {
                if ($m['dm'] || count($m['ids']) < $minProducts) {
                    continue;
                }
                $slug = slugify($m['name'], 'model');
                $id = (int) $db->value('SELECT id FROM device_models WHERE brand_id = ? AND slug = ?', [$bid, $slug]);
                if (!$id) {
                    $id = $this->compat()->saveModel(['brand_id' => $bid, 'name' => $m['name'], 'active' => 1]);
                    $added++;
                }
                $links += $this->compat()->addProducts($id, $m['ids'], 'auto');
            }
        }
        $this->forget();
        return ['models' => $added, 'links' => $links];
    }

    public function forget(): void
    {
        $this->app->cache()->forget('compat.assistant');
    }
}
