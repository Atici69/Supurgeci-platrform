# Kurulum (Natro / cPanel)

Bu kılavuz Süpürgeci Platform'u Natro'daki cPanel hostinge kurmak içindir. Önce bir test alt alan adına kurup denemenizi, sonra
[CANLIYA-GECIS.md](CANLIYA-GECIS.md) adımlarıyla supurgeci.com.tr'ye almanızı öneririz.

## 1. Sunucu ayarları (bir kez)

cPanel › **Select PHP Version** (ya da MultiPHP Manager):

- PHP sürümü: **8.1 veya üstü** (8.3 önerilir).
- Açık olması gereken eklentiler: `pdo_mysql`, `mbstring`, `curl`, `gd`, `openssl`, `fileinfo`, `xmlreader`, `zip`, `exif`.
- **Options** sekmesi:
  - `memory_limit` = 256M
  - `upload_max_filesize` = 64M ve `post_max_size` = 80M (robotunu sat videoları ve Excel aktarımı için)
  - `max_execution_time` = 120

## 2. Veritabanı

cPanel › **MySQL Databases**:

1. Yeni veritabanı oluşturun (ör. `kullanici_spg`).
2. Yeni kullanıcı oluşturun, güçlü bir şifre verin.
3. Kullanıcıyı veritabanına ekleyip **ALL PRIVILEGES** verin.

## 3. Dosyaları yükleme

1. Zip dosyasını cPanel › **File Manager** ile sitenin klasörüne yükleyin (test için ör. `yeni.supurgeci.com.tr` klasörü).
2. Zip'e sağ tıklayıp **Extract** deyin. `index.php`, `.htaccess`, `core`, `modules`, `themes` aynı klasörde olmalı.
3. `storage` klasörü ve alt klasörleri yazılabilir olmalı (genelde 755 yeterli).

## 4. Kurulum sihirbazı

Tarayıcıda siteyi açın, sihirbaz açılır:

- Site adresi: `https://yeni.supurgeci.com.tr` (sonunda / olmadan)
- Veritabanı adı, kullanıcısı ve şifresi
- Yönetici adı, e-postası ve şifresi (en az 12 karakter önerilir)
Sihirbaz `config/config.php` dosyasını oluşturur, tabloları kurar ve sizi panele yönlendirir. Panel adresi: `https://ALAN-ADI/yonetim`.

Test kurulumunda `config/config.php` içinde `'env' => 'production'` satırını `'env' => 'staging'` yapın; site arama motorlarına kapanır.
Canlıya alırken yeniden `production` yapın.

## 5. Zamanlanmış görev (cron)

cPanel › **Cron Jobs** › her 5 dakikada bir:

```
*/5 * * * * /usr/local/bin/php /home/KULLANICI/KLASOR/cron.php >/dev/null 2>&1
```

`KULLANICI` ve `KLASOR` yerine kendi yolunuzu yazın (File Manager'ın üstünde görünür). Cron çalışmazsa ürün aktarımı, e-postalar,
yedekler, saatlik fırsatlar ve kargo takibi bekler; panelin özet sayfası bunu uyarı olarak gösterir.

## 6. HTTPS

Site Cloudflare üzerinden yayındaysa: Cloudflare › SSL/TLS › **Full (strict)**, cPanel › SSL/TLS Status › **AutoSSL** açık.
Yazılım http isteklerini kendiliğinden https'e yönlendirir.

## 7. İlk ayarlar (panelde)

Sırayla:

1. **Sistem › Ayarlar:** mağaza adı, telefon, WhatsApp, e-posta, adres, ücretsiz kargo sınırı, kargoya veriliş süresi.
2. **Sistem › Ayarlar › E-posta:** Natro'da oluşturduğunuz e-posta hesabının SMTP bilgileri (ör. `mail.supurgeci.com.tr`, 587). Gönderim yöntemini **SMTP** seçin; ilk test siparişinde e-postaların geldiğini kontrol edin.
3. **Ödeme:** PayTR ve iyzico API bilgileri. Önce **test modunda** bir sipariş verip ödemeyi deneyin, sonra canlı moda alın.
   Bankayla doğrudan sanal POS anlaşmanız varsa **Entegrasyonlar › Banka sanal POS** ekranından bankanın bilgilerini girin. Bankanın panelinde başarılı ve hatalı dönüş adresi olarak `https://alanadiniz/odeme/sonuc/bank_akbank` gibi (sonunda banka kodu) adres tanımlanır. Akbank, İş Bankası, Halkbank, Ziraat, TEB ve Garanti hazır; Yapı Kredi, Kuveyt Türk, Vakıfbank, Denizbank ve QNB'de bilgiler saklanır, bağlantı bankanın teknik belgesiyle tamamlanır. Her bankayı önce test modunda bankanın test kartıyla deneyin.
4. **Kargo entegrasyonu:** Aras, Yurtiçi, PTT, MNG, DHL. API anlaşması yoksa takip numarasını sipariş ekranından girersiniz; müşteriye e-posta yine kendiliğinden gider.
5. **Vitrin › Sayfalar ve SSS:** KVKK aydınlatma metni, mesafeli satış sözleşmesi, ön bilgilendirme formu, iade ve değişim koşulları. Hukuki metinleri kendi bilgilerinizle güncelleyin.
6. **ETBİS:** ETBİS'e kayıt olunca verilen doğrulama kodunu Ayarlar'daki alana yapıştırın; logo sayfanın altında görünür.
7. **Ürün aktarımı:** Robogil ya da XML/Excel kaynağını ekleyin, **Kaynağı incele** deyin, alan eşleşmelerini ve kâr marjı kurallarını kontrol edip aktarımı başlatın.
8. **Vitrin › Ana sayfa ve slider:** kampanya görselleri ve bölüm sırası.
9. **Medya › Filigran ayarları:** isterseniz ürün görsellerine filigranı açın.
10. **Satış › Robotunu sat › Modeller:** sıfır fiyatlarını girin (Excel ile toplu da olur), **Ayarlar**'da fiyat politikasını kontrol edin.
11. **Sistem › Yedekler:** otomatik yedek varsayılan olarak günde bir; ilk yedeği elle alın.
12. **Sistem › Kullanıcılar ve roller:** başka çalışan varsa kendi hesabını açın, yalnızca gereken yetkileri verin.

## Sorun giderme

| Belirti | Çözüm |
|---|---|
| Beyaz sayfa ya da 500 hatası | PHP sürümünü ve eklentileri kontrol edin; `storage/logs` altındaki son günlüğe bakın |
| Sayfalar 404 veriyor | `.htaccess` dosyası yüklenmemiş olabilir (File Manager'da "gizli dosyaları göster") |
| Panelde "cron çalışmadı" uyarısı | Cron komutundaki yolu ve PHP yolunu kontrol edin |
| Video yüklenmiyor | `upload_max_filesize` ve `post_max_size` değerlerini artırın |
| E-posta gitmiyor | SMTP bilgilerini ve Natro'daki e-posta hesabının şifresini kontrol edin |
| Şifreli ayarlar okunamıyor | `config/config.php` içindeki `app.key` değiştirilmiş; API bilgilerini yeniden girin |
