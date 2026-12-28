# Parça asistanı (ürün asistanı)

Müşteri robotunun markasını, modelini ve aradığı parçayı yazar ("Roborock S7'me hangi yan fırça uyar?"),
asistan katalogdan o modele uyan parçaları fiyat ve stoğuyla gösterir, ürün sohbetten sepete eklenir.

## Nerede görünür

- Mağazanın tüm sayfalarında sol altta **Parça asistanı** düğmesi (ödeme, hesap ve panel sayfaları hariç).
- Ayrı sayfa: `/parca-asistani` (JavaScript kapalıyken de çalışır, menüye ya da slider'a bağlantı verilebilir).
- Çok sonuç varsa "Tümünü gör" → `/parca-asistani/liste?...` listesi.

## Nasıl çalışır

1. Sorudan marka (Roborock, Xiaomi, Dreame…, "Deebot", "Roomba", "Mijia" gibi takma adlar dahil), model ve parça türü
   (yan fırça, ana fırça, filtre, mop, toz torbası, batarya, tekerlek, adaptör, hazne, deterjan, set) ayrılır.
2. Model listesi ürün adlarından çıkarılır: tedarikçi parçaları "Süpürgeci Roborock S7 Robot Süpürge Uyumlu Yan Fırça"
   düzeninde adlandırıyor; marka ile "Uyumlu / Robot / Süpürge / parça adı" arasındaki kelimeler modeldir.
   Parantez içindeki kodlar atılır; "X20+" ile "X20 Plus", "Deebot T9" ile "T9" aynı model sayılır.
   Parça bulucuya (Katalog › Parça bulucu) elle girilen modeller, diğer adları ve eşleştirmeleri de kullanılır.
3. "S7" yazılırsa yalnızca S7 parçaları gelir (S7 MaxV ve S70 gelmez), benzer modeller seçenek olarak sunulur.
   Model birden fazla markada varsa marka, birden fazla sürümü varsa (Dyson V6 Slim / Animal…) sürüm sorulur.
4. Sonuçlar yalnızca katalogdan gelir; stokta olanlar önce, önce fırça/filtre gibi asıl parçalar listelenir.
5. Dizin 10 dakika önbellekte tutulur; ürün eklenip güncellendikçe yenilenir.

## Ayarlar (Sistem › Ayarlar › Parça bulucu)

| Ayar | Varsayılan | Açıklama |
| --- | --- | --- |
| `compat.assistant` | 1 | Asistanı tamamen açar/kapatır (sayfa ve düğme). |
| `compat.assistant_widget` | 1 | Sol alttaki düğme. 0 yapılırsa yalnızca `/parca-asistani` sayfası kalır. |
| `compat.assistant_ai` | 0 | Kurallarla modeli bulunamayan sorularda yapay zekaya marka/model/parça ayıklatır. |

Yapay zeka yalnızca açıkken ve Büyüme › Yapay zeka metinleri ekranında Anthropic anahtarı girilmişse çalışır.
Her çağrı ücretlidir ve aynı ekranın kayıtlarında (ai_logs) görünür. Yapay zeka ürün seçmez; yalnızca
"roborok es yedi" gibi yazımları "Roborock S7" olarak çözer, ürünler yine katalogdan kurallarla bulunur.
Ekrandaki model seçimi (Opus / Sonnet / Haiku) bu çağrılar için de geçerlidir; Haiku en ucuzudur.

## Parça bulucu modellerini doldurma

Katalog › Parça bulucu › **Modelleri ürün adlarından oluştur**: ürün adlarında geçen ve en az 2 parçası olan
modelleri model listesine ekler, ürünleri bağlar. Hiçbir şey silinmez, tekrar basmak yeni bir şey eklemez.
Sonrasında ana sayfadaki "Robotunuza uygun parçayı bulun" seçicisi ve marka sayfalarındaki model düğmeleri dolar.
Bu adım isteğe bağlıdır; asistan model listesi boşken de çalışır.

## Kurulum

Veritabanı güncellemesi gerekmez. Dosyaları yükledikten sonra ana sayfada sol altta düğme görünür.
Cloudflare önbelleği varsa `modules/compat/assets/` dosyaları sürüm parametresiyle (`?v=`) yenilenir.
