# Süpürgeci Platform

supurgeci.com.tr için sıfırdan yazılan, başka bir e-ticaret yazılımına
bağımlı olmayan modüler e-ticaret platformu. FriSay'den hiçbir kod içermez.

- **Ürün gereksinimleri ve yol haritası:** [docs/ROADMAP.md](docs/ROADMAP.md)
- **Aşama 1 denetim raporu (FriSay, lisans, veri eşlemesi):** [docs/AUDIT.md](docs/AUDIT.md)
- **Mimari, modül geliştirme, olaylar ve REST API:** [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- **Kurulum (Natro / cPanel):** [docs/KURULUM.md](docs/KURULUM.md)
- **Güncelleme ve geri dönüş:** [docs/GUNCELLEME.md](docs/GUNCELLEME.md)
- **Canlıya geçiş planı:** [docs/CANLIYA-GECIS.md](docs/CANLIYA-GECIS.md)
- **Plan, istekler ve durum:** [docs/PLAN.md](docs/PLAN.md)
- **Ziyaretçi analizi (kaynak, il, cihaz, ürün, sepet, favori):** [docs/ZIYARETCI-ANALIZI.md](docs/ZIYARETCI-ANALIZI.md)

## Gereksinimler

PHP 8.1+ (pdo_mysql, mbstring, curl, gd, openssl, xmlreader, zip), MySQL 5.7+ / MariaDB 10.3+,
Apache `mod_rewrite`. Composer, Node veya derleme adımı gerekmez; Natro paylaşımlı
hostingde doğrudan çalışır.

## Kurulum (Natro / cPanel)

1. cPanel › MySQL Veritabanları: boş veritabanı + kullanıcı oluşturun, tüm yetkileri verin.
2. Dosyaları sitenin klasörüne yükleyin (test için önce `yeni.supurgeci.com.tr` gibi bir alt alan adı).
3. Tarayıcıda siteyi açın; kurulum sihirbazı veritabanı ve yönetici bilgilerini ister.
4. cPanel › Cron Jobs: `*/5 * * * * php /home/KULLANICI/KLASOR/cron.php >/dev/null 2>&1`
5. Panel: `https://ALAN-ADI/yonetim`

## Güncelleme

Yeni dosyaları yükledikten sonra panelde **Modüller › Veritabanı güncellemelerini uygula**
veya SSH ile `php bin/console upgrade`. Güncellemeden önce yedek alın.

## Testler

```
php tests/run.php
SP_TEST_MYSQL="localhost;test_db;kullanici;sifre" php tests/run.php   # MySQL/MariaDB ile
```

## Klasörler

```
core/        çekirdek: yönlendirme, veritabanı, migration, modül sistemi, olaylar, kuyruk, API, görünüm
modules/     bağımsız modüller (her biri module.json + src/ + migrations/ + views/ + assets/)
themes/      vitrin temaları (modül şablonlarını geçersiz kılabilir)
database/    çekirdek migration'ları
storage/     günlükler, önbellek, yüklemeler (web'den erişilemez, uploads hariç)
bin/console  komut satırı aracı
tests/       otomatik testler
```
