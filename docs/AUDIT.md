# Aşama 1 — Mevcut Sistem Denetimi (19 Aralık 2026)

Bu rapor supurgeci.com.tr'nin bugünkü durumunu, FriSay bağımlılıklarını, lisans
durumunu ve yeni platforma geçiş için riskleri özetler.

## 1. İncelenen kaynaklar

| Kaynak | Ne bulundu |
|---|---|
| Canlı site (supurgeci.com.tr, 19.12.2026) | FriSay ile çalışıyor (`meta author: FriSay`, `/modules/slider/...` yolları). Cloudflare arkasında. **Katalog boş:** ürün yok, kategori yok, menüde yalnızca "Tüm Ürünler" ve CMS sayfaları (Hakkımızda, Mesafeli Satış, KVKK, İade, Ödeme ve Kargo, İletişim). Araç/şasi içeriği yok. |
| `frisay-3.2.0.zip` (kullanıcının gönderdiği) | FriSay'in genel sürüm paketi. Canlı sitenin dökümü değil: veritabanı yok, `cache/` içinde başka bir mağazanın (E-Oksijen) feed dosyaları var, kimlik bilgisi yok. |
| GitHub `Atici69/supurgecim` (main, 93211bb) | README (ürün gereksinimi/yol haritası) + Otohanem kodundan türetilmiş **bağımsız** bir PHP uygulaması. FriSay kodu içermiyor; canlıya hiç kurulmamış. |

Canlı sunucu dosyalarına, cPanel'e ve canlı veritabanına erişim yok. Bu
yüzden canlı veritabanındaki gerçek kayıt sayıları (müşteri, sipariş, ayar)
doğrulanamadı; geçiş öncesi tam döküm gerekiyor (bkz. §7).

## 2. FriSay 3.2.0 mimari haritası

- **Dil/çatı:** PHP 7.4+, MySQL, Apache `mod_rewrite`, Smarty 5 şablon motoru (src/ altında gömülü), Bootstrap 5 admin.
- **Boyut:** 2.339 dosya, 791 PHP, 366 `.tpl`, 81 modül klasörü, 34 tablo.
- **Çekirdek (`core/`, ~95 sınıf):** Product, Category, Brand, Cart, Order, Customer, Coupon, Cargo, Cms, Seo, SeoRedirect, Schema, Module/ModuleBase, Theme, WebApi, PsWebService, Marketplace*, UpdateChecker/UpdateInstaller, Security, RateLimit, MediaLibrary…
- **Giriş noktaları:** `index.php` (vitrin), `admin/index.php`, `api/*.php` (22 uç), `api/marketplace/*`, `install/`, `upgrade/`, `sitemap.php`, `robots.php`, `rss.php`, `sw.php`.
- **Modüller:** ödeme (iyzico, paytr, paytr-taksit, parampos, esnekpos, kuveytturk, nkolaypay, shopier, paypal, tami, bankwire, cashondelivery), kargo (mngkargo, pttkargo, basitkargo, shipink), pazaryeri (trendyol, hepsiburada, n11, pazarama, pttavm, idefix, farmazon), feed (google-shopping, akakce, fiyattrend), fatura (bifatura, bizimhesap, edm), vitrin (slider, theme4, trust-bar, main-menu, whatsapp…), içe aktarma (xml-import, prestashop-import, export-excel).
- **Dış bağlantılar:** `core/UpdateChecker.php` ve `UpdateInstaller.php` FriSay sunucusundan sürüm kontrolü/güncelleme yapıyor; `core/NewsFeed.php` `frisay.com/rss.xml` okuyor. Otomatik güncelleme, canlı mağazanın kodunu dışarıdan değiştirebilecek bir yol demek.

## 3. FriSay bağımlılık envanteri (canlı site için)

Canlı site tamamen FriSay'e bağlı: vitrin, panel, oturum, sepet, ödeme
modülleri, SEO adresleri ve şablonlar FriSay kodu ve Smarty ile çalışıyor.
Kısmi "bağımlılık temizliği" mümkün değil; doğru yol, veriyi bağımsız
platforma taşıyıp FriSay'i tamamen emekliye ayırmak.

Yeni platformda FriSay'den **hiçbir dosya, sınıf, şablon veya SQL**
kullanılmayacak. Yalnızca veri (ürün, kategori, marka, görsel, müşteri,
sipariş, CMS sayfası, ayar) taşıma betiğiyle okunacak.

## 4. Lisans durumu

| Bileşen | Lisans | Sonuç |
|---|---|---|
| FriSay / FShop (`github.com/bera65/frisay`) | Depoda LICENSE dosyası yok; README yalnızca "Open source — see the repository for license terms" diyor. | Açık bir lisans olmadığından kod "tüm hakları saklı" sayılmalı. **FriSay kodu kopyalanmayacak, uyarlanmayacak.** Yeni kod sıfırdan yazılıyor. |
| Smarty 5 (FriSay içinde) | LGPL-3.0 | Yeni platformda kullanılmıyor. |
| SimpleXLSX (FriSay içinde) | MIT | Yeni platformda kullanılmıyor; Excel/CSV okuma kendi kodumuzla. |
| Depodaki mevcut uygulama (`app/`, `views/`) | Kullanıcının kendi kodu (Otohanem'den türetilmiş, Claude ile yazılmış) | Serbestçe yeniden kullanılabilir. |

## 5. Depodaki mevcut uygulamanın durumu

Güçlü yanlar (yeni platforma taşınacak fikirler):
- PDO + hazırlanmış sorgular, `password_hash`, CSRF, HTML temizleme.
- XML tedarikçi içe aktarma, Robogil sitesinden ürün çekme (`site_import.php`), fiyat kuralları (%40 kâr), fiyat kilidi.
- iyzico / PayTR / Sipay ödeme akışları, Google ürün feed'i, ikinci el robot teklif formu (`/robotunu-sat`).

Zayıf yanlar (yeni mimariyle çözülecek):
- Prosedürel tek dosyalar (`app/admin.php` 80 KB, `index.php` 25 KB `switch`): modül sistemi, olay altyapısı, API, rol/izin, migration, test yok.
- Otohanem kalıntıları: `product_fits` (araç uyumluluğu) tablosu, `oem` alanı, `/arac`, `/api/modeller` rotaları, `otohanem` oturum adı ve User-Agent, 12 dosyada araç/şasi referansı.
- Varyant, yorum, favori, iade/iptal, kargo takibi, rol/izin, işlem kaydı, kuyruk yok.
- XML içe aktarma tek web isteğinde çalışıyor (büyük katalogda zaman aşımı riski).
- Depoda 0 baytlık `supurgeci-tum-katalog-40pct.zip` var (boş dosya).

## 6. Veri sözlüğü ve taşıma eşlemesi (FriSay → yeni platform)

| FriSay tablosu | Önemli alanlar | Yeni tablo |
|---|---|---|
| `products` | id_product, id_category, id_brand, id_supplier, product_name, product_link, short_description, description, meta_title, meta_description, price, old_price, cost, vat, stock, stock_code, barcode, desi, active | `products` (+ `legacy_id`) |
| `product_category` | id_product, id_category | `product_categories` |
| `images` | id_image, id_product, cover | `product_images` |
| `product_option_groups` (+ varyasyon tabloları) | grup adı, zorunlu, sıra | `product_variants`, `variant_options` |
| `categories` | id_category, id_parent, category_name, category_link, meta_*, active | `categories` |
| `brands` | id_brand, brand_name, brand_link, meta_*, active | `brands` |
| `suppliers` | | `suppliers` |
| `users`, `user_addresses`, `customer_groups` | user_full_name, email, phone, password (hash), google_id, active | `customers`, `customer_addresses` (parola hash'i korunur; uyumsuzsa ilk girişte sıfırlama) |
| `admins` | | `users` + roller (parolalar yeniden belirlenir) |
| `orders`, `order_detail` | reference, status, ödeme, kargo, adres, tutarlar, kalemler | `orders`, `order_items` |
| `coupons` | code, discount_type, discount_value, min_cart, max_uses… | `coupons` |
| `cms_pages`, `cms_lang` | slug, başlık, içerik | `pages` |
| `cargo_companies`, `cargo_rates` | | `shipping_methods`, `shipping_rates` |
| `return_requests`, `cancel_requests` | | `returns` |
| `favorites`, `contact_messages` | | `favorites`, `messages` |
| `settings` (title/value) | ödeme anahtarları, site adı, SEO | `settings` (yalnızca seçili anahtarlar, gizli değerler şifreli) |
| (SEO) | product_link / category_link / cms slug | `redirects`: eski FriSay adresi → yeni adres, 301 |

Canlı katalog boş olduğu için ürün taşıma riski düşük. Asıl korunacaklar:
CMS sayfaları (yasal metinler), ayarlar (ödeme/kargo anahtarları), varsa
müşteri ve sipariş kayıtları ve SEO adresleri.

## 7. Geçiş için gerekenler (kullanıcıdan)

Canlıya dokunmadan önce, Aşama 6'dan önce:
1. cPanel → Yedekleme'den `supurgeci.com.tr` klasörünün tam dosya yedeği.
2. phpMyAdmin → Dışa Aktar ile FriSay veritabanının tam SQL dökümü.
3. Test için bir alt alan adı (ör. `yeni.supurgeci.com.tr`) ve boş bir MySQL veritabanı.

## 8. Risk listesi

| Risk | Etki | Önlem |
|---|---|---|
| FriSay'in otomatik güncellemesi geçiş sırasında canlı kodu değiştirir | Orta | Geçiş tamamlanana kadar panelden otomatik güncellemeyi kapatmak; yedek. |
| Canlı DB'de bilinmeyen müşteri/sipariş verisi | Orta | Tam döküm, taşıma sonrası sayım karşılaştırma raporu. |
| SEO adresi kaybı | Düşük (katalog boş) | Eski adres → yeni adres 301 tablosu, site haritası. |
| Parola hash uyumsuzluğu | Düşük | `password_verify` uyumluysa korunur; değilse "şifre belirle" e-postası. |
| Robogil sitesinden çekmede yapı değişikliği | Orta | Çekici modül, hatalı ürün raporu, ön izleme modu. |
| Natro paylaşımlı hostingde uzun işlemler | Orta | Kuyruk + cron, parçalı ve kaldığı yerden devam eden işler. |

## 9. Karar

1. Yeni platform ayrı depoda, `Atici69/Supurgeci-platrform`, sıfırdan yazılan modüler çekirdekle geliştiriliyor (kullanıcının tercihi, 19.12.2026).
2. Eski `Atici69/supurgecim` deposu olduğu gibi kalır; oradaki Robogil çekme, fiyat kuralı ve ödeme akışları yeni modüllere fikir olarak taşınır (kod kullanıcının kendisine ait).
3. FriSay yalnızca veri kaynağı olarak okunacak (taşıma modülü), kodu kullanılmayacak.
4. Canlı sitenin dosya ve veritabanı yedeği gelene kadar taşıma betiği FriSay 3.2.0 şemasına göre yazılır ve test verisiyle denenir.
