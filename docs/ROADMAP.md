# Supurgeci.com.tr — Bağımsız E-Ticaret Platformu

> **Projenin tek kapsamı: [supurgeci.com.tr](https://supurgeci.com.tr/).** Bu çalışma Rafımda.com.tr veya başka bir projeyi kapsamaz.

## Ana hedef

Supurgeci.com.tr mevcut FriSay tabanlı altyapısından kontrollü biçimde ayrılarak tamamen bize ait, bağımsız, güvenli, profesyonel ve sürekli geliştirilebilir bir e-ticaret platformuna dönüştürülecektir.

Bu proje yalnızca tema değişikliği veya mevcut yazılıma modül ekleme işi değildir. Nihai hedef; kendi kaynak kodumuza, mimarimize, yönetim panelimize, veri modelimize, modül sistemimize, API altyapımıza ve sürüm/güncelleme mekanizmamıza sahip olmaktır.

**Temel karar:** FriSay çalışma zamanı ve zorunlu bağımlılıkları nihai geçiş tamamlandığında kalmayacaktır. Yeni kod özgün geliştirilecek; mevcut açık kaynak/lisans yükümlülükleri incelenecek ve ihlal edilmeyecektir.

## Değişmez proje ilkeleri

1. **Veri güvenliği:** Mevcut ürünler, ürün görselleri, kategoriler, markalar, varyantlar, müşteriler, siparişler, ödeme/kargo ayarları ve SEO adresleri korunacaktır.
2. **Aşamalı geçiş:** Yeni platform ayrı geliştirme/test ortamında hazırlanacak; eski sistem doğrulanmış geçiş tamamlanana kadar çalışır kalacaktır.
3. **Geri dönüş:** Her veri taşıma ve canlıya geçiş adımından önce yedek ve geri dönüş planı bulunacaktır.
4. **Sıfır tahminle değişiklik:** Mevcut kod ve veritabanı incelenmeden canlı dosyalarda değişiklik yapılmayacaktır.
5. **Geliştirilebilirlik:** Yeni işlevler mümkün olduğunca bağımsız modüllerle eklenebilecek; çekirdek kararlı ve belgeli tutulacaktır.
6. **Gerçek görsel kullanımı:** Mağaza gerçek ürün fotoğrafları ve gerçek kampanya görselleriyle zenginleştirilecektir. Çizgi karakter/illüstrasyon ağırlıklı tasarım ve sahte ürün fotoğrafı kullanılmayacaktır.
7. **Mobil öncelik:** Masaüstü, tablet ve mobil deneyimleri ayrı ayrı tasarlanıp test edilecektir.
8. **Proje ayrımı:** Rafımda, HeroTaksi veya başka projelerin kodu, markası, ayarları ve gereksinimleri bu projeye taşınmayacaktır.

## 1. Mevcut sistemin teknik denetimi

Geliştirmeye başlamadan önce aşağıdakiler raporlanacaktır:

- Canlı sistemin ve GitHub deposunun mevcut durumu.
- PHP sürümü, hosting kısıtları ve kullanılabilir servisler.
- FriSay çekirdek, tema, modül ve yardımcı kütüphane bağımlılıkları.
- Veritabanı tabloları, ilişkiler, veri hacmi ve dosya/görsel konumları.
- Ürün, kategori, marka, varyant, stok ve fiyat yapısı.
- Müşteri, sepet, sipariş, ödeme, kargo ve iade akışları.
- XML/Excel/CSV aktarım altyapısı ve mevcut sorunları.
- URL, SEO, yönlendirme, cron ve e-posta yapılandırmaları.
- Güvenlik, performans, hata kayıtları ve teknik borç.

Denetim çıktısı: mevcut mimari haritası, bağımlılık envanteri, veri sözlüğü, risk listesi ve aşamalı geçiş planı.

## 2. Özgün platform mimarisi

Kendi platformumuz aşağıdaki bileşenlere ayrılacaktır:

- **Uygulama çekirdeği:** yapılandırma, yönlendirme, servis kapsayıcısı, hata yönetimi ve ortak yardımcılar.
- **Veri katmanı:** açıkça tanımlanmış veri modeli, migration sistemi, indeksler ve güvenli sorgular.
- **Mağaza arayüzü:** tema/şablon sistemi, bileşenler ve erişilebilir arayüz.
- **Yönetim paneli:** rol bazlı erişim, işlem kayıtları ve merkezi ayarlar.
- **Modül/eklenti altyapısı:** modül manifesti, bağımlılık kontrolü, kurulum/güncelleme/devre dışı bırakma ve sürüm uyumluluğu.
- **API katmanı:** sürümlenmiş REST API, kimlik doğrulama, yetkilendirme, hız sınırlama ve webhook.
- **Olay/iş kuyruğu:** uzun süren içe aktarma, bildirim ve senkronizasyon işlerinin arka planda yürütülmesi.
- **Zamanlayıcı:** cron ve tekrar denenebilir görevler.
- **Gözlemlenebilirlik:** yapılandırılmış log, hata raporu, sağlık kontrolü ve yönetim panelinde sistem durumu.
- **Güncelleme/yedekleme:** sürümlü dağıtım, veritabanı migration kontrolü, otomatik yedek ve geri dönüş.

Yeni modül mevcut çekirdeğin dosyalarını gelişigüzel değiştirmeden, belgelenmiş arayüzler üzerinden çalışmalıdır. Modüller birbirine gereksiz sıkı bağlanmamalıdır.

## 3. Tasarım ve mağaza deneyimi — en yüksek öncelik

Tasarım sıradan bir hazır şablon gibi görünmemelidir. Supurgeci'nin ürün kategorisine ve marka kimliğine uygun, premium, güven veren ve dönüşüm odaklı bir mağaza hazırlanacaktır.

### Görsel yaklaşım

- Gerçek ürün fotoğrafları ana görsel içerik olacaktır.
- Gerçek ürünlerle hazırlanmış geniş kampanya sliderları ve bannerlar bulunacaktır.
- Robot süpürge, dikey süpürge, şarjlı süpürge, ıslak/kuru temizlik ve diğer gerçek ürün kategorileri öne çıkarılacaktır.
- Ürün kartlarında yüksek çözünürlüklü, tutarlı oranlarda ürün fotoğrafları kullanılacaktır.
- Gerçek ürün bulunmayan alanlarda uydurma ürün veya yanıltıcı fotoğraf gösterilmeyecektir.
- Çizgi görselleri, karakter illüstrasyonları ve boş dekoratif alanlar tasarımın ana dili olmayacaktır.
- Renk, tipografi ve görsel dil Supurgeci'nin mevcut marka varlığı incelendikten sonra belirlenecek; başka projelerin marka renkleri kopyalanmayacaktır.

### Ana sayfa

- Profesyonel gerçek fotoğraflı kampanya sliderı.
- Ürün kategorileri ve marka alanları.
- Çok satanlar, yeni gelenler ve fırsat ürünleri.
- Robot süpürge ve diğer ürün grupları için özel vitrinler.
- Kampanya/bundle alanları.
- Güvenli ödeme, garanti, teslimat ve satış sonrası destek bilgileri.
- Yönetim panelinden sıralanabilen ve yönetilebilen ana sayfa blokları.

### Ürün listeleme/kategori

- Gerçek ürün fotoğrafları ve tutarlı kart ölçüleri.
- Marka, fiyat, özellik ve stok filtreleri.
- Sıralama ve mobil filtre çekmecesi.
- Sayfalama veya performanslı ürün yükleme.
- SEO uyumlu kategori başlıkları ve açıklamaları.

### Ürün detay

- Büyük fotoğraf galerisi ve yakınlaştırma.
- Gerçek ürün görselleri ve varsa farklı açılardan fotoğraflar.
- Teknik özellikler, marka, model ve ürün kodu.
- Fiyat, indirim, stok ve teslimat bilgisi.
- Garanti, iade ve servis bilgileri.
- Varyantlar, ürün yorumları ve ilgili ürünler.
- Mobilde kolay satın alma deneyimi.

### Sepet ve ödeme

- Kısa, anlaşılır ve güven veren ödeme akışı.
- Üye ve misafir alışverişi.
- Açık kargo/ödeme maliyetleri.
- Form doğrulama ve hata mesajları.
- Mobil kullanım kolaylığı.

**Tasarım kabul kapısı:** Ana sayfa, kategori/listeleme ve ürün detay ekranları gerçek ürün verileriyle masaüstü ve mobil olarak gösterilmeden, görsel kalite kontrolünden geçmeden tasarım aşaması tamamlanmış sayılmaz.

## 4. Yönetim paneli

Tamamen bize ait, Türkçe ve kullanımı kolay bir yönetim paneli geliştirilecektir.

Temel bölümler:

- Ürün, kategori, marka ve varyant yönetimi.
- Ürün fotoğrafları ve medya kütüphanesi.
- Toplu ürün işlemleri.
- Stok, fiyat ve tedarikçi yönetimi.
- Sipariş, müşteri, sepet ve iade yönetimi.
- Ödeme ve kargo ayarları.
- Kupon, kampanya ve indirimler.
- Slider, banner ve ana sayfa blok düzenleyicisi.
- Sayfa, menü ve içerik yönetimi.
- SEO ve ürün feed yönetimi.
- Kullanıcı, rol ve izinler.
- Modül ve entegrasyon yönetimi.
- Cron/iş kuyruğu ve aktarım geçmişi.
- Sistem logları, sağlık kontrolleri ve yedekleme.
- Tema ayarları ve mümkünse masaüstü/mobil önizleme.

## 5. XML Hub ve toplu katalog işlemleri

Mevcut ürün aktarım ihtiyaçları kaybolmadan daha güvenilir bir sistem geliştirilecektir:

- XML URL veya dosyadan içe aktarma.
- Excel ve CSV içe/dışa aktarma.
- Tedarikçi bazlı alan eşleştirme.
- Ürün, kategori, marka ve varyant eşleştirme.
- Ürün fotoğraflarını indirme, doğrulama ve doğru ürünle ilişkilendirme.
- Fiyat/stok güncelleme kuralları.
- Tedarikçi bazlı kâr marjı ve fiyat formülleri.
- Yinelenen ürün kontrolü.
- Zamanlanmış senkronizasyon.
- Büyük katalogları parçalara ayırarak işleme.
- Kesinti sonrası kaldığı yerden devam etme.
- Ön izleme/test modu.
- Hatalı kayıt, atlanan ürün ve güncellenen ürün raporu.
- İşlem geçmişi ve geri alınabilir veri güncellemeleri.

Aktarım işlemleri web isteğinin zaman aşımına bağlı kalmamalı; kuyruk/cron üzerinden güvenilir biçimde yürütülmelidir.

## 6. E-ticaret işlevleri ve entegrasyonlar

- Üyelik, misafir alışverişi ve hesap yönetimi.
- Sepet, sipariş ve sipariş durumları.
- PayTR/iyzico benzeri sağlayıcılar için güvenli ödeme adaptörleri.
- Kargo firmaları için adaptör mimarisi ve takip.
- İptal, iade ve geri ödeme akışları.
- E-posta/SMS bildirim altyapısı.
- Ürün yorumları ve favoriler.
- Gelişmiş arama ve filtreleme.
- Stok uyarıları.
- Fatura/e-belge servisleri için entegrasyon noktaları.
- Google Merchant Center ve ürün feed desteği.
- Pazaryeri entegrasyonları için genişletilebilir API.
- Tedarikçi sistemleriyle stok/fiyat senkronizasyonu.

Ödeme, kargo ve diğer dış servisler gerçek hesap bilgileri olmadan test/sandbox modunda geliştirilecek; gizli anahtarlar kaynak koda yazılmayacaktır.

## 7. Güvenlik, performans ve kalite

- Güvenli parola hashleme ve oturum yönetimi.
- CSRF, XSS, SQL injection ve dosya yükleme koruması.
- Rol ve kaynak bazlı yetkilendirme.
- API kimlik doğrulaması ve hız sınırlaması.
- Gizli bilgilerin ortam değişkenlerinde tutulması.
- Kişisel verilerin korunması ve gerekli saklama/silme politikaları.
- Güvenli loglama; parola, token ve kart verisi loglanmaması.
- Önbellek, görsel optimizasyonu ve veritabanı indeksleri.
- Otomatik testler ve kritik akışlar için entegrasyon testleri.
- Kod standardı, statik analiz ve bağımlılık denetimi.
- Mobil performans ve erişilebilirlik kontrolleri.

## 8. Geçiş ve veri koruma planı

1. Dosya ve veritabanının doğrulanmış tam yedeğini al.
2. Canlı sistemin salt okunur analiz kopyasını oluştur.
3. Yeni platformu ayrı geliştirme ortamında kur.
4. Veri eşleme ve migration betiklerini hazırla.
5. Önce test verisiyle taşıma denemesi yap.
6. Ürün sayısı, görsel eşleşmesi, müşteri ve sipariş kayıtlarını karşılaştır.
7. Sepet, sipariş, ödeme sandbox, kargo ve e-posta akışlarını test et.
8. SEO URL'leri ve yönlendirmeleri doğrula.
9. Canlıya geçiş için bakım penceresi, son yedek ve geri dönüş adımlarını hazırla.
10. Geçişi ancak tüm kontroller başarılı olduğunda ve kullanıcı onayıyla yap.

Eski FriSay sistemi, yeni sistemin veri ve işlev eşdeğerliği doğrulanmadan silinmeyecek veya devre dışı bırakılmayacaktır.

## 9. Uygulama sırası ve teslimatlar

| Aşama | Çıktı |
|---|---|
| 0. Denetim | Mimari harita, bağımlılık listesi, veri sözlüğü, risk raporu |
| 1. Mimari | Yeni çekirdek tasarımı, modül sözleşmeleri, veri modeli ve migration planı |
| 2. Tasarım | Ana sayfa, kategori, ürün detay, sepet ve mobil tasarım prototipleri |
| 3. Çekirdek | Kimlik doğrulama, katalog, sepet, sipariş ve yönetim paneli |
| 4. Modüller | XML/Excel, ödeme, kargo, kampanya ve entegrasyon adaptörleri |
| 5. Veri taşıma | Test edilmiş veri migration ve doğrulama raporu |
| 6. Kalite | Otomatik test, güvenlik, performans ve mobil test raporları |
| 7. Canlı geçiş | Yedekli, ölçümlenebilir ve geri dönüş planlı yayın |
| 8. Bağımsızlık | FriSay çalışma zamanı bağımlılığının kaldırıldığını gösteren denetim |

Her aşamada çalışan kod, test sonuçları, değişen dosyalar, bilinen sorunlar ve sıradaki işler raporlanacaktır. Sadece plan veya ekran görüntüsü teslim etmek yeterli değildir.

## 10. Nihai kabul kriterleri

Proje ancak aşağıdakilerin tümü sağlandığında tamamlanır:

- Supurgeci.com.tr kendi özgün uygulama koduyla çalışıyor.
- FriSay çalışma zamanı ve zorunlu çekirdek bağımlılıkları kaldırılmış.
- Lisans ve kaynak kod yükümlülükleri belgelenmiş.
- Kendi yönetim paneli ve modül sistemi çalışıyor.
- Yeni modül eklemek belgelenmiş standartlarla mümkün.
- Sürümlenmiş API ve webhook altyapısı çalışıyor.
- Gerçek ürün fotoğraflarıyla dolu, profesyonel mağaza tasarımı yayında.
- Gerçek fotoğraflı slider ve vitrinler yönetim panelinden düzenlenebiliyor.
- XML/Excel aktarımı büyük kataloglarda güvenilir çalışıyor.
- Ürün, müşteri, sipariş ve gerekli geçmiş veriler doğrulanmış.
- Ödeme/kargo akışları test edilmiş.
- Mobil ve masaüstü testleri başarılı.
- Güvenlik, performans, yedekleme ve geri dönüş kontrolleri tamam.
- Kurulum, geliştirme, modül yazımı ve güncelleme dokümantasyonu mevcut.

---

## Çalışma talimatı

Önce depodaki mevcut kodu ve canlı sistemin mimarisini incele. Bu README'yi proje için ana ürün gereksinimi ve yol haritası olarak kabul et.

Rutin ilerleme için kullanıcıdan tekrar tekrar “devam et” komutu bekleme. Güvenli ve geri alınabilir işleri sırayla yürüt, sonuçları raporla. Ancak canlı sistemi etkileyen yıkıcı işlemler, veri silme ve son canlıya geçiş kullanıcı onayı gerektirir.

**Nihai hedef: Supurgeci.com.tr için FriSay'den bağımsız, tamamen bize ait, gerçek ürün fotoğraflarıyla zengin, profesyonel ve sürekli geliştirilebilir bir e-ticaret platformu.**
