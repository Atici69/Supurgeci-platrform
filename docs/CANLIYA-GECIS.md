# Canlıya geçiş planı (supurgeci.com.tr)

Mevcut sitede FriSay kurulu ve içinde satış verisi yok; yeni sistem temiz bir veritabanıyla kurulacak.
Bu adımları bir kişi yapar, aşağıdaki yedek ve geri dönüş adımları atlanmaz.

## Hazırlık (canlıya dokunmadan)

1. Test alt alan adı açın (cPanel › Domains, ör. `yeni.supurgeci.com.tr`) ve [KURULUM.md](KURULUM.md) adımlarıyla oraya kurun (`env` = `staging`).
2. Test sitesinde şunları deneyin:
   - Robogil/XML aktarımıyla ürünler, görseller, kategoriler ve fiyatlar
   - PayTR ve iyzico **test modunda** üye ve misafir siparişi, başarısız ödeme
   - Sipariş durumu değiştirme, kargo takip numarası, müşteriye giden e-postalar
   - İade talebi, kupon, robotunu sat formu
   - Telefonda ve bilgisayarda ana sayfa, kategori, ürün, sepet, ödeme
3. Yasal sayfaları, iletişim bilgilerini ve ETBİS kodunu girin.

## Geçiş günü

1. **Eski sitenin yedeği:** cPanel › File Manager › `supurgeci.com.tr` klasörünü sıkıştırıp indirin; phpMyAdmin › eski veritabanı › **Dışa Aktar**.
2. **Eski klasörü kenara alın:** `supurgeci.com.tr` klasörünün adını `supurgeci.com.tr-eski` yapın, aynı adla boş bir klasör açın.
3. **Yeni sistemi kurun:** zip'i yeni klasöre açın, kurulum sihirbazını `https://www.supurgeci.com.tr` adresiyle çalıştırın (yeni, boş veritabanı).
   Test sitesinde yaptığınız ayarları tekrar girin ya da test sitesinin veritabanı yedeğini içe aktarıp `app.url` değerini canlı adrese çevirin.
4. Cron komutunu yeni klasörün yoluna göre güncelleyin.
5. PayTR ve iyzico'yu **canlı moda** alın; bildirim (callback) adreslerini ödeme kuruluşlarının panelinde canlı adresle güncelleyin.
6. Gerçek kartla küçük bir sipariş verip iade edin.
7. Google Search Console'a yeni site haritasını (`/sitemap.xml`) bildirin; Merchant Center'a ürün feed'ini (`/feed/google.xml`) ekleyin.

## Geri dönüş

Bir şey ters giderse, birkaç dakikada eski hale dönülür:

1. Yeni klasörün adını `supurgeci.com.tr-yeni`, `supurgeci.com.tr-eski` klasörünün adını `supurgeci.com.tr` yapın.
2. Eski sitenin veritabanına dokunulmadığı için başka bir şey gerekmez. Eski veritabanı silindiyse indirdiğiniz yedeği phpMyAdmin'den içe aktarın.

Eski klasörü ve eski veritabanını, yeni site en az iki hafta sorunsuz çalışmadan silmeyin.
