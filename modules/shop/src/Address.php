<?php
declare(strict_types=1);

namespace Sp\Modules\Shop;

/** Adres alanlarının temizlenmesi ve doğrulanması. */
final class Address
{
    public const CITIES = ['Adana', 'Adıyaman', 'Afyonkarahisar', 'Ağrı', 'Aksaray', 'Amasya', 'Ankara', 'Antalya', 'Ardahan', 'Artvin', 'Aydın', 'Balıkesir',
        'Bartın', 'Batman', 'Bayburt', 'Bilecik', 'Bingöl', 'Bitlis', 'Bolu', 'Burdur', 'Bursa', 'Çanakkale', 'Çankırı', 'Çorum', 'Denizli', 'Diyarbakır',
        'Düzce', 'Edirne', 'Elazığ', 'Erzincan', 'Erzurum', 'Eskişehir', 'Gaziantep', 'Giresun', 'Gümüşhane', 'Hakkari', 'Hatay', 'Iğdır', 'Isparta',
        'İstanbul', 'İzmir', 'Kahramanmaraş', 'Karabük', 'Karaman', 'Kars', 'Kastamonu', 'Kayseri', 'Kırıkkale', 'Kırklareli', 'Kırşehir', 'Kilis',
        'Kocaeli', 'Konya', 'Kütahya', 'Malatya', 'Manisa', 'Mardin', 'Mersin', 'Muğla', 'Muş', 'Nevşehir', 'Niğde', 'Ordu', 'Osmaniye', 'Rize',
        'Sakarya', 'Samsun', 'Siirt', 'Sinop', 'Sivas', 'Şanlıurfa', 'Şırnak', 'Tekirdağ', 'Tokat', 'Trabzon', 'Tunceli', 'Uşak', 'Van', 'Yalova',
        'Yozgat', 'Zonguldak'];

    /** @param array<string, mixed> $a @return array<string, string> */
    public static function clean(array $a): array
    {
        $s = fn(string $k, int $len) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($a[$k] ?? ''))), 0, $len);
        $corp = ($a['invoice_type'] ?? '') === 'corporate';
        return [
            'full_name' => $s('full_name', 160), 'phone' => mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($a['phone'] ?? '')), 0, 30),
            'city' => in_array($s('city', 60), self::CITIES, true) ? $s('city', 60) : '', 'district' => $s('district', 80),
            'address' => mb_substr(trim((string) ($a['address'] ?? '')), 0, 500), 'postcode' => mb_substr(preg_replace('/\D/', '', (string) ($a['postcode'] ?? '')), 0, 10),
            'invoice_type' => $corp ? 'corporate' : 'individual', 'company' => $corp ? $s('company', 190) : '',
            'tax_office' => $corp ? $s('tax_office', 120) : '', 'tax_number' => $corp ? mb_substr(preg_replace('/\D/', '', (string) ($a['tax_number'] ?? '')), 0, 20) : '',
        ];
    }

    /** @param array<string, string> $a @return list<string> hatalar */
    public static function errors(array $a): array
    {
        $e = [];
        if (mb_strlen($a['full_name']) < 3) $e[] = 'Ad soyad gerekli.';
        if (strlen(preg_replace('/\D/', '', $a['phone'])) < 10) $e[] = 'Geçerli bir telefon numarası yazın.';
        if ($a['city'] === '') $e[] = 'İl seçin.';
        if ($a['district'] === '') $e[] = 'İlçe gerekli.';
        if (mb_strlen($a['address']) < 10) $e[] = 'Açık adresi yazın (mahalle, sokak, bina ve daire).';
        if ($a['invoice_type'] === 'corporate' && ($a['company'] === '' || $a['tax_office'] === '' || !in_array(strlen($a['tax_number']), [10, 11], true))) {
            $e[] = 'Kurumsal fatura için firma adı, vergi dairesi ve vergi numarası (10 hane, şahıs şirketinde 11 hane) gerekli.';
        }
        return $e;
    }

    /** @param array<string, string> $a */
    public static function oneLine(array $a): string
    {
        return trim(($a['address'] ?? '') . ' ' . ($a['postcode'] ?? '') . ' ' . ($a['district'] ?? '') . ' / ' . ($a['city'] ?? ''));
    }
}
