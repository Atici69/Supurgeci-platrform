# Süpürgeci platformu: plan ve durum

Son güncelleme: 20 Aralık 2026, 01:25 (İstanbul)

Not: `wip-growth` dalı eski bir ara kayıttır; içeriği tamamlanıp `develop` dalına alındı, kullanılmasına gerek yok.

Bu dosya projenin tek kaynağıdır: Yakup'un istekleri, ne bittiği, ne kaldığı ve nasıl devam edileceği.
Kod `develop` dalındadır. Eski depo `Atici69/supurgecim` kullanılmıyor, ona dokunulmuyor.

## Hedef

supurgeci.com.tr, FriSay'e bağlı olmadan çalışan, tamamen bize ait, modüler bir e-ticaret yazılımıyla çalışacak.
Kapsam yalnızca supurgeci.com.tr (Rafımda ve diğer projeler dahil değil).

Çalışma kuralları (Yakup'un mesajından):
- Önce mevcut projeyi incele, tahminle dosya değiştirme.
- Uygulanabilir kod geliştir, yalnızca taslakla yetinme.
- Her aşamada değişiklikleri, test sonuçlarını ve kalan işleri raporla.
- Canlı sistemde onay olmadan yıkıcı değişiklik yok. Canlıya geçiş yalnızca tam yedek ve geri dönüş planıyla.
- Çalışan özellikleri bozmadan ilerle, kodu belgelenmiş tut, tasarımı ikinci plana atma.

İş bilgileri: ürünler Robogil'den (robogil.com, XML yok, %40 kâr, ürün adları "Süpürgeci" ile başlar);
ikinci el robot alım satımı öne çıkar; teknik servis yok; araç/şasi içeriği yok.
Farklılaştırıcılar: uymazsa ücretsiz değişim, düşük ücretsiz kargo eşiği, Süpürgeci puanı, WhatsApp destek.

## Durum özeti

| Adım | Durum |
|---|---|
| Denetim (mevcut kod, FriSay, lisans) | Bitti, `docs/AUDIT.md` |
| Çekirdek, modül sistemi, REST API, webhook, rol/yetki, zamanlanmış görevler, testler | Bitti |
| Yönetim paneli, katalog, medya, vitrin, tasarım | Bitti |
| Parça bulucu (marka/model) ve resimli marka sayfası | Bitti |
| Sepet, sipariş, müşteri hesabı, iade/değişim talebi | Bitti |
| Ödeme: iyzico ve PayTR (kapıda ödeme ve havale istenmedi) | Bitti |
| Kargo: Aras, Yurtiçi, PTT, MNG, DHL; panelde API alanları ve aktif düğmesi | Aras, Yurtiçi, MNG, DHL Express yazıldı (2026-12-22; gönderi, etiket, takip; canlı hesapla denenmedi). PTT yazılmadı (Yakup: şimdilik gerekmez) |
| SSL yönlendirme, ETBİS logosu alanı | Bitti |
| XML, Excel, CSV ve tedarikçi sitesinden aktarım: otomatik alan eşleştirme, kâr marjı, döviz, varyant, görsel | Bitti |
| E-fatura (Paraşüt, BiFatura, EDM, Uyumsoft, Nilvera alanları) | Bitti (entegratör bağlantısı teknik belge bekliyor) |
| Kâr-zarar raporu | Bitti |
| Pazaryeri: Trendyol, Hepsiburada, N11, Amazon (Türkiye, Avrupa, Amerika), Çiçeksepeti, Pazarama, PttAVM, İdefix, Temu, Ozon — fiyat/stok gönderme, sipariş alma, ürün çekme | Yazıldı, testli; hiçbiri canlı hesapla denenmedi (2026-12-22) |
| Pazaryerinden kendi mağazanın ürünlerini siteye çekme | Yazıldı (tüm pazaryerleri) |
| Pazaryerinde yeni ürün açma (kategori özellik eşleştirme) | Yok: ürünler pazaryerinin panelinden açılır, stok kodu ya da barkodla eşleşir |
| Buybox (otomatik fiyat, en düşük marj korunur) | Bitti |
| Mikro ihracat altyapısı (GTİP, menşe, ölçü, pil uyarısı, bölge kargo tablosu, IOSS, gümrük CSV) | Bitti |
| Pazarlama 1: kupon, yorum, stok/fiyat alarmı, saatlik fırsat (geri sayım), İYS izinleri, Google/TikTok/Akakçe feed | Bitti |
| Pazarlama 2: satıcıya sor, takım ürün, affiliate + koleksiyon, sepet önerileri, sepette favoriler, sepetten çıkarılanlar, ürün çöp kutusu, süreli pop-up, sadakat seviyeleri, iade kargo kodu | Bitti (modül `growth`; iade kodunu kargo firmasından otomatik alma, firma bağlantısı gelince) |
| Yapay zeka destekli pazarlama (ürün açıklaması, SEO, kampanya metni; Claude, anahtar panelden) | Bitti (modül `ai`; anahtar girilince çalışır) |
| CRM segmentleri, kurye paneli, toplu e-posta ve SMS (İYS'li), GA4 ve Google Ads dönüşüm, Meta ve TikTok piksel (çerez onayıyla), paylaş butonları, ürün özel alanları (not ve dosya) | Bitti (modül `crm`; SMS firması bağlantısı teknik belge bekliyor) |
| Robotunu sat: dünya geneli marka/model listesi, durum şablonu, sıfır fiyatına göre alım aralığı | Bitti |
| FriSay'den veri taşıma | Sırada: cPanel dosya yedeği ve `.sql` veritabanı yedeği gerekiyor (henüz gelmedi) |
| Kurulum ve güncelleme belgeleri, zip paketi | Sırada |
| Android ve iOS uygulaması | Web bittikten sonra |
| Canlıya geçiş | Yedek ve geri dönüş planıyla, Yakup onaylayınca |

Testler: 96 test SQLite ve MariaDB üzerinde geçiyor (`php tests/run.php`).

## Yakup'un istekleri (tarih sırasıyla, 19-20 Aralık 2026)

1. Proje tanımı: FriSay bağımlılığı kalkacak, kendi çekirdek, panel, veritabanı, modül sistemi, tasarım.
2. Yeni kod yeni depoda: `Atici69/Supurgeci-platrform`.
3. "Hızlı ama dikkatli gidelim."
4. Tasarım ilhamı: robotyedek.com (düzen ve vitrin yapısı; logo, metin, görsel kopyalanmadı). Logo gönderildi, yatay ve favicon sürümleri hazırlandı.
5. Ana sayfa slider modülü; 8 slider görseli gönderildi ve yerleştirildi.
6. Robotunuza uygun parçayı bulma modülü (marka + model seç, Bul).
7. Bütün markalar için resimli kategori sayfası.
8. "Bir plan dahilinde sırasıyla yap, en son zipi paylaş, onayıma ihtiyacın yok."
9. Ödeme yalnızca PayTR ve iyzico.
10. XML modülü çok detaylı ve otomatik; kâr marjı modülden; farklı XML yapıları otomatik uyarlansın. Excel de aynı şekilde.
11. Kargo: Aras, Yurtiçi, PTT, MNG, DHL. Tam otomatik olsun; API anlaşması yapılınca yönetici panelden bilgileri girip aktif eder.
12. Bundan sonra native Android ve iOS uygulaması.
13. E-fatura entegrasyonu, kâr-zarar, buybox.
14. Detaylı pazaryeri entegrasyonu (neredeyse tüm pazaryerleri); pazaryerinden siteye ürün çekme.
15. Saatlik fırsat ürünü modülü, sayaçlı.
16. Google feed (faydalı mı diye sordu, evet).
17. SSL koruması ve ETBİS logosu.
18. Mikro ihracat için yazılım tarafında ne gerekiyorsa.
19. İYS entegrasyonu.
20. Satıcıya sor, takım parçaları, affiliate ve koleksiyon, yapay zeka destekli pazarlama, sepette satış artırma, sepette favoriler, silinen ürünleri geri getirme, süreli pop-up, sadakat programları, kargo iade kodu.
21. CRM ve müşteri zekası, kurye ile teslimat paneli, toplu mail, toplu SMS, "Openal Ads" (Google Ads mı Meta mı, cevap bekleniyor), TikTok, Google Analytics ve e-ticaret, paylaş butonları, seçenek/varyant özel alanları (not ve dosya yükleme).
22. "Her şeyi GitHub'a kaydet, telefondan devam edeceğim."
23. Robotunu sat: dünya genelindeki bütün marka ve model robotlar listelensin; sıfır fiyatı; durum şablonu (çok iyi, iyi, orta, kötü; kutulu, faturalı vb.); sıfıra göre %60-70 farkla ortalama alım fiyatı; müşteriye kesin değil aralık (ör. S7 sıfırı 35.000 TL ise iyi durum kutulu faturalı 13.000-15.000 TL), net fiyat teslim ve incelemeden sonra.
24. **Robotunu sat ek (2026-12-19):** müşteri cihazın fotoğraf ve kısa videosunu yükleyebilsin; boyut ve sayı sınırlı (panelden ayarlı), fotoğraflar küçültülsün, yalnızca güvenli türler.
25. **Filigran (2026-12-19):** ürün resimlerinin altına otomatik Süpürgeci filigranı, resmi bozmadan. Panelden aç/kapat, logo, konum, boyut, saydamlık. Orijinaller saklanır; Google feed ve pazaryerlerine filigransız orijinal gider.
26. **Panel önizlemesi (2026-12-19):** tasarım önizlemesine panel ekranları eklendi (özet, ürünler, ürün düzenleme, siparişler, sipariş detayı, aktarım ve kâr marjı, ana sayfa ve slider).

## Bekleyen sorular ve dışarıdan gerekenler

- "Openal Ads": Google Ads mı, Meta reklamları mı?
- Canlı sitenin cPanel dosya yedeği ve `.sql` veritabanı yedeği (FriSay'den taşıma için). Gönderilen zip FriSay'in genel 3.2.0 paketi, site yedeği değil.
- Kargo, e-fatura, İYS, SMS ve diğer pazaryerleri için hesap ve teknik belge. Bunlar gelene kadar panelde alanlar hazır, sistem elle girilen bilgiyle otomatik çalışıyor.
- Yapay zeka metinleri için Yakup'un kendi API anahtarı (kullandıkça ücretli).
- 5. slider görselindeki "%50'ye varan indirimler" yazısı: gerçek kampanya yoksa yayına çıkmadan değişmeli.

## Modüller

| Modül | İçerik |
|---|---|
| system | Panel, kullanıcılar, roller, ayarlar, sistem kayıtları, API anahtarları, webhook'lar, yönlendirmeler |
| media | Güvenli görsel yükleme, boyutlandırma |
| catalog | Ürün, kategori, marka, varyant, teknik özellik, toplu işlem, eksik görsel raporu, REST API |
| storefront | Vitrin teması, ana sayfa düzenleyici, slider/banner, sayfalar, SSS, site haritası, ETBİS |
| compat | Parça bulucu, marka/model eşleştirme |
| shop | Sepet, sipariş, müşteri, iade/değişim, Süpürgeci puanı |
| iyzico, paytr | Ödeme sağlayıcıları |
| shipping | Kargo firmaları, gönderi ve takip otomasyonu |
| importer | XML/Excel/CSV/tedarikçi sitesi aktarımı, fiyat kuralları, döviz |
| invoice | E-fatura |
| profit | Kâr-zarar |
| marketplace | Pazaryerleri ve buybox |
| export | Mikro ihracat |
| marketing | Kupon, yorum, alarm, saatlik fırsat, İYS izinleri, feed'ler |
| ai | Claude ile ürün açıklaması, SEO alanları, kampanya metni taslağı; kullanım ve maliyet kaydı |
| crm | Müşteri segmentleri, toplu e-posta/SMS, kurye paneli, ürün özel alanları, ölçüm kodları, paylaş butonları |
| analytics | Ziyaretçi analizi: kaynak/kanal/UTM, il-ilçe, cihaz, ürün görüntüleme, sepet, favori, ödeme hunisi, tek tek ziyaretler, GA4 yaş/cinsiyet ([ayrıntı](ZIYARETCI-ANALIZI.md)) |
| growth | Satıcıya sor, takım ürün, affiliate, koleksiyon, sepet önerileri, çöp kutusu, pop-up, sadakat, iade kodu |

## Tasarım önizlemesi

https://claude.ai/artifact/A2JLjgwnYAH5oRFQQD79iS (örnek ürünlerle; gerçek fotoğraflar Robogil aktarımı sunucuda çalışınca gelecek)

## Devam etmek için

1. `git clone` sonrası `develop` dalına geçin.
2. Testler: `php tests/run.php` (MariaDB ile: `SP_TEST_MYSQL="host;db;kullanıcı;şifre" php tests/run.php`).
3. Sıradaki iş bu dosyadaki tabloda "Yazılıyor" ve "Sırada" satırları.

## Güncelleme 2026-12-20
- Robotunu sat bitti (talepler, fiyat politikası, foto/video, müşteri sayfası, panel).
- Filigran bitti: Medya > Filigran ayarları. Yalnızca sitedeki ürün görsellerine; feed ve pazaryerine filigransız.
- Panel: logo, yeni giriş ekranı, katlanır menü (8 grup), telefon düzeni, canlı görünüm.
- FriSay'den veri taşıma iptal (Yakup: eski site boş, yeni sistem temiz kurulacak).
- Sırada: kurulum ve güncelleme belgeleri + zip; sonra mobil uygulama.
- Pazaryeri listesine Ozon ve Temu eklendi, Amazon Türkiye, Avrupa ve Amerika ayrı kanallar oldu (Yakup 2026-12-20). Bağlantılar resmi belgelere göre yazılacak; canlı deneme satıcı hesabının API bilgileriyle. Temu'da API erişimi Temu'nun satıcıyı onaylamasına bağlı.
- Banka sanal POS'ları (Yakup 2026-12-20): NestPay (Akbank, İş Bankası, Halkbank, Ziraat vb.), Garanti BBVA, Yapı Kredi PosNet, Kuveyt Türk, Vakıfbank. 3D Host modeli (kart bilgisi sunucuda durmaz), taksit tablosu, karta göre banka yönlendirme. Her banka için sözleşme ve test bilgileri gerekir. **Durum (2026-12-20):** yazıldı. NestPay (Akbank, İş Bankası, Halkbank, Ziraat, TEB) ve Garanti BBVA 3D Pay Hosting hazır, imzalı dönüş doğrulaması ve taksit seçimi (vade farkı yok, en fazla taksit ve taksit alt tutarı panelden) testli. Yapı Kredi, Kuveyt Türk, Vakıfbank, Denizbank, QNB: bilgiler saklanıyor, bağlantı bankanın teknik belgesiyle yazılacak. Karta göre banka yönlendirme bu modelde yapılamıyor (kart bankanın sayfasında giriliyor); her aktif banka ödeme sayfasında ayrı seçenek. Canlıya almadan her bankanın test ortamında uçtan uca denenmesi gerekiyor; özellikle Garanti yanıt imzası bankanın test terminaliyle doğrulanmalı.
- Belgeler yazıldı: docs/ARCHITECTURE.md (geliştirici), docs/KURULUM.md, docs/GUNCELLEME.md, docs/CANLIYA-GECIS.md. Kurulum sihirbazı boş bir MariaDB'ye kurulumla denendi.
- Veritabanı yedeği eklendi: Sistem > Yedekler (otomatik günlük, son 14).
- Mobil uygulama (2026-12-20): `modules/mobileapi` (uygulama API'si, testli) ve `mobile/` klasöründe Expo SDK 58 / React Native uygulaması yazıldı. Ana sayfa, kategoriler, ürün listesi ve detayı, parça bulucu, sepet, sipariş, hesap, favoriler, sipariş bildirimleri. TypeScript denetimi ve Android/iOS JS paketi derlemesi geçti. Gerçek cihazda deneme ve mağaza yüklemesi Yakup'un Expo, Google Play ve Apple hesaplarıyla yapılacak (mobile/README.md).

- Canlı site düzeltmeleri (2026-12-20): bağlantısız slider artık "#" adresine gitmiyor ve başlığı iki kez okunmuyor; panel, sliderın neden sitede görünmediğini yazıyor. Ana sayfa vitrin sekmeleri çeşitli (aynı ürünün seçenekleri dolmuyor, sekmeler farklı ürün gösteriyor, satış yokken çok satanlar günlük karışık seçki). Tedarikçi stoğu hep 0/1 ise 1 "stokta var" sayılıyor ("Son 1 ürün" kalkıyor; aktarım ayarında seçilebilir). "Son X ürün" eşiği Ayarlar > Vitrin'de. Bozuk ad düzeltme ("Hikıng" → "Hiking") ve markalar/kategoriler adres üzerinden eşleşiyor (panelde düzeltilen ad aktarımda geri gelmiyor). Boş kategoriler ana sayfa kutularında gösterilmiyor. Favoriler bağlantısına metin, ürün görsellerine alt metin.
- Hazır slider seti (2026-12-20): Yakup'un 8 kampanya görseli modules/storefront/assets/sliders'ta; Vitrin'de "Hazır slider setini ekle / yerleştir" düğmesi 4'ünü ana slidera, 2'sini slider yanına, 2'sini kampanya bandına koyar; telefon sürümü hazırlar; tekrar basınca çoğaltmaz, yalnızca yerleri düzeltir (bağlantı ve açık/kapalı korunur).
- Ürün yüklemesi sonrası düzeltmeler (2026-12-20): telefonda ürün sayfasının yana taşması (grid minmax(0,1fr)), çok sayıda alt kategoride ilk 12 + 'N kategori daha' ve kısa adlar (telefonda tek satır kaydırma), ürün görsellerinin kartta ve galeride aynı boyda görünmesi, '0 gün içinde iade' hatası (boş ayar varsayılana döner), telefon slider görseli 4:3 ve daha az soluk (eski kareler Vitrin açılınca yenilenir).
- Ürün kontrolü (2026-12-20, Yakup): Katalog › Ürün kontrolü. Kategori sekmesi her ürünü adına göre kendi kategorisine taşır (dikey ve ıslak-kuru dikey → Dikey Süpürgeler, robot → Robot Süpürgeler / İstasyonlu, el süpürgesi, hava temizleyici, airfryer; parça ve batarya kendi markasına; iki kez yazılmış kategori yolları düzeltilir). Fiyat sekmesi aynı ürünün pahalı kopyalarını (barkod/model) ve türünün ortalamasından çok pahalı ürünleri listeler, işaretlileri yayından kaldırır. Boş kategoriler menüde ve alt kategori listesinde gizlenir. Ana sayfada Robot Süpürgeler ve Dikey Süpürgeler için iki büyük kategori kartı. Aktarımda tekrarlanan kategori adları tek yola indirildi. İade süresi 0 kayıtlıysa 14 gün gösterilir.
- Fiyat kuralı (Yakup): kaynak/alış fiyatının üstüne en fazla %40. Excel kaynağının fiyatı zaten +%40 içerdiği için o kaynağın marjı panelde %0 yapıldı.
- Piyasa fiyatı + kâr (2026-12-20, Yakup): robot ve dikey süpürgelerde satış = piyasadaki en ucuz yeni ürün fiyatı + %30 (kâr oranı panelden değişir). Katalog › Ürün kontrolü › "Piyasa fiyatı + kâr": süpürge listesi, "ürün no;fiyat" satırları, x,90 yuvarlama, alış maliyeti = piyasa fiyatı, fiyat kilidi, uygulama öncesi yedek ve "Son değişikliği geri al".
- Görseli eksik ürünler (2026-12-20, Yakup 'Fotoğrafları bul'): sayfaya 'ürün no;adres' ile adresten fotoğraf ekleme; ürün sayfası verilirse JSON-LD/og/galeri fotoğrafları (en fazla 5) indirilir.
- Otomatik SEO (2026-12-20, Yakup): elle SEO yazılmamış tüm ürün, kategori ve marka sayfalarında ürün adı + marka + fiyattan otomatik başlık (≈60 kr, sonunda | Süpürgeci), açıklama (≈155 kr, Süpürgeci geçer), anahtar kelimeler; baştaki 'Süpürgeci' ön eki başlıkta tekrarlanmaz. Ürün şemasına url, mpn, kategori, satıcı, fiyat geçerlilik tarihi ve iade politikası eklendi; markasız üründe marka Süpürgeci.
- Kategori düzeni (2026-12-20, Yakup "Markaya göre yedek parça boş"): tedarikçi Excel'inde marka sütunu mağaza adıyla ("Süpürgeci") geldiği için yedek parçaların markası yoktu. Yedek parça sayfası artık parçanın uyduğu markayı ürün adından (ilk geçen marka), yoksa kategorisinin adından bulur; "Robot Süpürge Yedek Parçaları" gibi tedarikçi dalları da yedek parça sayılır. Mağaza adıyla açılan marka marka listelerinde gösterilmez. Menüde ve ana sayfa kategori kutularında sıra: robot, dikey, diğer cihazlar, yedek parça, batarya, aksesuar, deterjan; tek kollu boş tedarikçi kökünün ("Ev Aletleri & Yaşam") yerine ürünlerin durduğu kategori ("Cam Silme Robotu") gösterilir.
- Kategori düzeni (2026-12-21, Yakup onayladı): vitrinde 5 ana kategori (Robot Süpürgeler, Dikey Süpürgeler, Robot Süpürge Yedek Parçaları, Dikey Süpürge Yedek Parçaları, Diğer). Katalog › Ürün kontrolü › Kategori düzeni › "Düzeni uygula". Diğer kökler adlarına göre taşınır (adresler değişmez, ürün silinmez). Yedek parçalar marka kategorisinde kalır, adına göre parça türü kategorisine (Fırçalar, Filtreler, Mop ve Paspas Bezleri, Toz Torbaları, Tekerlekler, Fan ve Motorlar, Şarj ve Adaptörler, Sensör ve Kartlar, Hazne ve Su Tankları, Setler ve Paketler, Diğer Parçalar) ek bağlantı alır; her tedarikçi aktarımından sonra yeniden atanır. Ana sayfa kategori kutusu görseli fotoğraflı ürünlerden, yedek parçada önce setlerden seçilir.
- Kategori düzeltmeleri (2026-12-21, Yakup): 5. ana kategori adı "Robot Süpürge Temizlik Malzemeleri" (adres diger-urunler aynı). Menüde gösterilmeyen ana kategoriler (ör. Hava Temizleyici Filtreleri) düzen yenilenince yerinden oynatılmaz ve ana sayfa kartlarında çıkmaz. Beş ana kategori, tek dolu alt kategorisi olsa da kendi adıyla görünür. Yedek parça sayfalarında ve marka/model parça sayfalarında önerilen sırada önce fırça, filtre, fan ve motor…, sonra set/mop, en sonda deterjan; mop bezi + deterjan setleri tüm listelerde en sona gelir (kendi kategorisinde normal). "Mop + deterjan" ürünleri "Deterjanlar" türüne atanır. Cam silme robotu yayından kaldırıldı, kategorisi kapatıldı.
- Ana sayfa vitrini (2026-12-21, Yakup): sekmeli vitrin 20 ürün (veritabanı güncellemesi eski 10'u 20 yapar, panelden değiştirilebilir). Liste karışık: robot süpürge, robot parçası, dikey süpürge, robot parçası… Mop bezi, deterjan ve temizlik setleri vitrine girmez.
- Marka kartı fotoğrafları (2026-12-21): önce fırça, sonra filtre; mop, bez, paspas ve deterjan ürünlerinin fotoğrafı kullanılmaz.
- Robotunu sat hızlı fiyat (2026-12-21, Yakup): müşteri önce yalnızca marka, model ve durumu seçer, Süpürgeci alım fiyat aralığı hemen belirgin (yanıp sönen) şekilde görünür; "Robotumu göndermek istiyorum" ile iletişim ve fotoğraf formu açılır. Oranlar sıfır fiyatın kötü %30, orta %35, iyi %40'ı (üst sınır); alt sınır 5 puan aşağısı. Kutu, fatura gibi ekler ve yaş indirimi kapalı. Ayarlar panelden değiştirilebilir; kayıtlı ayarlar veritabanı güncellemesiyle yeni kurala taşınır. Fiyatı girilmemiş modelde "Size özel teklif" yazar.
- Robotunu sat eksiklik kutucukları (2026-12-21, Yakup): durum kartlarının altında 8 küçük kutucuk (kutusu yok, faturası yok, batarya çabuk bitiyor, su haznesi kırık/yok, toz haznesi kırık/yok, şarj istasyonu yok, kasada kırık/deforme, fırça/tekerlek/sensör arızalı); her biri 2 puan düşürür. Panelden değiştirilebilir.
- Robotunu sat sıfır fiyatları (2026-12-21): 37 modele Cimri'deki en ucuz sıfır fiyat yazıldı (yalnızca boş olanlara, veritabanı güncellemesiyle). Piyasada sıfırı olmayan ya da yeni modelinden pahalı listelenen eski modeller boş bırakıldı ("Size özel teklif").

- 2026-12-22: Yakup panelde yalnızca Trendyol'un çalıştığını fark etti; diğer kanallar boş kalıptı (Pending). Yakup "Hepsi" dedi; 11 kanalın bağlantısı resmi belgelere göre yazıldı (dal feature/pazaryeri-baglantilari):
  Hepsiburada (Basic + User-Agent, merchantSku→HB SKU eşlemesi), N11 (REST, appkey/appsecret), Çiçeksepeti (x-api-key), Pazarama (OAuth jetonu), PttAVM (SOAP, WS-Security), İdefix (X-API-KEY),
  Amazon SP-API (LWA, JSON_LISTINGS_FEED ülke başına, RDT ile adres, FBA siparişleri alınmaz), Temu (MD5 imza, skuSn→skuId eşlemesi), Ozon (Client-Id/Api-Key, FBS depo ID).
  Yabancı pazarlarda fiyat TL'den çevrilir (paneldeki elle kur ya da TCMB), siparişler TL'ye çevrilerek kaydedilir. Panelde "stok kodu mu barkod mu" eşleştirme seçimi var.
  Hepsi 'untested': canlı deneme her pazaryerinin satıcı API bilgileriyle yapılacak. Kargo bildirme (takip no'yu pazaryerine gönderme) ve pazaryerinde ürün açma yok.

- 2026-12-23: Saatlik fırsatlar (Yakup): biten/iptal edilen fırsata "Tekrar başlat" düğmesi (aynı süre, aynı indirim oranı, aynı fırsat stoğu ve başlık; şimdi başlar).
  Otomatik fırsat sırası: fırsat alanı hiç boş kalmaz; aynı anda N ürün (varsayılan 10) M dakika (varsayılan 60) fırsatta kalır, biri bitince (süre ya da fırsat stoğu) sıradaki başlar.
  Sıra: hiç otomatik fırsata girmemiş ürünler önce, sonra en uzun süredir girmeyen; tüm uygun ürünler dönünce baştan. İndirim %3-5, fiyat ,90 ile biter, alış fiyatının %10 üstünün altına inmez.
  Alış fiyatı girilmemiş, stokta olmayan, pasif ve varyantlarının ayrı fiyatı olan ürünler girmez; kategoriler dışarıda bırakılabilir. Ayarların hepsi panelde (Saatlik fırsatlar sayfası).
  Pazaryerine fırsat fiyatı gitmez kuralı aynı. Panel listesi 30 sn'de bir sayfa yenilenmeden güncellenir. Veritabanı güncellemesi gerekir (deals.source, deals.parent_id). Dal feature/saatlik-firsat-otomatik.
  Aynı gün (Yakup): fırsat alanında en az 10 ürün olsun ve sağa doğru akarak geçsin. Varsayılan aynı anda 10 ürün (panelden en çok 30), her biri 2 saat (Yakup: "2 saatlik fırsat"; bölüm başlığı 2 Saatlik Fırsat); ana sayfa bölümü yayındaki fırsatların hepsini gösterir,
  Başlık düzeltmesi ayrı migration (2026_12_23_130001): önceki güncellemeyi uygulamış sitede ilk dosya tekrar çalışmadığı için başlık "Saatlik fırsat" kalmıştı; panelde 60 dk kaydedilmiş süre de 120 olur.
  Alış fiyatı girilmemiş ürünler de sıraya girer (Yakup: "Girsin"); onlarda taban kontrolü yapılamaz.
  3 ve üstü fırsatta sağa doğru kayan şerit (üstüne gelince durur, hareket azaltma ayarı açık cihazlarda kaydırılabilir liste).
  Yakup (12:36): kayan şeritte "Tümünü gör" ve sağ/sol oklar. Şerit artık JS ile kayıyor (içerik sağa akar), oklar, parmak, fare tekerleği ve klavye oklarıyla kaydırılır; dokununca/üstüne gelince durur.
  "Tümünü gör" → /firsatlar: yayındaki tüm fırsat ürünleri, ürün listesi sayfasının filtre ve sıralamasıyla.
  12:41 Yakup: telefonda şerit takılı kalıyor. Neden (büyük olasılık): telefonda dokunma "mouseenter" üretip "mouseleave" üretmiyor, şerit duraklatılmış kalıyordu; ayrıca telefonda 1 px adımlar yuvarlanıp kaybolabiliyordu. Düzeltme: duraklatma yalnız fareyle, dokununca 3-5 sn bekleyip devam; konum küsuratlı tutuluyor; hareket azaltma açık telefonda 5 sn de bir kart ilerliyor.
- 2026-12-23 15:50 TR: fırsat şeridi telefonda bozulunca JS ile kaydırma bırakıldı; şerit yine CSS animasyonuyla kayıyor (iki eş yarı, -%50'de başa döner). Oklar ve parmakla sürükleme ayrı bir katmanı (.deal-shift, --shift) oynatıyor; fareyle üstüne gelince (yalnızca hover destekli cihazlarda) ve dokununca 3-5 sn duruyor.
- Parça asistanı (2026-12-28, Yakup): müşteri marka/model/parçayı yazar, katalogdan uyan parçalar fiyat ve stokla gösterilir, sohbetten sepete eklenir. Model bilgisi ürün adlarından çıkarılır (canlıda parça bulucu model listesi boş), isteğe bağlı yapay zeka ayıklaması varsayılan kapalı. Ayrıntı: docs/URUN-ASISTANI.md. Dal: feature/urun-asistani.
