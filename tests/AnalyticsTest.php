<?php
declare(strict_types=1);

namespace Sp\Tests;

require_once __DIR__ . '/support/TestGateway.php';

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;
use Sp\Modules\Analytics\Classifier;
use Sp\Modules\Analytics\Ga4Demographics;
use Sp\Modules\Analytics\GeoIp;
use Sp\Tests\Support\TestGateway;

final class AnalyticsTest extends TestCase
{
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';
    private const WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0';
    private const VISITOR = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private function app2(): \Sp\Core\App
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'analytics']);
        $app->events()->on('shop.payment_gateways', function (array $list) {
            $list[] = new TestGateway();
            return $list;
        });
        return $app;
    }

    /** Çerezli ve başlıklı istek. @param array<string, string> $cookies */
    private function visit(string $method, string $path, array $cookies = [], array $server = [], array $post = [], string $body = ''): Response
    {
        if ($method !== 'GET' && !isset($post['_csrf'])) {
            $post['_csrf'] = $this->app->session()->csrfToken();
        }
        [$p, $qs] = array_pad(explode('?', $path, 2), 2, '');
        parse_str($qs, $query);
        return $this->app->handle(new Request($method, $p, $query, $post, $server + ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => self::IPHONE], [], $cookies, $body));
    }

    public function testSourceDeviceAndProvinceDetection(): void
    {
        $s = fn(string $ref, array $q = [], string $ua = '') => Classifier::source($ref, $q, 'supurgeci.com.tr', $ua);
        $this->assertSame(['google', 'organik'], array_values(array_slice($s('https://www.google.com.tr/'), 0, 2)));
        $this->assertSame('reklam', $s('https://www.google.com/', ['gclid' => 'abc'])['medium']);
        $x = $s('https://www.google.com/', ['utm_source' => 'Instagram', 'utm_medium' => 'reels', 'utm_campaign' => 'yilbasi']);
        $this->assertSame(['instagram', 'sosyal', 'yilbasi'], [$x['source'], $x['medium'], $x['campaign']]);
        $this->assertSame('reklam', $s('', ['utm_source' => 'google', 'utm_medium' => 'cpc'])['medium']);
        $this->assertSame('instagram', $s('', [], 'Mozilla/5.0 (iPhone) Instagram 312.0')['source'], 'uygulama içi tarayıcı');
        $this->assertSame('(doğrudan)', $s('https://supurgeci.com.tr/urun/x')['source'], 'kendi sayfası dış kaynak değil');
        $this->assertSame(['gemini', 'yapay-zeka'], array_values(array_slice($s('https://gemini.google.com/app'), 0, 2)));
        $this->assertSame('chatgpt', $s('https://chatgpt.com/')['source']);
        $this->assertSame(['akakçe', 'fiyat-karsilastirma'], array_values(array_slice($s('https://www.akakce.com/robot-supurge.html'), 0, 2)));
        $this->assertSame(['ornek-blog.com', 'yönlendirme'], array_values(array_slice($s('https://ornek-blog.com/yazi'), 0, 2)));
        $this->assertSame('instagram', $s('https://l.instagram.com/', ['fbclid' => 'x'])['source']);

        $this->assertSame(['device' => 'mobil', 'os' => 'iOS', 'browser' => 'Safari'], Classifier::userAgent(self::IPHONE));
        $this->assertSame(['device' => 'masaüstü', 'os' => 'Windows', 'browser' => 'Edge'], Classifier::userAgent(self::WINDOWS));
        $this->assertSame('tablet', Classifier::userAgent('Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 Chrome/120 Safari/537.36')['device']);
        $this->assertSame('Samsung Internet', Classifier::userAgent('Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 SamsungBrowser/24.0 Chrome/117 Mobile Safari/537.36')['browser']);
        $this->assertTrue(Classifier::isBot('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
        $this->assertTrue(Classifier::isBot('facebookexternalhit/1.1'));
        $this->assertFalse(Classifier::isBot(self::IPHONE));

        $this->assertSame('İstanbul', Classifier::province('Istanbul'));
        $this->assertSame('İzmir', Classifier::province('IZMIR'));
        $this->assertSame('Şanlıurfa', Classifier::province('Sanliurfa'));
        $this->assertSame('Mersin', Classifier::province('Icel'));
        $this->assertSame('Çanakkale', Classifier::province('Canakkale Province'));
        $this->assertSame(81, count(Classifier::PROVINCES));
    }

    public function testVisitorJourneyIsRecordedOnlyWithConsent(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $cat = $app->container->get('catalog');
        $pid = $cat->save(['name' => 'Roborock S8 Yan Fırça', 'price' => 250, 'stock' => 10, 'track_stock' => 1, 'active' => 1]);
        $slug = (string) $db->value('SELECT slug FROM products WHERE id = ?', [$pid]);

        // Onay yoksa (çerez yok) hiçbir şey kaydedilmez, ama çerez çubuğu ve betik sayfadadır
        $page = $this->visit('GET', '/', [], ['HTTP_REFERER' => 'https://www.google.com.tr/']);
        $this->assertSame(200, $page->status, mb_substr(strip_tags($page->body), 0, 800));
        $this->assertContains('id="cookie-bar"', $page->body);
        $this->assertContains('/ziyaret/basla', $page->body);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'));

        // Bot sayılmaz
        $this->visit('GET', '/', ['sp_v' => self::VISITOR], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'));

        // Onaylı ziyaretçi: Google'dan, iPhone, Cloudflare il başlıklarıyla
        $c = ['sp_v' => self::VISITOR];
        $cf = ['HTTP_CF_IPCOUNTRY' => 'TR', 'HTTP_CF_REGION' => 'Istanbul', 'HTTP_CF_IPCITY' => 'Kadikoy', 'HTTP_REFERER' => 'https://www.google.com.tr/'];
        $rr = $this->visit('GET', '/?utm_source=google&utm_medium=cpc&utm_campaign=kis-firsati', $c, $cf); $this->assertSame(200, $rr->status, mb_substr(strip_tags($rr->body), 0, 600));
        $__r = $this->visit('GET', '/urun/' . $slug, $c, ['HTTP_REFERER' => 'https://supurgeci.com.tr/']); $this->assertSame(200, $__r->status, (preg_match('/@ [^<]+/', $__r->body, $mm) ? $mm[0] : '') . (preg_match('/<p>([^<]{0,400})/', $__r->body, $m2) ? $m2[1] : ''));
        $__r = $this->visit('GET', '/ara?q=yan+fırça', $c); $this->assertSame(200, $__r->status, (preg_match('/@ [^<]+/', $__r->body, $mm) ? $mm[0] : '') . (preg_match('/<p>([^<]{0,400})/', $__r->body, $m2) ? $m2[1] : ''));
        $this->visit('POST', '/sepet/ekle', $c, [], ['product_id' => (string) $pid, 'qty' => '2']);
        $this->visit('POST', '/favoriler/' . $pid, $c, ['HTTP_ACCEPT' => 'application/json']);   // üye değil: giriş isteniyor
        $__r = $this->visit('GET', '/odeme', $c); $this->assertSame(200, $__r->status, (preg_match('/@ [^<]+/', $__r->body, $mm) ? $mm[0] : '') . (preg_match('/<p>([^<]{0,400})/', $__r->body, $m2) ? $m2[1] : ''));
        $r = $this->visit('POST', '/odeme', $c, [], ['email' => 'ali@test.local', 'bill_same' => '1', 'payment' => 'test', 'accept_terms' => '1',
            'ship' => ['full_name' => 'Ali Veli', 'phone' => '0532 000 00 00', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'address' => 'Deneme Mahallesi Örnek Sokak No 1', 'postcode' => '34000']]);
        $this->assertSame(302, $r->status);
        $order = $db->first('SELECT * FROM orders');
        $this->assertTrue((bool) $order, 'sipariş oluşmalı');

        $s = $db->first('SELECT * FROM visitor_sessions');
        $this->assertSame(1, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'), 'aynı ziyaret');
        $this->assertSame(['google', 'reklam', 'kis-firsati'], [$s['source'], $s['medium'], $s['campaign']]);
        $this->assertSame(['mobil', 'iOS', 'Safari'], [$s['device'], $s['os'], $s['browser']]);
        $this->assertSame(['TR', 'İstanbul', 'Kadikoy'], [$s['country'], $s['region'], $s['city']]);
        $this->assertSame(4, (int) $s['pageviews'], 'ana sayfa, ürün, arama, ödeme');
        $this->assertSame(1, (int) $s['product_views']);
        $this->assertSame(1, (int) $s['cart_adds']);
        $this->assertSame(1, (int) $s['checkout']);
        $this->assertSame((int) $order['id'], (int) $s['order_id']);
        $this->assertSame('/', $s['landing_path']);
        $types = array_column($db->all('SELECT type FROM visitor_events ORDER BY id'), 'type');
        foreach (['page_view', 'view_item', 'search', 'add_to_cart', 'favorite_login', 'begin_checkout', 'order'] as $t) {
            $this->assertTrue(in_array($t, $types, true), "$t olayı yok: " . implode(',', $types));
        }
        $this->assertSame('yan fırça', $db->value("SELECT meta FROM visitor_events WHERE type = 'search'"));
        $this->assertSame(2, (int) $db->value("SELECT qty FROM visitor_events WHERE type = 'add_to_cart'"));
        $this->assertSame(500.0, (float) $db->value("SELECT value FROM visitor_events WHERE type = 'add_to_cart'"));
        $this->assertFalse((bool) $db->value("SELECT COUNT(*) FROM visitor_sessions WHERE region LIKE '%127%'"), 'IP saklanmaz');

        // Ödeme dönüşü (çerezsiz de olsa) siparişin ziyaretine işlenir
        $app->container->get('orders')->markPaid((int) $order['id'], 1, 'TEST-REF');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM visitor_events WHERE type = 'purchase'"));

        // 30 dakikadan uzun aradan sonra yeni ziyaret, "tekrar gelen" olarak
        $db->query('UPDATE visitor_sessions SET last_seen_at = ?', [date('Y-m-d H:i:s', time() - 3600)]);
        $this->visit('GET', '/urun/' . $slug, $c, ['HTTP_USER_AGENT' => self::WINDOWS]);
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'));
        $s2 = $db->first('SELECT * FROM visitor_sessions ORDER BY id DESC');
        $this->assertSame(['(doğrudan)', 'masaüstü', 0], [$s2['source'], $s2['device'], (int) $s2['is_new']]);

        // Raporlar
        $rep = $app->container->get('analytics.reports');
        $tot = $rep->totals(date('Y-m-d'), date('Y-m-d'));
        $this->assertSame(1, (int) $tot['visitors']);
        $this->assertSame(2, (int) $tot['sessions']);
        $this->assertSame(1, (int) $tot['paid'], 'ödenmiş sipariş: ' . json_encode($db->first('SELECT status, payment_status FROM orders')));
        $prod = $rep->products(date('Y-m-d'), date('Y-m-d'));
        $this->assertSame('Roborock S8 Yan Fırça', $prod[0]['name']);
        $this->assertSame(2, (int) $prod[0]['views']);
        $this->assertSame(1, (int) $prod[0]['favorite_login']);
        $this->assertSame(2, (int) $prod[0]['sold']);
        $reg = $rep->breakdown('region', date('Y-m-d'), date('Y-m-d'));
        $this->assertSame('İstanbul', $reg[0]['label'] === '' ? $reg[1]['label'] : $reg[0]['label']);
        $this->assertSame(6, count($rep->funnel($tot)));

        // Panel: tüm sekmeler ve ayrıntı açılır; yönetici gezintisi sayılmaz
        $this->loginAsAdmin();
        foreach (array_keys(\Sp\Modules\Analytics\AdminController::TABS) as $tab) {
            $res = $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=' . $tab);
            $this->assertSame(200, $res->status, "sekme $tab: " . mb_substr(strip_tags($res->body), 0, 300));
        }
        $this->assertContains('Roborock S8 Yan Fırça', $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=urunler')->body);
        $this->assertContains('kis-firsati', $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=kaynak')->body);
        $this->assertContains('Kadikoy', $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=konum')->body);
        $filtered = $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=ziyaretler&cihaz=masa%C3%BCst%C3%BC');
        $this->assertContains('1 ziyaret', $filtered->body);
        $detail = $this->request('GET', '/yonetim/ziyaretci-analizi/ziyaret/' . (int) $s['id']);
        $this->assertSame(200, $detail->status);
        $this->assertContains('Favoriye eklemek istedi', $detail->body);
        $this->assertContains('yan fırça', $detail->body);
        $csv = $this->request('GET', '/yonetim/ziyaretci-analizi/disari-aktar');
        $this->assertContains('kis-firsati', $csv->body);
        $this->assertContains('İstanbul', $csv->body);
        $this->assertContains('Bugün ziyaretçi', $this->request('GET', '/yonetim')->body);
        $before = (int) $db->value('SELECT COUNT(*) FROM visitor_events');
        $this->visit('GET', '/', $c);
        $this->assertSame($before, (int) $db->value('SELECT COUNT(*) FROM visitor_events'), 'yönetici kendi gezintisini saydırmaz');
    }

    public function testConsentBeaconStartsVisitWithLandingInfoAndLeave(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $pid = $app->container->get('catalog')->save(['name' => 'Dreame L10 Filtre', 'price' => 180, 'stock' => 3, 'track_stock' => 1, 'active' => 1]);
        $c = ['sp_v' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'];
        $body = (string) json_encode(['url' => 'http://test.local/urun/x?utm_source=instagram&utm_medium=story', 'ref' => 'https://l.instagram.com/', 'product' => $pid]);
        // başka siteden gelen istek kabul edilmez
        $this->assertSame(204, $this->visit('POST', '/ziyaret/basla', $c, ['HTTP_ORIGIN' => 'https://kotu-site.example'], [], $body)->status);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'));
        // çerezsiz istek kabul edilmez
        $this->visit('POST', '/ziyaret/basla', [], ['HTTP_ORIGIN' => 'http://test.local'], [], $body);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'));

        $this->assertSame(204, $this->visit('POST', '/ziyaret/basla', $c, ['HTTP_ORIGIN' => 'http://test.local'], [], $body)->status);
        $s = $db->first('SELECT * FROM visitor_sessions');
        $this->assertSame(['instagram', 'sosyal', '/urun/x'], [$s['source'], $s['medium'], $s['landing_path']]);
        $this->assertSame(1, (int) $s['product_views']);
        $this->assertSame(1, (int) $s['pageviews']);

        $db->query('UPDATE visitor_sessions SET last_seen_at = ?', [date('Y-m-d H:i:s', time() - 120)]);
        $this->visit('POST', '/ziyaret/ayrildi', $c, ['HTTP_REFERER' => 'http://test.local/sepet'], [], (string) json_encode(['url' => 'http://test.local/sepet']));
        $s = $db->first('SELECT * FROM visitor_sessions');
        $this->assertSame('/sepet', $s['exit_path']);
        $this->assertTrue(strtotime((string) $s['last_seen_at']) >= time() - 5, 'kalma süresi güncellenmeli');

        // Onay istenmeyecek şekilde ayarlanırsa çerezsiz ziyaretçi de sayılır
        $app->settings()->set('analytics.require_consent', '0');
        $page = $this->visit('GET', '/', [], ['HTTP_USER_AGENT' => self::WINDOWS]);
        $this->assertNotContains('id="cookie-bar"', $page->body);
        $this->assertSame(2, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'));

        // Saklama süresi
        $db->query('UPDATE visitor_sessions SET started_at = ?, last_seen_at = ?', [date('Y-m-d H:i:s', time() - 500 * 86400), date('Y-m-d H:i:s', time() - 500 * 86400)]);
        $db->query('UPDATE visitor_events SET created_at = ?', [date('Y-m-d H:i:s', time() - 500 * 86400)]);
        $this->assertTrue($app->container->get('analytics')->prune() > 0);
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM visitor_sessions'));
        $this->assertSame(0, (int) $db->value('SELECT COUNT(*) FROM visitor_events'));
    }

    public function testSingleCookieBarWithMeasurementCodes(): void
    {
        $app = $this->installedApp(['system', 'media', 'catalog', 'storefront', 'shop', 'marketing', 'crm', 'analytics']);
        $app->settings()->set('tracking.ga4', 'G-TEST1234');
        $body = $this->visit('GET', '/')->body;
        $this->assertSame(1, substr_count($body, 'id="cookie-bar"'), 'GA4 çubuğu varken ikinci çubuk çizilmez');
        $this->assertContains('/ziyaret/basla', $body);
        $app->settings()->set('tracking.ga4', '');
        $this->assertSame(1, substr_count($this->visit('GET', '/')->body, 'id="cookie-bar"'), 'ölçüm kodu yokken de onay çubuğu çıkar');
    }

    public function testFavoriteEventForMembers(): void
    {
        $app = $this->app2();
        $db = $app->db();
        $pid = $app->container->get('catalog')->save(['name' => 'Xiaomi Mop', 'price' => 99, 'stock' => 5, 'track_stock' => 1, 'active' => 1]);
        $app->container->get('customers')->register(['email' => 'uye@test.local', 'password' => 'uye-sifre-123', 'first_name' => 'Ayşe', 'last_name' => 'Kaya']);
        $c = ['sp_v' => 'cccccccccccccccccccccccccccccccc'];
        $this->visit('POST', '/hesabim/giris', $c, [], ['email' => 'uye@test.local', 'password' => 'uye-sifre-123']);
        $this->visit('POST', '/favoriler/' . $pid, $c, ['HTTP_ACCEPT' => 'application/json']);
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM visitor_events WHERE type = 'favorite_add' AND product_id = ?", [$pid]));
        $s = $db->first('SELECT * FROM visitor_sessions');
        $this->assertSame(1, (int) $s['favorites']);
        $this->assertTrue((int) $s['customer_id'] > 0, 'üye ile eşleşir');
    }

    public function testGeoDatabaseImportAndLookup(): void
    {
        $app = $this->app2();
        $file = sys_get_temp_dir() . '/dbip-test-' . bin2hex(random_bytes(3)) . '.csv.gz';
        $gz = gzopen($file, 'wb');
        gzwrite($gz, "1.0.0.0,1.0.0.255,OC,AU,Queensland,Brisbane,-27.4,153.0\n"
            . "5.24.0.0,5.24.255.255,AS,TR,Izmir,Bornova,38.4,27.2\n"
            . "78.160.0.0,78.191.255.255,AS,TR,Istanbul,\"Kadıköy\",41.0,29.0\n"
            . "2a02:ff0::,2a02:ff0:ffff:ffff:ffff:ffff:ffff:ffff,AS,TR,Ankara,Cankaya,39.9,32.8\n");
        gzclose($gz);
        $geo = new GeoIp($app);
        $this->assertSame(3, $geo->import($file));
        $this->assertSame(['country' => 'TR', 'region' => 'İzmir', 'city' => 'Bornova'], $geo->lookup('5.24.10.20'));
        $this->assertSame('İstanbul', $geo->lookup('78.170.1.1')['region'] ?? null);
        $this->assertSame('Ankara', $geo->lookup('2a02:ff0:12::1')['region'] ?? null);
        $this->assertSame(null, $geo->lookup('1.0.0.5'), 'Türkiye dışı yüklenmez');
        $this->assertSame(null, $geo->lookup('8.8.8.8'));
        // yeniden yükleme eski partiyi siler
        $this->assertSame(3, $geo->import($file));
        $this->assertSame(3, (int) $app->db()->value('SELECT COUNT(*) FROM geo_ip'));
        @unlink($file);

        // Cloudflare başlığı yoksa ziyaret yerel veritabanından il alır
        $this->visit('GET', '/', ['sp_v' => 'dddddddddddddddddddddddddddddddd'], ['HTTP_CF_CONNECTING_IP' => '5.24.1.1']);
        $this->assertSame('İzmir', $app->db()->value('SELECT region FROM visitor_sessions'));
    }

    public function testGa4DemographicsParsingAndJwt(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $jwt = Ga4Demographics::jwt('svc@proje.iam.gserviceaccount.com', $pem, 1700000000);
        [$h, $c, $sig] = explode('.', $jwt);
        $pub = openssl_pkey_get_details($key)['key'];
        $raw = base64_decode(strtr($sig, '-_', '+/') . str_repeat('=', (4 - strlen($sig) % 4) % 4));
        $this->assertSame(1, openssl_verify($h . '.' . $c, $raw, $pub, OPENSSL_ALGO_SHA256));
        $claim = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
        $this->assertSame('https://www.googleapis.com/auth/analytics.readonly', $claim['scope']);
        $this->assertSame(null, Ga4Demographics::validate((string) json_encode(['type' => 'service_account', 'client_email' => 'svc@x', 'private_key' => $pem])));
        $this->assertTrue(Ga4Demographics::validate('{"type":"user"}') !== null);

        $out = Ga4Demographics::parse(['rows' => [
            ['dimensionValues' => [['value' => '25-34'], ['value' => 'male']], 'metricValues' => [['value' => '40']]],
            ['dimensionValues' => [['value' => '25-34'], ['value' => 'female']], 'metricValues' => [['value' => '20']]],
            ['dimensionValues' => [['value' => '18-24'], ['value' => 'male']], 'metricValues' => [['value' => '10']]],
            ['dimensionValues' => [['value' => '65+'], ['value' => 'unknown']], 'metricValues' => [['value' => '5']]],
        ]]);
        $this->assertSame(75, $out['total']);
        $this->assertSame(['18-24', '25-34', '65 ve üstü'], array_column($out['ages'], 'label'));
        $this->assertSame(['label' => 'Erkek', 'users' => 50], $out['genders'][0]);

        // Panelden bağlantı: gerçek Google çağrısı yerine sahte yanıt
        $app = $this->app2();
        $app->settings()->set('analytics.ga4_property', '123456');
        $app->settings()->setSecret('analytics.ga4_credentials', (string) json_encode(['type' => 'service_account', 'client_email' => 'svc@x', 'private_key' => $pem]));
        $calls = [];
        $app->container->instance('http', new \Sp\Core\Http\Client(function ($m, $url, $hdr, $body) use (&$calls) {
            $calls[] = $url;
            if (str_contains($url, 'oauth2')) {
                return ['status' => 200, 'body' => '{"access_token":"tok"}'];
            }
            return ['status' => 200, 'body' => (string) json_encode(['rows' => [['dimensionValues' => [['value' => '35-44'], ['value' => 'female']], 'metricValues' => [['value' => '12']]]]])];
        }));
        $this->loginAsAdmin();
        $page = $this->request('GET', '/yonetim/ziyaretci-analizi?sekme=yas');
        $this->assertContains('35-44', $page->body);
        $this->assertContains('Kadın', $page->body);
        $this->assertContains('properties/123456:runReport', $calls[1] ?? '');
    }
}
