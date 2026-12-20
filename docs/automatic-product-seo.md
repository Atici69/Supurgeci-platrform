# Otomatik ürün SEO — güvenli ilk aşama

Bu değişiklik, ürün detay sayfalarında SEO başlığı ve meta açıklamasının otomatik oluşturulmasını sağlar.

## Güvenlik davranışı
- `products.seo_title` doluysa metni korunur ve eksikse başlığa `| Süpürgeci` eklenir.
- `products.seo_description` doluysa metni korunur ve eksikse açıklamaya Süpürgeci doğal biçimde eklenir.
- Yalnızca boş alanlar için ürün adı, marka, model ve kısa açıklamadan deterministik metin üretilir.
- Ürün, fiyat, stok, sipariş veya veritabanı kayıtları değiştirilmez.
- Yeni SEO veritabanı migration'ı veya üçüncü taraf API anahtarı gerekmez.
- Ürün sayfası başlığı ve meta açıklaması, elle girilmiş olsa bile Süpürgeci marka adını taşır; diğer sayfalarda da ortak vitrin şablonu meta açıklamasına site adını ekler.
- Google'ın desteklemediği `meta keywords` etiketi eklenmez; ürün arama ifadeleri gerçek başlık, açıklama, kategori ve ürün içeriğinde doğal biçimde kullanılır.
- Yönetim panelindeki veritabanı güncelleme işlemi migration'lardan önce otomatik SQL yedeği alır; yedek alınamazsa güncelleme başlamaz.
- Anahtar kelime doldurma / gizli metin / Google'ın desteklemediği meta-keywords etiketi eklenmez.

## Etki alanı
`modules/storefront/src/ProductSeo.php` üretim kurallarını içerir.
`modules/storefront/src/StoreController.php` ürün sayfasında elle girilmiş SEO alanlarını koruyup boş alanlarda üreticiyi çağırır.

Bu ilk aşama sayfa görüntülenirken metadata üretir; ürün kayıtlarına toplu yazma yapmaz. 9.648 ürünü veritabanında kalıcı dolduracak toplu işlem ayrıca staging veritabanı yedeği ve kontrollü batch job ile hazırlanmalıdır. Bu nedenle bu değişiklik canlı veritabanına toplu yazma yapmaz.

## Yayın
Bu dal `develop` tabanlıdır. Natro'daki canlı siteye otomatik yayın yapılmaz. Önce PR kontrolü ve test/staging doğrulaması gerekir.
