# Güncelleme

Yeni sürüm bir zip dosyası (ya da GitHub'daki `develop`/`main` dalı) olarak gelir. Veritabanı değişiklikleri migration'larla, mevcut veriye dokunmadan uygulanır.

## Adımlar

1. **Yedek alın.**
   - Panel › Sistem › Yedekler › **Şimdi yedek al**, sonra yedeği indirin.
   - cPanel › File Manager: site klasörünü sıkıştırıp indirin (ya da cPanel › Backup).
2. **Bakım:** büyük güncellemelerde panelde Sistem › Ayarlar › **Bakım modu**'nu açın (yöneticiler siteyi görmeye devam eder).
3. **Dosyaları yükleyin:** zip'i site klasörüne açın, var olan dosyaların üzerine yazın.
   Şunlara dokunmayın: `config/config.php`, `storage/` (yüklemeler, yedekler, günlükler).
4. **Veritabanını güncelleyin:** Panel › Sistem › Modüller › **Veritabanı güncellemelerini uygula**
   (SSH varsa: `php bin/console upgrade`).
5. **Kontrol edin:** ana sayfa, bir ürün sayfası, sepet, panel. Sistem › Sistem durumu sayfasında hata olmamalı.
6. Bakım modunu kapatın.

## Geri dönüş

Bir sorun olursa:

1. Site klasörünü indirdiğiniz yedekle değiştirin (`config/config.php` ve `storage/` dahil).
2. phpMyAdmin › veritabanını seçin › **İçe Aktar** › paneldeki yedek dosyasını (`db-....sql.gz`) yükleyin.
   Yedek tabloları silip yeniden oluşturduğu için veritabanı yedeğin alındığı ana döner.

## Yeni modül ekleme

Modül klasörünü `modules/` altına yükleyin, Panel › Sistem › Modüller'den **Kur** deyin. Kapatmak veriyi silmez; **Kaldır** modülün tablolarını siler.

## Sürüm bilgisi

Her modülün sürümü `module.json` içindedir; Sistem › Modüller sayfası kurulu ve dosyadaki sürümü yan yana gösterir.
Değişikliklerin listesi GitHub'daki commit geçmişindedir.
