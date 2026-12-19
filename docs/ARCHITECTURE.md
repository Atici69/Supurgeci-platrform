# Mimari ve geliştirici kılavuzu

Süpürgeci Platform; Composer, Node ya da derleme adımı gerektirmeyen, PHP 8.1+ ile yazılmış modüler bir e-ticaret yazılımıdır.
Paylaşımlı hostingde (Natro, cPanel) doğrudan çalışır. Kodun tamamı bu depoya aittir; FriSay ya da başka bir yazılımdan kod içermez.

## Katmanlar

```
index.php           tek giriş noktası (.htaccess bütün istekleri buraya yönlendirir)
cron.php            zamanlanmış görevler + iş kuyruğu (cron ile 5 dakikada bir)
bin/console         komut satırı (upgrade, module:*, queue:work, api:key, user:create, routes)
core/               çekirdek: hiçbir modüle bağımlı değildir
modules/<ad>/       bağımsız modüller
themes/<ad>/        vitrin teması (şablonlar ve CSS/JS)
database/migrations çekirdek tabloları
storage/            günlük, önbellek, yüklemeler, yedekler (uploads dışında web'den erişilemez)
```

### Çekirdek (`core/`)

| Bileşen | Görev |
|---|---|
| `App` | Kapsayıcı (container), ayarlar, modülleri yükleme, istek yaşam döngüsü, güvenlik başlıkları |
| `Http/Router`, `Request`, `Response`, `Session`, `Controller` | Yönlendirme, ara katmanlar (`csrf`, `auth`, `perm:x`, `api:kapsam`, `throttle:n,sn`, `nosession`), oturum, flash mesaj |
| `Database/Database`, `Schema`, `Blueprint`, `Migrator` | PDO ile MySQL/MariaDB ve SQLite; şema ve migration'lar |
| `Module/ModuleManager`, `Module` | Modül keşfi, kurma, güncelleme, kapatma, kaldırma; bağımlılık denetimi |
| `Events/EventDispatcher` | `on`, `dispatch` (olay), `filter` (değer zinciri) |
| `Queue/Queue`, `Scheduler` | Parçalı ve kaldığı yerden devam eden işler; zamanlanmış görevler |
| `Api/ApiKeys`, `Webhooks` | REST API anahtarları (kapsamlı, karma ile saklanır), imzalı webhook'lar, SSRF korumalı adres denetimi |
| `Auth/Auth` | Yönetici girişi, roller ve yetkiler, parola karması (password_hash) |
| `Mail/Mailer` | SMTP, `mail()` ya da günlük sürücüsü |
| `Support/*` | Ayarlar (şifreli gizli değerler), önbellek, günlük, işlem kaydı, yedek, yardımcı fonksiyonlar |
| `View/View` | PHP şablonları; `modül::yol` adları, tema şablonu modül şablonunu geçersiz kılabilir |
| `Install/Installer`, `wizard.php` | Kurulum sihirbazı ve sürüm yükseltme |

## Modül yapısı

```
modules/ornek/
  module.json          ad, sürüm, açıklama, bağımlılıklar, yetkiler
  src/Module.php       register(), routes(), install(), uninstall(), adminMenu()
  src/*.php            servisler ve denetleyiciler (Sp\Modules\Ornek\*)
  migrations/*.php     ['up' => fn(Schema $s), 'down' => fn(Schema $s)]
  views/               şablonlar ("ornek::admin/liste")
  assets/              CSS/JS (gerekirse)
```

`module.json` örneği:

```json
{
  "slug": "ornek",
  "name": "Örnek",
  "version": "1.0.0",
  "description": "Ne yaptığı",
  "requires": { "core": ">=0.1.0", "modules": { "catalog": ">=1.0.0" } },
  "permissions": { "ornek.manage": "Örneği yönet" }
}
```

`Module.php` iskeleti:

```php
final class Module extends \Sp\Core\Module\Module
{
    public function register(App $app): void
    {
        $app->container->set('ornek', fn() => new Ornek($app));            // servis
        $app->events()->on('order.paid', fn(array $p) => /* ... */ null);   // olaya abone ol
        $app->scheduler()->every('ornek.gorev', 60, fn() => /* saatlik */ null);
    }

    public function routes(Router $r, App $app): void
    {
        $r->group('/yonetim/ornek', ['auth', 'perm:ornek.manage'], function (Router $r) {
            $r->get('', [AdminController::class, 'index']);
            $r->post('', [AdminController::class, 'save']);
        });
    }

    public function adminMenu(): array
    {
        return [['label' => 'Örnek', 'url' => '/yonetim/ornek', 'icon' => 'box', 'permission' => 'ornek.manage', 'order' => 500, 'group' => 'Katalog']];
    }
}
```

Yeni bir özellik çekirdeği değiştirmeden modül olarak eklenir. Modül klasörünü yükleyip panelde **Sistem › Modüller**'den kurun.
Kapatılan modülün tabloları silinmez; **Kaldır** tabloları da siler (önce yedek alın).

Menü grupları: Satış, Katalog, Kampanyalar, Müşteri iletişimi, Büyüme, Entegrasyonlar, Vitrin, Sistem. Bilinmeyen grup adları sona eklenir.

## Olaylar ve kancalar

Modüller birbirini doğrudan çağırmak yerine olaylarla haberleşir. `dispatch` bildirim, `filter` değer değiştirme içindir.

Sık kullanılanlar:

| Olay | Ne zaman |
|---|---|
| `order.created`, `order.paid`, `order.status_changed`, `order.cancelled`, `order.refunded` | Sipariş yaşam döngüsü |
| `product.updated`, `product.deleted`, `product.deleting`, `product.stock_changed`, `product.price` | Katalog |
| `customer.registered`, `customer.profile_saved`, `consent.given`, `consent.set` | Müşteri ve ileti izinleri |
| `cart.added`, `cart.item_removed`, `shop.cart.discounts`, `shop.cart.shipping` | Sepet ve indirimler |
| `return.requested`, `return.updated` | İade ve değişim |
| `importer.source_types`, `importer.finished` | Ürün aktarımı |
| `shop.payment_gateways`, `shipping.providers`, `invoice.providers`, `marketplace.connectors` | Ödeme, kargo, e-fatura ve pazaryeri sağlayıcıları ekleme |
| `admin.dashboard.cards`, `admin.dashboard.warnings`, `admin.settings.sections` | Panel |
| `storefront.section_types`, `storefront.sitemap_urls`, `storefront.product_tabs`, `storefront.head`, `storefront.body_end` | Vitrin |
| `profit.order_costs` | Kâr-zarar hesabına gider ekleme |

Bütün olay adlarının listesi: `grep -rhoE "(dispatch|filter)\('[a-z_.]+'" core modules`.

## Sağlayıcı eklemek (ödeme, kargo, e-fatura, pazaryeri)

Her sağlayıcı küçük bir arayüzü uygular ve ilgili filtreyle kaydedilir; panelde API alanları ve **Aktif** düğmesi kendiliğinden görünür.

- Ödeme: `Sp\Modules\Shop\Payment\Gateway` → `shop.payment_gateways`
- Banka sanal POS: `Sp\Modules\Bankpos\Gateways\BankGateway` (ödeme yöntemi kodu `bank_{banka}`, ayarlar `pay.bank.{banka}.*`); yeni banka `Banks::all()` listesine eklenir. NestPay ve Garanti 3D Pay Hosting kullanır: kart bankanın sayfasında girilir, dönüş `/odeme/sonuc/bank_{banka}` adresine imzalı POST olarak gelir ve imza tutmazsa sipariş değişmez.
- Kargo: `Sp\Modules\Shipping\Provider` → `shipping.providers`
- E-fatura: `Sp\Modules\Invoice\Provider` → `invoice.providers`
- Pazaryeri: `Sp\Modules\Marketplace\Connector` → `marketplace.connectors`

API belgesi gelmemiş sağlayıcılar "bağlantı bekleniyor" durumunda listelenir ve hiçbir isteği gerçek gibi göstermez.

## REST API

Panelde **Sistem › API ve webhook**'tan kapsamlı anahtar oluşturun (`catalog:read`, `catalog:write`, `orders:read`, `orders:write`).
İstekte `Authorization: Bearer <anahtar>` başlığı gönderilir; anahtar başına hız sınırı uygulanır.

| Yöntem | Adres | Kapsam |
|---|---|---|
| GET | `/api/v1/products`, `/api/v1/products/{id}` | catalog:read |
| POST/PUT/DELETE | `/api/v1/products`, `/api/v1/products/{id}` | catalog:write |
| PUT | `/api/v1/products/{id}/stock`, `/api/v1/products/by-sku/{sku}/stock` | catalog:write |
| GET | `/api/v1/categories`, `/api/v1/brands`, `/api/v1/device-models` | catalog:read |
| PUT | `/api/v1/products/{id}/models` | catalog:write |
| GET | `/api/v1/orders`, `/api/v1/orders/{id}` | orders:read |
| PUT | `/api/v1/orders/{id}/status` | orders:write |
| POST | `/api/v1/imports/{id}/run` | catalog:write |

Webhook'lar sipariş (`order.created`, `order.paid`, `order.status_changed`, `order.cancelled`, `order.refunded`), ürün
(`product.created`, `product.updated`, `product.deleted`, `product.stock_changed`), `customer.registered` ve `return.requested` olaylarında
`X-Supurgeci-Signature: sha256=<hex>` (HMAC-SHA256) imzasıyla gönderilir. Mobil uygulama için müşteri girişi, sepet ve ödeme uçları mobil aşamasında eklenecek.

## Güvenlik ilkeleri

- Bütün formlarda CSRF jetonu; yönetim panelinde rol ve yetki denetimi; giriş denemesi sınırı.
- Bütün SQL'ler parametreli; tablo/sütun adları `ident()` ile.
- Şablonlarda çıktı `e()` ile kaçışlanır; ürün açıklamaları izin listesiyle temizlenir.
- Yüklenen görseller içerik türüne göre denetlenip GD ile yeniden kodlanır (EXIF ve gizli içerik silinir).
- Müşteri dosyaları (robotunu sat, ürün özel alanları) web'den erişilemeyen `storage/private` altında, rastgele adla.
- Gizli ayarlar (API anahtarları, şifreler) `app.key` ile şifreli saklanır; bu anahtar değişirse yeniden girilmeleri gerekir.
- Kart bilgisi sunucuda tutulmaz: PayTR, iyzico ve banka sanal POS'larında ödeme sayfası ödeme kuruluşunundur.
- Güvenlik başlıkları: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, HTTPS'te `Strict-Transport-Security`.

## Testler

```
php tests/run.php                                                       # SQLite, bellek içi
SP_TEST_MYSQL="localhost;test_db;kullanici;sifre" php tests/run.php    # MySQL/MariaDB
php tests/run.php BuybackTest                                           # tek dosya
```

Her test temiz bir kurulumla başlar (`installedApp([...modüller])`). Yeni bir modül için `tests/<Modul>Test.php` ekleyin.
Dış servisler testlerde sahte HTTP istemcisiyle (`$app->container->instance('http', new Client(fn(...) => ...))`) taklit edilir.

## Kod düzeni

- `declare(strict_types=1);` ve tür bildirimleri her dosyada.
- Açıklamalar ve arayüz metinleri Türkçe; müşteriye görünen metinlerde sade dil.
- Çekirdek modüllere, modüller çekirdeğe bağımlıdır; modüller arası bağımlılık `module.json` içinde yazılır.
