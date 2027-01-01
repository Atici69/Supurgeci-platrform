<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\App;

/**
 * Yönetim panelinin üst çubuğundaki genel arama (Ctrl+K).
 * Menü sayfaları, ayar kutuları, ürünler, siparişler ve müşteriler aranır;
 * her grup kullanıcının yetkisine göre süzülür. Türkçe karakter duyarsızdır:
 * "supurge" yazınca "Süpürge", "ayar" yazınca "Ayarlar" bulunur.
 */
final class AdminSearch
{
    public const MIN_LENGTH = 2;
    private const PER_GROUP = 6;

    /** Menüde olmayan ama sık aranan sayfalar: [etiket, adres, yetki, ek sözcükler]. */
    private const SHORTCUTS = [
        ['Yeni ürün ekle', '/yonetim/urunler/yeni', 'catalog.manage', 'ürün oluştur ekle'],
        ['Görseli eksik ürünler', '/yonetim/urunler/eksik-gorsel', 'catalog.view', 'fotoğraf resim görsel eksik'],
        ['Stokta olmayan ürünler', '/yonetim/urunler?stok=yok', 'catalog.view', 'stok yok tükendi'],
        ['Hazırlanacak siparişler', '/yonetim/siparisler?durum=processing', 'shop.orders', 'kargoya verilecek bekleyen hazırlanıyor'],
        ['Ürün kontrolü › Fiyatlar', '/yonetim/urun-kontrol?sekme=fiyat', 'catalog.manage', 'fiyat kontrol'],
        ['Ürün kontrolü › Piyasa fiyatı', '/yonetim/urun-kontrol?sekme=piyasa', 'catalog.manage', 'piyasa rakip fiyat'],
        ['Ürün kontrolü › Açıklamalar', '/yonetim/urun-kontrol?sekme=aciklama', 'catalog.manage', 'açıklama bitişik'],
        ['Yeni kullanıcı ekle', '/yonetim/kullanicilar/yeni', 'system.users', 'kullanıcı personel'],
        ['Kullanıcı rolleri', '/yonetim/kullanicilar/roller', 'system.users', 'rol yetki izin'],
        ['İşlem geçmişi', '/yonetim/sistem/islem-gecmisi', 'system.logs', 'log kayıt geçmiş'],
        ['Veritabanı güncellemeleri', '/yonetim/moduller', 'system.modules', 'veritabanı güncelle migration'],
    ];

    public function __construct(private App $app)
    {
    }

    /** Türkçe harfleri sadeleştirip küçük harfe çevirir: "İstanbul Şube" → "istanbul sube". */
    public static function fold(string $s): string
    {
        $s = tr_lower($s);
        $s = strtr($s, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u', "\u{0307}" => '']);
        return trim((string) preg_replace('~\s+~u', ' ', $s));
    }

    /** @return list<string> aranacak sözcükler (sadeleştirilmiş) */
    public static function terms(string $q): array
    {
        $words = preg_split('~[\s,;]+~u', self::fold($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_slice($words, 0, 6)));
    }

    /** Tüm sözcükler metinde geçiyor mu (harf duyarsız). */
    public static function matches(array $terms, string $text): bool
    {
        $hay = self::fold($text);
        foreach ($terms as $t) {
            if (!str_contains($hay, $t)) {
                return false;
            }
        }
        return $terms !== [];
    }

    /**
     * Veritabanında Türkçe harfe takılmadan ön eleme için LIKE kalıbı:
     * i, s, c, g, o, u harfleri tek karakter jokeri (_) olur, böylece "supurge"
     * hem "süpürge" hem "SÜPÜRGE" ile eşleşir. Kesin eşleşme PHP'de yapılır.
     */
    public static function likePattern(string $term): string
    {
        $out = '';
        foreach (mb_str_split($term) as $ch) {
            $out .= match (true) {
                in_array($ch, ['%', '_', '!'], true) => '!' . $ch,
                in_array($ch, ['i', 's', 'c', 'g', 'o', 'u'], true) => '_',
                default => $ch,
            };
        }
        return '%' . $out . '%';
    }

    /**
     * @param array<string, list<array<string, mixed>>> $menu AdminController::menu() çıktısı (yetkiye göre süzülmüş)
     * @return list<array{group: string, items: list<array{label: string, url: string, hint: string}>}>
     */
    public function search(string $q, array $menu): array
    {
        $terms = self::terms($q);
        if ($terms === [] || mb_strlen(implode('', $terms)) < self::MIN_LENGTH) {
            return [];
        }
        $groups = [
            'Sayfalar' => $this->pages($terms, $menu),
            'Ayarlar' => $this->settings($terms),
            'Ürünler' => $this->products($terms, $q),
            'Siparişler' => $this->orders($terms, $q),
            'Müşteriler' => $this->customers($terms),
        ];
        $out = [];
        foreach ($groups as $name => $items) {
            if ($items) {
                $out[] = ['group' => $name, 'items' => array_slice($items, 0, self::PER_GROUP)];
            }
        }
        return $out;
    }

    /** @return list<array{label: string, url: string, hint: string}> */
    private function pages(array $terms, array $menu): array
    {
        $found = [];
        $seen = [];
        foreach ($menu as $group => $items) {
            foreach ($items as $it) {
                $label = (string) $it['label'];
                if (self::matches($terms, $label . ' ' . $group)) {
                    $found[] = ['label' => $label, 'url' => url((string) $it['url']), 'hint' => $group !== '' ? (string) $group : 'Panel', 'score' => $this->score($terms, $label)];
                    $seen[(string) $it['url']] = true;
                }
            }
        }
        $auth = $this->app->auth();
        foreach (self::SHORTCUTS as [$label, $path, $perm, $words]) {
            if (isset($seen[$path]) || !$auth->can($perm) || !self::matches($terms, $label . ' ' . $words)) {
                continue;
            }
            $found[] = ['label' => $label, 'url' => url($path), 'hint' => 'Kısayol', 'score' => $this->score($terms, $label) - 1];
        }
        return $this->ranked($found);
    }

    /** @return list<array{label: string, url: string, hint: string}> */
    private function settings(array $terms): array
    {
        if (!$this->app->auth()->can('system.settings')) {
            return [];
        }
        $found = [];
        foreach ((new SettingsController($this->app))->sections() as $s) {
            $title = (string) ($s['title'] ?? '');
            foreach ($s['fields'] ?? [] as $f) {
                $label = (string) ($f['label'] ?? $f['key']);
                $text = $title . ' ' . $label . ' ' . ($f['help'] ?? '');
                if (self::matches($terms, $text)) {
                    $found[] = ['label' => $label, 'url' => url('/yonetim/ayarlar') . '#' . self::settingAnchor((string) $f['key']),
                        'hint' => 'Ayarlar › ' . $title, 'score' => $this->score($terms, $label)];
                }
            }
        }
        return $this->ranked($found);
    }

    public static function settingAnchor(string $key): string
    {
        return 'ayar-' . str_replace('.', '__', $key);
    }

    /** @return list<array{label: string, url: string, hint: string}> */
    private function products(array $terms, string $raw): array
    {
        if (!$this->app->modules()->isEnabled('catalog') || !$this->app->auth()->can('catalog.view')) {
            return [];
        }
        [$where, $vars] = $this->likeWhere($terms, ['name', 'sku', 'model', 'barcode']);
        $rows = $this->app->db()->all("SELECT id, name, sku, model, barcode, stock, active FROM products WHERE $where ORDER BY active DESC, id DESC LIMIT 1000", $vars);
        $exact = self::fold(trim($raw));
        $found = [];
        foreach ($rows as $p) {
            if (!self::matches($terms, $p['name'] . ' ' . $p['sku'] . ' ' . $p['model'] . ' ' . $p['barcode'])) {
                continue;
            }
            $score = $this->score($terms, (string) $p['name']);
            if ($exact !== '' && ($exact === self::fold((string) $p['sku']) || $exact === self::fold((string) $p['barcode']))) {
                $score += 100;
            }
            $hint = 'Stok kodu ' . $p['sku'] . ' · ' . ((int) $p['active'] ? ((int) $p['stock'] > 0 ? 'Stokta ' . (int) $p['stock'] : 'Stok yok') : 'Satışa kapalı');
            $found[] = ['label' => (string) $p['name'], 'url' => url('/yonetim/urunler/' . (int) $p['id']), 'hint' => $hint, 'score' => $score + ((int) $p['active'] ? 1 : 0)];
        }
        return $this->ranked($found);
    }

    /** @return list<array{label: string, url: string, hint: string}> */
    private function orders(array $terms, string $raw): array
    {
        if (!$this->app->modules()->isEnabled('shop') || !$this->app->auth()->can('shop.orders')) {
            return [];
        }
        [$where, $vars] = $this->likeWhere($terms, ['number', 'customer_name', 'email', 'phone']);
        $rows = $this->app->db()->all("SELECT id, number, customer_name, email, phone, status, grand_total FROM orders WHERE $where ORDER BY id DESC LIMIT 200", $vars);
        $statuses = class_exists(\Sp\Modules\Shop\Orders::class) ? \Sp\Modules\Shop\Orders::STATUSES : [];
        $exact = self::fold(trim($raw));
        $found = [];
        foreach ($rows as $o) {
            if (!self::matches($terms, $o['number'] . ' ' . $o['customer_name'] . ' ' . $o['email'] . ' ' . $o['phone'])) {
                continue;
            }
            $found[] = ['label' => $o['number'] . ' · ' . $o['customer_name'], 'url' => url('/yonetim/siparisler/' . (int) $o['id']),
                'hint' => ($statuses[$o['status']] ?? $o['status']) . ' · ' . money((float) $o['grand_total']),
                'score' => $exact === self::fold((string) $o['number']) ? 100 : 0];
        }
        return $this->ranked($found);
    }

    /** @return list<array{label: string, url: string, hint: string}> */
    private function customers(array $terms): array
    {
        if (!$this->app->modules()->isEnabled('shop') || !$this->app->auth()->can('shop.customers')) {
            return [];
        }
        [$where, $vars] = $this->likeWhere($terms, ['first_name', 'last_name', 'email', 'phone']);
        $rows = $this->app->db()->all("SELECT id, first_name, last_name, email, phone FROM customers WHERE $where ORDER BY id DESC LIMIT 200", $vars);
        $found = [];
        foreach ($rows as $c) {
            $name = trim($c['first_name'] . ' ' . $c['last_name']);
            if (!self::matches($terms, $name . ' ' . $c['email'] . ' ' . $c['phone'])) {
                continue;
            }
            $found[] = ['label' => $name !== '' ? $name : (string) $c['email'], 'url' => url('/yonetim/musteriler/' . (int) $c['id']),
                'hint' => trim($c['email'] . ($c['phone'] !== '' ? ' · ' . $c['phone'] : '')), 'score' => $this->score($terms, $name)];
        }
        return $this->ranked($found);
    }

    /**
     * Her sözcük sütunlardan birinde geçmeli (VE); sütunlar arasında VEYA.
     * @param list<string> $cols sabit sütun adları (kullanıcıdan gelmez)
     * @return array{0: string, 1: list<string>}
     */
    private function likeWhere(array $terms, array $cols): array
    {
        $parts = [];
        $vars = [];
        foreach ($terms as $t) {
            $p = self::likePattern($t);
            $parts[] = '(' . implode(' OR ', array_map(fn($c) => "$c LIKE ? ESCAPE '!'", $cols)) . ')';
            array_push($vars, ...array_fill(0, count($cols), $p));
        }
        return [implode(' AND ', $parts), $vars];
    }

    /** Başta geçen ve tam eşleşen sonuçlar öne çıkar. */
    private function score(array $terms, string $label): int
    {
        $l = self::fold($label);
        $q = implode(' ', $terms);
        return match (true) {
            $l === $q => 30,
            str_starts_with($l, $q) => 20,
            (bool) preg_match('~(^|[^a-z0-9])' . preg_quote($terms[0], '~') . '~', $l) => 10,
            default => 0,
        } - (int) (mb_strlen($l) / 40);
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{label: string, url: string, hint: string}>
     */
    private function ranked(array $items): array
    {
        usort($items, fn($a, $b) => $b['score'] <=> $a['score']);  // eşitlerde önceki sıra (ör. en yeni sipariş) korunur
        return array_map(fn($i) => ['label' => $i['label'], 'url' => $i['url'], 'hint' => $i['hint']], $items);
    }
}
