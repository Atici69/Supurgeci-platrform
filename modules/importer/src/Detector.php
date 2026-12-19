<?php
declare(strict_types=1);

namespace Sp\Modules\Importer;

/**
 * Kaynak alanlarını sitenin alanlarına kendiliğinden eşleştirir. Hem alan adına (Türkçe/İngilizce eş anlamlılar)
 * hem de örnek değerlere (fiyat sayı mı, görsel adresi mi, barkod rakam mı…) bakar.
 */
final class Detector
{
    public const TARGETS = [
        'external_id' => 'Tedarikçi ürün no', 'sku' => 'Stok kodu', 'barcode' => 'Barkod', 'name' => 'Ürün adı', 'description' => 'Açıklama',
        'short_description' => 'Kısa açıklama', 'price' => 'Satış fiyatı', 'cost' => 'Alış / bayi fiyatı', 'compare_price' => 'Piyasa / liste fiyatı',
        'currency' => 'Para birimi', 'stock' => 'Stok', 'brand' => 'Marka', 'category' => 'Kategori', 'images' => 'Görseller', 'vat' => 'KDV oranı',
        'desi' => 'Desi', 'weight' => 'Ağırlık', 'model' => 'Model', 'url' => 'Ürün adresi',
        'group' => 'Varyant grubu (ana ürün kodu)', 'group_name' => 'Ana ürün adı', 'variant' => 'Varyant seçenekleri (renk, boyut…)',
    ];

    /** birden çok kaynak alan alabilen hedefler */
    public const MULTI = ['images', 'category', 'variant'];

    /** eş anlamlılar (normalize edilmiş: küçük harf, Türkçe karaktersiz, yalnız harf/rakam) */
    private const SYN = [
        'external_id' => ['id', 'productid', 'urunid', 'itemid', 'stokid', 'uid', 'urunno', 'productno', 'kayitno', 'recordid'],
        'sku' => ['sku', 'stokkodu', 'stockcode', 'urunkodu', 'productcode', 'kod', 'code', 'modelkodu', 'mpn', 'stockno', 'partnumber', 'parcano', 'stokno', 'ureticikodu'],
        'barcode' => ['barcode', 'barkod', 'gtin', 'ean', 'gtin13', 'upc', 'ean13', 'barkodno'],
        'name' => ['name', 'title', 'productname', 'urunadi', 'urunismi', 'ad', 'adi', 'baslik', 'label', 'isim', 'urun', 'product'],
        'description' => ['description', 'aciklama', 'detail', 'detay', 'desc', 'longdescription', 'uzunaciklama', 'icerik', 'content', 'details', 'urunaciklamasi', 'detayaciklama'],
        'short_description' => ['shortdescription', 'kisaaciklama', 'summary', 'ozet', 'spot', 'shortdesc'],
        'price' => ['price', 'fiyat', 'satisfiyati', 'saleprice', 'sellingprice', 'sonkullanicifiyati', 'perakendefiyat', 'perakendefiyati', 'price1', 'fiyat1',
            'indirimlifiyat', 'discountedprice', 'specialprice', 'kdvdahilfiyat', 'satis', 'skfiyati', 'tavsiyeedilensatisfiyati'],
        'cost' => ['cost', 'alisfiyati', 'bayifiyati', 'dealerprice', 'buyingprice', 'purchaseprice', 'tedarikfiyati', 'maliyet', 'netfiyat', 'wholesaleprice',
            'bayi', 'alis', 'priceDealer', 'bayifiyat', 'toptanfiyat', 'kdvharicbayifiyati'],
        'compare_price' => ['marketprice', 'piyasafiyati', 'listprice', 'listefiyati', 'oldprice', 'eskifiyat', 'psf', 'regularprice', 'originalprice', 'msrp', 'piyasa'],
        'currency' => ['currency', 'parabirimi', 'doviz', 'currencycode', 'kur', 'pricecurrency', 'dovizcinsi', 'birim'],
        'stock' => ['stock', 'stok', 'quantity', 'qty', 'miktar', 'adet', 'stockamount', 'stokadedi', 'stockquantity', 'inventory', 'availability', 'stokmiktari', 'mevcut', 'bakiye'],
        'brand' => ['brand', 'marka', 'manufacturer', 'uretici', 'markaadi', 'brandname', 'vendor', 'firma'],
        'category' => ['category', 'kategori', 'categorypath', 'kategoriyolu', 'cat', 'producttype', 'googleproductcategory', 'kategoriadi', 'categoryname',
            'maincategory', 'anakategori', 'kategori1', 'category1', 'subcategory', 'altkategori', 'kategori2', 'category2', 'kategori3', 'category3', 'grup', 'group', 'tree'],
        'images' => ['image', 'images', 'resim', 'resimler', 'picture', 'pictures', 'foto', 'fotograf', 'img', 'imageurl', 'imagelink', 'additionalimagelink', 'gorsel',
            'gorseller', 'mainimage', 'buyukresim', 'resimurl', 'photo', 'photos', 'url1', 'image1', 'image2', 'image3', 'resim1', 'resim2', 'resim3', 'picture1'],
        'vat' => ['vat', 'kdv', 'tax', 'kdvorani', 'vatrate', 'taxrate', 'vergi', 'kdvoran'],
        'desi' => ['desi', 'volumetricweight', 'hacimselagirlik'],
        'weight' => ['weight', 'agirlik', 'kg', 'shippingweight'],
        'model' => ['model', 'modelno', 'modeladi'],
        'url' => ['url', 'link', 'producturl', 'urunlinki', 'urunurl'],
        'group' => ['itemgroupid', 'groupid', 'parentid', 'parentsku', 'anaurunkodu', 'anaurunno', 'varyantgrubu', 'variantgroup', 'grupkodu', 'productgroupid', 'mainproductcode'],
        'group_name' => ['parentname', 'anaurunadi', 'groupname', 'grupadi'],
        'variant' => ['color', 'renk', 'colour', 'size', 'beden', 'boyut', 'varyant', 'variant', 'secenek', 'option', 'renkadi', 'variantvalue', 'varyantdegeri'],
    ];

    public static function norm(string $key): string
    {
        $k = (string) preg_replace('~.*/~', '', $key);          // son yol parçası
        $k = str_replace('@', '', $k);
        $k = (string) preg_replace('/^[a-z]+:/i', '', $k);       // ad alanı öneki (g:price → price)
        $k = strtr($k, ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u']);
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($k));
    }

    /** Türkçe/İngilizce sayı biçimlerini çöz: "1.234,56", "1234.56", "1,234.56 TL" @return float|null */
    public static function number(mixed $v): ?float
    {
        if (is_array($v)) {
            $v = $v[0] ?? '';
        }
        $s = preg_replace('/[^0-9,.\-]/', '', (string) $v) ?? '';
        if ($s === '' || $s === '-' || !preg_match('/\d/', $s)) {
            return null;
        }
        $lastComma = strrpos($s, ',');
        $lastDot = strrpos($s, '.');
        if ($lastComma !== false && $lastDot !== false) {
            $dec = $lastComma > $lastDot ? ',' : '.';
            $s = str_replace($dec === ',' ? '.' : ',', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif ($lastComma !== false) {
            $after = strlen($s) - $lastComma - 1;
            $s = substr_count($s, ',') > 1 || $after === 3 ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        } elseif ($lastDot !== false) {
            $after = strlen($s) - $lastDot - 1;
            $intPart = ltrim(substr($s, 0, $lastDot), '-');
            if (substr_count($s, '.') > 1 || ($after === 3 && $intPart !== '0' && $intPart !== '')) {
                $s = str_replace('.', '', $s);       // 1.234 / 12.500 (Türkçe binlik ayıracı)
            }
        }
        return is_numeric($s) ? (float) $s : null;
    }

    private static function looksImage(string $v): bool
    {
        return (bool) preg_match('~^https?://\S+\.(jpe?g|png|webp|gif)(\?|$)~i', $v) || (str_starts_with($v, 'http') && preg_match('~/(image|img|resim|foto|media|upload)~i', $v));
    }

    /** @param list<string>|string $v @return list<string> */
    public static function values(mixed $v): array
    {
        return array_values(array_filter(array_map('strval', is_array($v) ? $v : [$v]), fn($x) => $x !== ''));
    }

    private static function valueScore(string $target, array $vals): int
    {
        if (!$vals) {
            return -10;
        }
        $first = $vals[0];
        return match ($target) {
            'price', 'cost', 'compare_price' => self::number($first) !== null && self::number($first) > 0 ? 25 : -60,
            'images' => self::looksImage($first) ? 40 : -80,
            'url' => preg_match('~^https?://~', $first) && !self::looksImage($first) ? 20 : -60,
            'barcode' => preg_match('/^\d{8,14}$/', $first) ? 30 : -40,
            'stock' => preg_match('/^-?\d+([.,]0+)?$/', $first) || preg_match('/stock|stok|var|yok|mevcut/i', $first) ? 20 : -40,
            'vat' => self::number($first) !== null && self::number($first) <= 30 ? 15 : -40,
            'currency' => preg_match('/^(TRY|TL|USD|EUR|\$|€|₺|YTL|GBP)$/i', trim($first)) ? 30 : -40,
            'name' => mb_strlen($first) >= 4 && !preg_match('~^https?://~', $first) && self::number($first) === null ? 15 : -30,
            'description' => mb_strlen($first) >= 20 ? 15 : 0,
            default => 0,
        };
    }

    /**
     * @param list<array<string, string|list<string>>> $samples
     * @return array<string, string|list<string>> hedef => kaynak alan (kategori ve görselde birden çok)
     */
    public static function mapping(array $samples): array
    {
        $keys = [];
        foreach ($samples as $s) {
            foreach ($s as $k => $v) {
                if (str_starts_with((string) $k, '_')) {
                    continue;
                }
                $keys[$k] ??= [];
                foreach (self::values($v) as $x) {
                    if (count($keys[$k]) < 5) {
                        $keys[$k][] = $x;
                    }
                }
            }
        }
        $scores = [];
        foreach (array_keys(self::SYN) as $target) {
            foreach ($keys as $k => $vals) {
                $n = self::norm((string) $k);
                $score = 0;
                foreach (self::SYN[$target] as $syn) {
                    $syn = strtolower($syn);
                    if ($n === $syn) {
                        $score = max($score, 100);
                    } elseif (strlen($syn) >= 4 && str_contains($n, $syn)) {
                        $score = max($score, 60 + min(20, strlen($syn)));
                    }
                }
                if ($score === 0) {
                    continue;
                }
                // iç içe alanlarda (varyant, özellik) ana ürün alanı öncelikli
                $score -= substr_count((string) $k, '/') * 5;
                $score += self::valueScore($target, $vals);
                if ($score >= 60) {
                    $scores[$target][$k] = $score;
                }
            }
        }
        $map = [];
        $used = [];
        // önce emin olunanlar: yüksek puanlı eşleşmeler
        $pairs = [];
        foreach ($scores as $t => $ks) {
            foreach ($ks as $k => $sc) {
                $pairs[] = [$sc, $t, $k];
            }
        }
        usort($pairs, fn($a, $b) => $b[0] <=> $a[0]);
        foreach ($pairs as [$sc, $t, $k]) {
            if (in_array($t, self::MULTI, true)) {
                if (!isset($used[$k])) {
                    $map[$t] ??= [];
                    $map[$t][] = $k;
                    $used[$k] = $t;
                }
                continue;
            }
            if (!isset($map[$t]) && !isset($used[$k])) {
                $map[$t] = $k;
                $used[$k] = $t;
            }
        }
        // kategori alanlarını doğal sırasına koy (kategori1, kategori2 …)
        if (isset($map['category'])) {
            sort($map['category'], SORT_NATURAL);
        }
        if (isset($map['images'])) {
            sort($map['images'], SORT_NATURAL);
        }
        // varyant yalnızca bir grup alanı varsa anlamlı
        if (isset($map['variant']) && !isset($map['group'])) {
            unset($map['variant']);
        }
        // ürün no yoksa stok kodu / barkod kimlik olur
        if (!isset($map['external_id'])) {
            $map['external_id'] = $map['sku'] ?? $map['barcode'] ?? ($map['url'] ?? '');
        }
        return array_filter($map, fn($v) => $v !== '' && $v !== []);
    }

    /** Ürün özellikleri: "spec@name" + "spec" gibi ad/değer çiftleri ya da name/value alt alanları @return list<array{k: string, v: string}> */
    public static function specs(array $item): array
    {
        $out = [];
        foreach ($item as $k => $v) {
            if (!preg_match('~^(.*?(ozellik|spec|attribute|nitelik|teknik)[^/@]*)@(name|ad|isim|key)$~i', (string) $k, $m)) {
                continue;
            }
            $names = self::values($v);
            $vals = self::values($item[$m[1]] ?? ($item[$m[1] . '@value'] ?? []));
            foreach ($names as $i => $n) {
                if (($vals[$i] ?? '') !== '') {
                    $out[] = ['k' => mb_substr($n, 0, 120), 'v' => mb_substr($vals[$i], 0, 255)];
                }
            }
        }
        foreach ($item as $k => $v) {
            if (preg_match('~^(.*?(ozellik|spec|attribute|nitelik)[^/]*)/(name|ad|isim|key)$~i', (string) $k, $m)) {
                $names = self::values($v);
                $vals = self::values($item[$m[1] . '/value'] ?? $item[$m[1] . '/deger'] ?? $item[$m[1] . '/val'] ?? []);
                foreach ($names as $i => $n) {
                    if (($vals[$i] ?? '') !== '') {
                        $out[] = ['k' => mb_substr($n, 0, 120), 'v' => mb_substr($vals[$i], 0, 255)];
                    }
                }
            }
        }
        return array_slice($out, 0, 40);
    }
}
