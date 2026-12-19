# Süpürgeci mobil uygulaması (Android ve iOS)

Tek kod tabanından Android ve iOS için yerel (native) uygulama: Expo SDK 58, React Native 0.88, TypeScript, expo-router.
Uygulama, sitenin mağaza API'sini kullanır (`/api/app/v1`, `modules/mobileapi`). Ürün, fiyat, stok ve sipariş bilgisi doğrudan siteden gelir;
panelde yaptığınız her değişiklik uygulamada da görünür.

## Ekranlar

- **Ana sayfa:** kampanya slider'ı (panelde mobil görsel varsa o), kategoriler, saatlik fırsat ve geri sayım, çok satanlar, yeni ürünler,
  indirimli ürünler, ikinci el robotlar, Robotunu sat, markalar, WhatsApp destek.
- **Kategoriler**, **ürün listesi** (arama, sıralama, stokta olanlar, sonsuz kaydırma), **ürün detayı** (fotoğraf galerisi, varyant seçimi,
  teknik özellikler, değerlendirmeler, favori, paylaş, benzer ürünler).
- **Parça bul:** marka ve model seçilir, o modele uyan tüm parçalar listelenir.
- **Sepet:** adet, kupon, ücretsiz kargoya kalan tutar. Misafir sepeti üye girişinde hesaba taşınır.
- **Siparişi tamamla:** kayıtlı adres ya da yeni adres, ödeme yöntemi, sözleşme onayı. Ödeme sitenin güvenli ödeme sayfasında
  (PayTR, iyzico ya da banka sanal POS) uygulama içi tarayıcıda alınır; kart bilgisi uygulamaya girmez.
- **Hesabım:** giriş, üyelik (KVKK ve ileti izinleri ayrı ayrı, işaretsiz gelir), siparişlerim, sipariş takibi, favoriler, Süpürgeci puanı, yasal sayfalar.
- **Bildirimler:** sipariş hazırlanınca, kargoya verilince, teslim edilince bildirim (panelde Ayarlar › Mobil uygulama'dan açılır).

Görsel kimlik: beyaz ve açık tonlar, kurumsal mavi `#1d5fd1` ve lacivert `#0b1f3a`, Poppins yazı tipi. Görseli olmayan üründe sahte fotoğraf
gösterilmez, "Görsel yok" yazar.

## Geliştirme ortamında çalıştırma

```bash
cd mobile
npm install
npx expo start
```

`app.json` içindeki `extra.apiUrl` sitenin API adresidir (varsayılan `https://supurgeci.com.tr/api/app/v1`). Test sitesine kurduysanız
(ör. `https://yeni.supurgeci.com.tr/api/app/v1`) önce bunu değiştirin.

Kontroller:

```bash
npm run typecheck                 # TypeScript denetimi
npx expo export --platform android  # JS paketinin derlendiğini doğrular
```

## Mağazalara yükleme

Bunlar sizin hesaplarınızla yapılır:

1. **Expo hesabı** (ücretsiz) açın, `npm install -g eas-cli`, `eas login`, sonra `mobile` klasöründe `eas init`.
   Bu, `app.json`'a proje kimliğini ekler; bildirimler bu kimlikle çalışır.
2. **Android:** Google Play Console hesabı (tek seferlik ücret). `eas build --platform android --profile production`
   ile `.aab` dosyası üretilir, `eas submit --platform android` ile yüklenir. Deneme için `--profile preview` bir `.apk` verir.
3. **iOS:** Apple Developer Program üyeliği (yıllık ücret). `eas build --platform ios --profile production`,
   ardından `eas submit --platform ios`. İmza sertifikalarını EAS sizin yerinize oluşturabilir.
4. Mağaza sayfası için uygulama adı, açıklama, ekran görüntüleri, gizlilik politikası adresi (sitedeki KVKK sayfası) ve destek e-postası gerekir.

Paket kimliği her iki platformda `tr.com.supurgeci.app`. Yayına çıktıktan sonra değiştirilemez; farklı istiyorsanız ilk yüklemeden önce `app.json`'da değiştirin.

## Güncelleme

Uygulama ayarları (`/config`) en düşük sürümü döndürür (panelde Ayarlar › Mobil uygulama). Yeni sürüm yayınladığınızda sürüm numarasını
`app.json`'da artırın; `eas build` ile yeni paket alın.
