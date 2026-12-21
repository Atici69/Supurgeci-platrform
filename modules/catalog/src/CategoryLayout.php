<?php
declare(strict_types=1);

namespace Sp\Modules\Catalog;

use Sp\Core\App;

/**
 * Mağazanın kategori düzeni: vitrinde en fazla 5 ana kategori ve yedek parçalarda parça türü alt kategorileri.
 *
 *  1. Robot Süpürgeler          (ikinci el robotlar dahil)
 *  2. Dikey Süpürgeler          (ıslak-kuru, şarjlı el süpürgeleri)
 *  3. Robot Süpürge Yedek Parçaları (marka kategorileri, bataryalar, deterjanlar, aksesuarlar, teknik servis parçaları)
 *  4. Dikey Süpürge Yedek Parçaları (Dyson, ıslak-kuru süpürge parçaları)
 *  5. Robot Süpürge Temizlik Malzemeleri (mop bezi + deterjan setleri ve kalanlar)
 *
 * Diğer ana kategoriler adlarına bakılarak bu beşinden birinin altına taşınır (alt kategorileriyle birlikte;
 * adresleri değişmez). Hiçbir ürün ve kategori silinmez. Menüde gösterilmeyen ana kategoriler
 * (ör. Hava Temizleyici Filtreleri) bilerek ayrı tutulmuştur; onlara dokunulmaz.
 *
 * Parça türleri (Fırçalar, Filtreler, Mop ve Bezler…) yedek parça ana kategorisinin altında ayrı kategorilerdir.
 * Ürün kendi marka kategorisinde kalır; türüne göre ek bir kategori bağlantısı alır. Tür ürün adından bulunur,
 * birden fazla tür geçen ürünler "Setler ve Paketler"e, hiçbiri geçmeyenler "Diğer Parçalar"a gider.
 * Tedarikçi güncellemesi kategori bağlantılarını yenilediği için türler her aktarımdan sonra yeniden atanır.
 */
final class CategoryLayout
{
    public const ROBOT = 'robot-supurgeler';
    public const DIKEY = 'dikey-supurgeler';
    public const ROBOT_PARTS = 'robot-supurge-yedek-parcalari';
    public const DIKEY_PARTS = 'dikey-supurge-yedek-parcalari';
    public const OTHER = 'diger-urunler';

    /** adres => [ad, sıra] */
    public const ROOTS = [
        self::ROBOT => ['Robot Süpürgeler', 0],
        self::DIKEY => ['Dikey Süpürgeler', 1],
        self::ROBOT_PARTS => ['Robot Süpürge Yedek Parçaları', 2],
        self::DIKEY_PARTS => ['Dikey Süpürge Yedek Parçaları', 3],
        self::OTHER => ['Robot Süpürge Temizlik Malzemeleri', 9],
    ];

    /**
     * Parça türleri: anahtar => [ad, adres, ad deseni]. Sıra, kategori sayfasındaki sıradır.
     * 'reuse' olanlar yedek parça kökünün altında adı bu desene uyan bir kategori varsa onu kullanır.
     */
    private const ROBOT_TYPES = [
        'firca' => ['Fırçalar', 'robot-supurge-fircalari', 'fırça*|firca*'],
        'filtre' => ['Filtreler', 'robot-supurge-filtreleri', 'filtre*'],
        'mop' => ['Mop ve Paspas Bezleri', 'robot-supurge-mop-ve-paspas-bezleri', 'mop*|bez|bezi|bezleri|ped|pedi|pedleri|paspas*'],
        'torba' => ['Toz Torbaları', 'robot-supurge-toz-torbalari', 'torba*'],
        'tekerlek' => ['Tekerlekler', 'robot-supurge-tekerlekleri', 'tekerle*|teker'],
        'fan' => ['Fan ve Motorlar', 'robot-supurge-fan-ve-motorlari', 'fan|fanı|motor*'],
        'sarj' => ['Şarj ve Adaptörler', 'robot-supurge-sarj-ve-adaptorleri', 'şarj|adaptör*|kablo*'],
        'sensor' => ['Sensör ve Kartlar', 'robot-supurge-sensor-ve-kartlari', 'sensör*|sensor*|anakart*|kart|kartı|lidar*|lazer*'],
        'hazne' => ['Hazne ve Su Tankları', 'robot-supurge-hazne-ve-su-tanklari', 'hazne*|tank|tankı|kutu|kutusu'],
        'batarya' => ['Bataryalar', 'robot-supurge-bataryalari', 'batarya*|pil', 'reuse' => 'batarya'],
        'deterjan' => ['Deterjanlar', 'robot-supurge-deterjanlari', 'deterjan*|solüsyon*', 'reuse' => 'deterjan'],
        'set' => ['Setler ve Paketler', 'robot-supurge-yedek-parca-setleri', ''],
        'diger' => ['Diğer Parçalar', 'robot-supurge-diger-parcalar', ''],
    ];

    private const DIKEY_TYPES = [
        'firca' => ['Fırça ve Başlıklar', 'dikey-supurge-firca-ve-basliklari', 'fırça*|firca*|başlı*|aparat*'],
        'filtre' => ['Filtreler', 'dikey-supurge-filtreleri', 'filtre*'],
        'batarya' => ['Bataryalar', 'dikey-supurge-bataryalari', 'batarya*|pil'],
        'hortum' => ['Hortum ve Borular', 'dikey-supurge-hortum-ve-borulari', 'hortum*|boru*|uzatma*'],
        'sarj' => ['Şarj ve Adaptörler', 'dikey-supurge-sarj-ve-adaptorleri', 'şarj|adaptör*|kablo*'],
        'mop' => ['Mop ve Bezler', 'dikey-supurge-mop-ve-bezleri', 'mop*|bez|bezi|bezleri|ped|pedi|paspas*|rulo*'],
        'set' => ['Setler ve Paketler', 'dikey-supurge-yedek-parca-setleri', ''],
        'diger' => ['Diğer Parçalar', 'dikey-supurge-diger-parcalar', ''],
    ];

    /**
     * Vitrindeki sıra: önce asıl parçalar (fırça, filtre, fan ve motor…), en sonda sarf malzemesi ve deterjan.
     * Hem tür kısayollarının hem de yedek parça sayfasındaki ürünlerin sırası budur.
     */
    public const PRIORITY = ['firca', 'filtre', 'fan', 'tekerlek', 'hazne', 'hortum', 'sensor', 'sarj', 'batarya', 'torba', 'set', 'mop', 'diger', 'deterjan'];

    /** @var array<int, array<string, mixed>> */
    private array $cats = [];

    public function __construct(private App $app)
    {
    }

    public function applied(): bool
    {
        return (bool) setting('catalog.layout_applied');
    }

    /**
     * Uygulanırsa ne olacağı: [ana kategori adı => hedef kök adı].
     * @return list<array{id: int, name: string, slug: string, to: string}>
     */
    public function plan(): array
    {
        $this->load();
        $rootIds = $this->rootIdsBySlug();
        $out = [];
        foreach ($this->cats as $c) {
            if ((int) $c['parent_id'] !== 0 || isset(self::ROOTS[$c['slug']]) || in_array((int) $c['id'], $rootIds, true) || !self::inMenu($c)) {
                continue;
            }
            $out[] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'slug' => (string) $c['slug'], 'to' => self::ROOTS[self::targetFor((string) $c['name'])][0]];
        }
        usort($out, fn($a, $b) => [$a['to'], $a['name']] <=> [$b['to'], $b['name']]);
        return $out;
    }

    /** Düzeni uygular. @return array{moved: int, created: int, typed: int} */
    public function apply(): array
    {
        $db = $this->app->db();
        $res = $db->transaction(function () {
            $created = 0;
            $roots = $this->ensureRoots($created);
            $this->load();
            $moved = 0;

            // 1) Cihaz kökünün içinde duran yedek parça dalları (ör. Islak Kuru Süpürgeler › Islak Kuru Süpürge Yedek Parçaları)
            foreach ($this->cats as $c) {
                $parent = (int) $c['parent_id'];
                if ($parent === 0 || !isset($this->cats[$parent]) || (int) $this->cats[$parent]['parent_id'] !== 0) {
                    continue;
                }
                $pn = tr_lower((string) $this->cats[$parent]['name']);
                $n = tr_lower((string) $c['name']);
                if (str_contains($pn, 'yedek') || in_array($parent, $roots, true) || !str_contains($n, 'yedek parça')) {
                    continue;
                }
                $moved += $this->moveTo((int) $c['id'], $roots[self::targetFor((string) $c['name'])]);
            }

            // 2) Kalan bütün ana kategoriler beş kökten birinin altına
            $this->load();
            foreach ($this->cats as $c) {
                if ((int) $c['parent_id'] !== 0 || in_array((int) $c['id'], $roots, true) || !self::inMenu($c)) {
                    continue;   // menü dışı ana kategoriler bilerek ayrı tutulur
                }
                $moved += $this->moveTo((int) $c['id'], $roots[self::targetFor((string) $c['name'])]);
            }

            // 3) Parça türü kategorileri
            $this->load();
            $this->ensureTypes($roots[self::ROBOT_PARTS], self::ROBOT_TYPES, $created);
            $this->ensureTypes($roots[self::DIKEY_PARTS], self::DIKEY_TYPES, $created);
            return ['moved' => $moved, 'created' => $created];
        });
        $this->app->container->get('settings')->set('catalog.layout_applied', '1');
        $this->app->container->get('catalog')->flush();
        $res['typed'] = $this->assignTypes();
        return $res;
    }

    /** Yedek parçalara tür bağlantılarını (yeniden) atar. @return int tür bağlantısı alan ürün sayısı */
    /**
     * Yedek parça kökünün tür kategorileri, vitrin sırasıyla (ürün listesini sıralamak için).
     * @return list<int>
     */
    public function rankIds(string $rootSlug): array
    {
        $this->load();
        $roots = $this->rootIdsBySlug();
        $root = $roots[$rootSlug] ?? 0;
        $types = $rootSlug === self::DIKEY_PARTS ? self::DIKEY_TYPES : self::ROBOT_TYPES;
        if (!$root) {
            return [];
        }
        $found = [];
        foreach ($types as $key => $t) {
            foreach ($this->cats as $c) {
                if ((int) $c['parent_id'] !== $root) {
                    continue;
                }
                if ($c['slug'] === $t[1] || (!empty($t['reuse']) && str_contains(tr_lower((string) $c['name']), $t['reuse']))) {
                    $found[$key] = (int) $c['id'];
                    break;
                }
            }
        }
        $out = [];
        foreach (self::PRIORITY as $key) {
            if (isset($found[$key])) {
                $out[] = $found[$key];
            }
        }
        return $out;
    }

    /**
     * Seçilen türlerin kategori kimlikleri (ör. vitrinden mop ve deterjanı çıkarmak için).
     * @param list<string> $keys @return list<int>
     */
    public function typeIds(string $rootSlug, array $keys): array
    {
        $this->load();
        $root = $this->rootIdsBySlug()[$rootSlug] ?? 0;
        $types = $rootSlug === self::DIKEY_PARTS ? self::DIKEY_TYPES : self::ROBOT_TYPES;
        $out = [];
        foreach ($keys as $key) {
            $t = $types[$key] ?? null;
            if (!$t || !$root) {
                continue;
            }
            foreach ($this->cats as $c) {
                if ((int) $c['parent_id'] === $root && ($c['slug'] === $t[1] || (!empty($t['reuse']) && str_contains(tr_lower((string) $c['name']), $t['reuse'])))) {
                    $out[] = (int) $c['id'];
                    break;
                }
            }
        }
        return $out;
    }

    /** Ana kökün kimliği (yoksa 0). */
    public function rootId(string $slug): int
    {
        $this->load();
        return $this->rootIdsBySlug()[$slug] ?? 0;
    }

    public function assignTypes(): int
    {
        $this->load();
        $roots = $this->rootIdsBySlug();
        if (!isset($roots[self::ROBOT_PARTS], $roots[self::DIKEY_PARTS])) {
            return 0;
        }
        $n = $this->assignFor($roots[self::ROBOT_PARTS], self::ROBOT_TYPES);
        $n += $this->assignFor($roots[self::DIKEY_PARTS], self::DIKEY_TYPES);
        $this->app->container->get('catalog')->flush();
        return $n;
    }

    /** Ürün adından parça türü. @param array<string, array<int|string, string>> $types */
    public static function typeOf(string $name, array $types): string
    {
        $n = tr_lower($name);
        $hits = [];
        foreach ($types as $key => $t) {
            if ($t[2] !== '' && preg_match('/(?<!\pL)(?:' . str_replace('*', '\pL*', $t[2]) . ')(?!\pL)/u', $n)) {
                $hits[] = $key;
            }
        }
        if (count($hits) === 1) {
            return $hits[0];
        }
        if (in_array('deterjan', $hits, true)) {
            return 'deterjan';   // "mop bezi + deterjan" gibi temizlik setleri parça seti sayılmaz
        }
        if (count($hits) > 1 || preg_match('/(?<!\pL)(?:set|seti|setleri|kit|paket)(?!\pL)/u', $n)) {
            return 'set';
        }
        return 'diger';
    }

    /** Kategori menüde mi (alan yoksa evet sayılır). */
    private static function inMenu(array $c): bool
    {
        return !array_key_exists('in_menu', $c) || (int) $c['in_menu'] === 1;
    }

    /** Ana kategorinin gideceği kök. */
    public static function targetFor(string $name): string
    {
        $n = tr_lower($name);
        if (str_contains($n, 'ikinci el')) {
            return self::ROBOT;
        }
        $isPart = (bool) preg_match('/yedek parça|parçaları|batarya|deterjan|aksesuar|teknik servis|tampon|rampa/u', $n);
        if ($isPart && preg_match('/dyson|dikey|ıslak kuru|islak kuru|şarjlı el/u', $n)) {
            return self::DIKEY_PARTS;
        }
        if ($isPart) {
            return self::ROBOT_PARTS;
        }
        if (preg_match('/ıslak kuru|islak kuru|şarjlı el|dikey/u', $n)) {
            return self::DIKEY;
        }
        if (preg_match('/^robot süpürge/u', $n)) {
            return self::ROBOT;
        }
        return self::OTHER;
    }

    /* ------------------------------------------------------------ iç işler */

    private function load(): void
    {
        $this->cats = [];
        foreach ($this->app->db()->all('SELECT id, parent_id, name, slug, sort, in_menu FROM categories') as $c) {
            $this->cats[(int) $c['id']] = $c;
        }
    }

    /** @return array<string, int> */
    private function rootIdsBySlug(): array
    {
        $out = [];
        foreach ($this->cats as $c) {
            if (isset(self::ROOTS[$c['slug']])) {
                $out[$c['slug']] = (int) $c['id'];
            }
        }
        return $out;
    }

    /** @return array<string, int> */
    private function ensureRoots(int &$created): array
    {
        $db = $this->app->db();
        $this->load();
        $have = $this->rootIdsBySlug();
        $out = [];
        foreach (self::ROOTS as $slug => [$name, $sort]) {
            if (isset($have[$slug])) {
                $db->update('categories', ['parent_id' => 0, 'sort' => $sort, 'active' => 1, 'in_menu' => 1, 'updated_at' => $db->now()], ['id' => $have[$slug]]);
                $out[$slug] = $have[$slug];
                continue;
            }
            $out[$slug] = $db->insert('categories', ['parent_id' => 0, 'name' => $name, 'slug' => $slug, 'description' => '', 'image_id' => 0,
                'sort' => $sort, 'active' => 1, 'in_menu' => 1, 'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0,
                'created_at' => $db->now(), 'updated_at' => $db->now()]);
            $created++;
        }
        return $out;
    }

    private function moveTo(int $id, int $parent): int
    {
        if ($id === $parent || (int) ($this->cats[$id]['parent_id'] ?? -1) === $parent) {
            return 0;
        }
        // döngü olmasın: hedef, taşınan kategorinin altında olamaz
        $p = $parent;
        for ($i = 0; $p && $i < 30; $i++) {
            if ($p === $id) {
                return 0;
            }
            $p = (int) ($this->cats[$p]['parent_id'] ?? 0);
        }
        $db = $this->app->db();
        $db->update('categories', ['parent_id' => $parent, 'updated_at' => $db->now()], ['id' => $id]);
        $this->cats[$id]['parent_id'] = $parent;
        return 1;
    }

    /** @param array<string, array<int|string, string>> $types @return array<string, int> tür => kategori */
    private function ensureTypes(int $root, array $types, int &$created): array
    {
        $db = $this->app->db();
        $out = [];
        $i = 0;
        foreach ($types as $key => $t) {
            $pos = array_search($key, self::PRIORITY, true);
            $i = ($pos === false ? 50 : (int) $pos) + 1;
            $id = 0;
            if (!empty($t['reuse'])) {
                foreach ($this->cats as $c) {
                    if ((int) $c['parent_id'] === $root && str_contains(tr_lower((string) $c['name']), $t['reuse'])) {
                        $id = (int) $c['id'];
                        break;
                    }
                }
            }
            if (!$id) {
                foreach ($this->cats as $c) {
                    if ($c['slug'] === $t[1]) {
                        $id = (int) $c['id'];
                        break;
                    }
                }
            }
            if ($id) {
                $db->update('categories', ['parent_id' => $root, 'sort' => $i - 100, 'active' => 1, 'in_menu' => 1, 'updated_at' => $db->now()], ['id' => $id]);
            } else {
                $id = $db->insert('categories', ['parent_id' => $root, 'name' => $t[0],
                    'slug' => $this->app->container->get('catalog')->uniqueSlug('categories', $t[1]),
                    'description' => '', 'image_id' => 0, 'sort' => $i - 100, 'active' => 1, 'in_menu' => 1,
                    'seo_title' => '', 'seo_description' => '', 'legacy_id' => 0, 'created_at' => $db->now(), 'updated_at' => $db->now()]);
                $created++;
                $this->cats[$id] = ['id' => $id, 'parent_id' => $root, 'name' => $t[0], 'slug' => $t[1], 'sort' => $i - 100];
            }
            $this->cats[$id]['parent_id'] = $root;
            $out[$key] = $id;
        }
        return $out;
    }

    /** @param array<string, array<int|string, string>> $types */
    private function assignFor(int $root, array $types): int
    {
        $db = $this->app->db();
        $typeIds = [];
        foreach ($types as $key => $t) {
            $id = 0;
            foreach ($this->cats as $c) {
                if ((int) $c['parent_id'] !== $root) {
                    continue;
                }
                if ($c['slug'] === $t[1] || (!empty($t['reuse']) && str_contains(tr_lower((string) $c['name']), $t['reuse']))) {
                    $id = (int) $c['id'];
                    break;
                }
            }
            if ($id) {
                $typeIds[$key] = $id;
            }
        }
        if (!$typeIds) {
            return 0;
        }
        // tür kategorileri dışındaki bütün alt kategoriler: ürünlerin durduğu yerler
        $scope = [];
        $stack = [$root];
        $pure = [];   // yalnızca bu sınıflandırmanın doldurduğu tür kategorileri (bağlantıları silinip yeniden kurulur)
        foreach ($types as $key => $t) {
            if (isset($typeIds[$key]) && empty($t['reuse'])) {
                $pure[$typeIds[$key]] = true;
            }
        }
        while ($stack) {
            $cur = array_pop($stack);
            if (isset($scope[$cur]) || isset($pure[$cur])) {
                continue;
            }
            $scope[$cur] = true;
            foreach ($this->cats as $c) {
                if ((int) $c['parent_id'] === $cur) {
                    $stack[] = (int) $c['id'];
                }
            }
        }
        $in = implode(',', array_map('intval', array_keys($scope)));
        $products = $db->all("SELECT DISTINCT p.id, p.name FROM products p LEFT JOIN product_categories pc ON pc.product_id = p.id
            WHERE p.category_id IN ($in) OR pc.category_id IN ($in)");
        $existing = [];
        foreach ($db->all('SELECT product_id, category_id FROM product_categories WHERE category_id IN (' . implode(',', array_map('intval', $typeIds)) . ')') as $r) {
            $existing[(int) $r['product_id'] . ':' . (int) $r['category_id']] = true;
        }
        $n = 0;
        $db->transaction(function () use ($db, $products, $types, $typeIds, $pure, &$existing, &$n) {
            if ($pure) {
                $db->query('DELETE FROM product_categories WHERE category_id IN (' . implode(',', array_keys($pure)) . ')');
                foreach (array_keys($existing) as $k) {
                    if (isset($pure[(int) explode(':', $k)[1]])) {
                        unset($existing[$k]);
                    }
                }
            }
            foreach ($products as $p) {
                $type = self::typeOf((string) $p['name'], $types);
                $cid = $typeIds[$type] ?? ($typeIds['diger'] ?? 0);
                if (!$cid) {
                    continue;
                }
                $key = (int) $p['id'] . ':' . $cid;
                if (!isset($existing[$key])) {
                    $db->insert('product_categories', ['product_id' => (int) $p['id'], 'category_id' => $cid]);
                    $existing[$key] = true;
                }
                $n++;
            }
        });
        return $n;
    }
}
