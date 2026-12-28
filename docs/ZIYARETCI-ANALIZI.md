# Ziyaretçi analizi

Panelde **Satış › Ziyaretçi analizi** (`/yonetim/ziyaretci-analizi`). Siteye girenlerin nereden geldiğini, hangi il ve
ilçeden olduğunu, mobil mi masaüstü mü kullandığını, hangi ürünlere baktığını, neyi sepete ve favoriye eklediğini,
ödemeye geçip geçmediğini ve sipariş verip vermediğini gösterir. Veriler sitenin kendi veritabanında tutulur;
Google Analytics kurulu olmasa da çalışır.

## Sekmeler

| Sekme | Ne gösterir |
| --- | --- |
| Özet | Ziyaretçi, sayfa görüntüleme, kalma süresi, hemen çıkma, sepete ekleyen, sipariş ve ciro; ziyaretten ödemeye adım adım düşüş (huni); günlük grafik; kanal, cihaz, il ve en çok bakılan ürünler. |
| Nereden geldi | Kanal (Google arama, reklam, sosyal medya, doğrudan, başka site, e-posta, yapay zekâ asistanı, fiyat karşılaştırma), kaynak (google, instagram, akakçe…), UTM kampanyaları, yönlendiren siteler. Her satırda sepet, sipariş ve ciro. |
| İl / ilçe | İllere ve ilçelere göre ziyaret, sepet ve sipariş; yurt dışı ziyaretler ülkeye göre. |
| Cihaz | Mobil / tablet / masaüstü, işletim sistemi (iOS, Android, Windows…), tarayıcı (Instagram uygulaması içi dahil); saatlere ve haftanın günlerine göre ziyaret. |
| Ürünler | Ürün başına görüntülenme, bakan ziyaret, sepete ekleyen, sepete dönüşüm oranı, sepetten çıkarılan, favori, giriş yapmadığı için favoriye ekleyemeyen, satılan. Sepette bırakılan ürünler ve "çok bakılıp az sepete eklenen" ürünler. |
| Sayfalar ve arama | Giriş ve çıkış sayfaları, en çok görüntülenen sayfalar, sitede aranan kelimeler. |
| Ziyaretler | Tek tek her ziyaret: saat, kaynak, il, cihaz, giriş sayfası, sayfa sayısı, süre, sepet / favori / ödemede bırakma / sipariş. "Ayrıntı" ile ziyaretçinin sitede sırasıyla ne yaptığı (hangi ürüne baktı, neyi sepete ekledi, ne aradı) ve aynı ziyaretçinin önceki ziyaretleri. |
| Yaş ve cinsiyet | Google Analytics 4 demografisi (aşağıya bakın). |
| Ayarlar | Çerez onayı, yönetici gezintisini sayma, saklama süresi, il veritabanı, GA4 bağlantısı. |

Her tabloda bir satıra tıklayınca tüm rapor o değere göre süzülür (ör. yalnızca Instagram'dan gelenler, yalnızca
İzmir, yalnızca mobil). Dönem seçilebilir; ziyaretler Excel/CSV olarak indirilebilir. Panel ana sayfasında
"Bugün ziyaretçi" kartı ve şu an sitede olan kişi sayısı görünür.

## Kurulum (mevcut siteye)

1. Zip'i önceki güncellemeler gibi `supurgeci.com.tr` klasörüne açın, dosyaların üzerine yazılmasını onaylayın.
   Paket tam pakettir: parça asistanı (c52d135) ve fırsat şeridi (92b0e35) güncellemelerini de içerir.
2. Panel › **Modüller** › **Ziyaretçi analizi** › **Kur**. (Yeni modül olduğu için bir kez kurulması gerekir; tabloları oluşturur.)
3. Panel › Modüller › **Veritabanı güncellemelerini uygula** (bekleyen başka güncelleme varsa).
4. İl / ilçe için Cloudflare ayarı (aşağıda, bir kez, önerilen).
5. İsteğe bağlı: yaş ve cinsiyet için GA4 bağlantısı (aşağıda).
6. Çerez politikası sayfasına aşağıdaki metni ekleyin (Panel › Sayfalar › Çerez politikası).

Cron zaten kuruluysa ek bir şey gerekmez; eski kayıtları her gece silen ve il veritabanını yenileyen görevler
mevcut cron ile çalışır.

## Ne zaman sayılır (KVKK)

- Varsayılan olarak yalnızca çerez çubuğunda **"Kabul et"** diyen ziyaretçiler sayılır. Kabul edildiği sayfa da
  (açılış sayfası, yönlendiren site, UTM) kaydedilir. "Yalnızca gerekli çerezler" diyenler hiç kaydedilmez.
  Bu yüzden rakamlar toplam ziyaretçiden düşük olur; oran, çubuğa "Kabul et" diyenlerin oranına bağlıdır.
- GA4 / Meta / TikTok kodu girilmişse onların çerez çubuğu kullanılır; girilmemişse aynı görünümde bir çubuk çıkar.
  İki çubuk birden görünmez.
- Ayarlardan onay istenmeden sayılacak şekilde değiştirilebilir. Kişisel Verileri Koruma Kurumu'nun çerez rehberine
  göre analiz çerezleri için açık rıza gerekir; bu ayarı kapatmadan önce hukuki görüş alın.
- **IP adresi saklanmaz.** IP'den yalnızca ülke, il ve ilçe çıkarılır. Ziyaretçi tarayıcısında rastgele bir kimlik
  (`sp_v` çerezi, 13 ay) tutulur; ad, e-posta, telefon kaydedilmez. Üye girişi yapılmışsa ziyaret o üyeyle eşleşir.
- Kayıtlar varsayılan olarak 395 gün (13 ay) saklanır, süresi dolanlar her gece silinir (Ayarlar'dan değişir).
- Botlar (Google, Facebook önizleme, izleme araçları) ve panelde giriş yapmış yöneticinin gezintisi sayılmaz.

### Çerez politikasına eklenecek metin (öneri)

> **Ziyaret istatistiği çerezi (sp_v).** Çerezleri kabul etmeniz hâlinde, sitemizi geliştirmek amacıyla tarayıcınıza
> rastgele bir ziyaretçi kimliği yazılır (saklama süresi 13 ay). Bu kimlikle hangi sayfaları ve ürünleri görüntülediğiniz,
> sepete ve favorilere eklediğiniz ürünler, sitemize hangi bağlantıdan geldiğiniz, cihaz türünüz, işletim sisteminiz,
> tarayıcınız ve IP adresinizden yaklaşık olarak çıkarılan il / ilçe bilgisi kaydedilir. IP adresiniz saklanmaz.
> Bu bilgiler yalnızca sitemizin kendi sunucusunda tutulur, üçüncü kişilerle paylaşılmaz ve 13 ay sonra silinir.
> Onayınızı dilediğiniz zaman tarayıcınızın çerezlerini ve site verilerini silerek geri alabilirsiniz.

(Bu metin bir öneridir; aydınlatma metninizi hazırlayan hukuk danışmanınıza gösterin.)

## İl / ilçe

1. **Cloudflare (önerilen, ücretsiz, tek tık):** Cloudflare panelinde supurgeci.com.tr › **Rules › Settings ›
   Managed Transforms** › **"Add visitor location headers"** açılır. Açıldığı andan itibaren gelen ziyaretlerde il
   ve ilçe görünür. Site Cloudflare'in turuncu bulutu (proxy) arkasında olmalıdır.
2. **İl veritabanı:** Ayarlar sekmesinde **"İl veritabanını şimdi indir (DB-IP Lite)"**. Sunucu, DB-IP'nin ücretsiz
   "IP to City Lite" dosyasını (yaklaşık 100-150 MB) indirir ve yalnızca Türkiye satırlarını yükler; cron ile birkaç
   dakika sürer. "Her ay kendiliğinden yenile" işaretlenebilir. Lisans CC BY 4.0: panelde "IP Geolocation by DB-IP"
   atfı gösterilir. Cloudflare başlıkları geliyorsa bu veritabanı kullanılmaz.

Konum IP'den yaklaşık olarak bulunur. Mobil hatlarda il, operatörün çıkış noktasına göre (çoğunlukla İstanbul,
Ankara, İzmir) görünebilir; ev internetinde genellikle doğrudur.

## Yaş ve cinsiyet

Sitenin kendisi ziyaretçinin yaşını ve cinsiyetini **bilemez**. Bu bilgi yalnızca Google'ın, oturum açmış Google
kullanıcılarından tahmin ettiği **Google Analytics 4 demografisinden** gelir. Panel bu veriyi GA4'ten okur:

1. GA4'te *Yönetici › Veri toplama › Google signals* açık olmalı ve Panel › Ayarlar › Ölçüm ve reklam kodları'nda
   GA4 ölçüm kimliği (G-...) girilmiş olmalı.
2. Google Cloud Console'da bir proje açın, **Google Analytics Data API**'yi etkinleştirin.
3. *IAM › Hizmet hesapları*'nda bir hizmet hesabı oluşturun, *Anahtarlar › Anahtar ekle › JSON* ile dosyayı indirin.
4. GA4'te *Yönetici › Mülk erişim yönetimi*'nde hizmet hesabının e-postasını **Görüntüleyen** olarak ekleyin.
5. Ziyaretçi analizi › Ayarlar'a GA4 **mülk kimliğini** (yalnızca rakam) ve JSON dosyasının içeriğini yapıştırın.
   Anahtar şifrelenerek saklanır.

Sınırlar: Google, kişiyi tanınabilir kılmamak için küçük grupları gizler; ziyaret az olan dönemlerde tablo boş ya da
eksik gelir. Rakamlar GA4'ün "etkin kullanıcı" sayısıdır, sitenin kendi ziyaretçi sayısıyla birebir tutmaz.
Veri 6 saat önbellekte tutulur.

## Kanallar nasıl belirlenir

1. Bağlantıda `utm_source` varsa o kullanılır (`utm_medium=cpc/ads` → Reklam, `social/reels/story` → Sosyal medya,
   `email` → E-posta, `sms` → SMS, `qr` → QR kod). Reklam ve paylaşım bağlantılarına UTM eklemeniz önerilir, örnek:
   `https://supurgeci.com.tr/?utm_source=instagram&utm_medium=reels&utm_campaign=yilbasi`
2. Google Ads otomatik etiketleme (gclid), Microsoft (msclkid), TikTok (ttclid) → Reklam.
3. Yönlendiren site: Google, Bing, Yandex → Arama (organik); Instagram, Facebook, TikTok, YouTube, X, WhatsApp →
   Sosyal medya; ChatGPT, Gemini, Perplexity, Copilot → Yapay zekâ asistanı; Akakçe, Cimri, Epey → Fiyat
   karşılaştırma; diğerleri → Başka site.
4. Instagram / Facebook / TikTok uygulama içi tarayıcıları yönlendiren adres göndermese de tanınır.
5. Hiçbiri yoksa → Doğrudan (adres yazarak, yer imiyle ya da WhatsApp mesajındaki bağlantıdan).

## Teknik

- Modül: `modules/analytics` (Tracker: kayıt, Classifier: kaynak / cihaz / il, GeoIp, Reports, Ga4Demographics).
- Tablolar: `visitor_sessions` (ziyaret), `visitor_events` (olay), `geo_ip` (isteğe bağlı il veritabanı).
- Olaylar: `page_view`, `view_item`, `add_to_cart`, `remove_from_cart`, `favorite_add`, `favorite_remove`,
  `favorite_login`, `search`, `begin_checkout`, `order`, `purchase`. Ziyaret, 30 dakika hareketsizlikten sonra kapanır.
- Kayıt sunucu tarafında yapılır (reklam engelleyiciden etkilenmez); tarayıcı betiği yalnızca çerez onayını,
  onay anındaki açılış sayfasını ve sayfadan ayrılış anını bildirir (`POST /ziyaret/basla`, `POST /ziyaret/ayrildi`,
  aynı site kontrolü ve hız sınırıyla).
- Shop modülü artık `favorite.toggled` ve `favorite.login_required` olaylarını yayınlar.
- Ayarlar: `analytics.enabled`, `analytics.require_consent`, `analytics.skip_admins`, `analytics.retention_days`,
  `analytics.geo_auto`, `analytics.ga4_property`, `analytics.ga4_credentials` (şifreli).
- Testler: `tests/AnalyticsTest.php`.
