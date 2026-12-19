<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Database;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema, Database $db) {
        $schema->create('sliders', function (Blueprint $t) {
            $t->id();
            $t->string('position', 20)->default('hero');   // hero | side | campaign
            $t->string('title', 150);
            $t->string('subtitle', 255);
            $t->string('button_text', 60);
            $t->string('link', 500);
            $t->foreignId('media_id');                     // masaüstü görseli (gerçek fotoğraf)
            $t->foreignId('mobile_media_id');              // mobil görseli (isteğe bağlı)
            $t->string('theme', 10)->default('dark');      // yazı rengi: dark (beyaz yazı) | light
            $t->boolean('show_text')->default(1);           // 0: görselin kendi yazısı var, başlık yalnızca alt metin olur
            $t->integer('sort');
            $t->boolean('active')->default(1);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->timestamps();
        });
        $schema->create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 150)->unique();
            $t->string('title', 190);
            $t->longText('body');
            $t->string('footer_group', 30)->default('kurumsal');   // kurumsal | yardim | (boş: footerda yok)
            $t->integer('sort');
            $t->boolean('active')->default(1);
            $t->string('seo_title', 190);
            $t->string('seo_description', 320);
            $t->integer('legacy_id');
            $t->timestamps();
        });
        $schema->create('home_sections', function (Blueprint $t) {
            $t->id();
            $t->string('type', 30);                        // hero, trust, categories, secondhand, products, brands, banners, why, faq, newsletter
            $t->string('title', 150);
            $t->longText('config');                        // JSON
            $t->integer('sort');
            $t->boolean('active')->default(1);
        });
        $schema->create('faqs', function (Blueprint $t) {
            $t->id();
            $t->string('grp', 60)->default('Siparişler');
            $t->string('question', 255);
            $t->longText('answer');
            $t->integer('sort');
            $t->boolean('active')->default(1);
        });
        $schema->create('newsletter_subscribers', function (Blueprint $t) {
            $t->id();
            $t->string('email', 190)->unique();
            $t->string('ip', 60);
            $t->boolean('active')->default(1);
            $t->dateTime('created_at');
        });

        $now = date('Y-m-d H:i:s');
        $sections = [
            ['hero', 'Ana slider', []],
            ['trust', 'Hizmet şeridi', []],
            ['categories', 'Kategoriler', ['limit' => 8]],
            ['secondhand', 'Robotunu sat', []],
            ['products', 'Ürün vitrini', ['tabs' => ['cok-satan' => 'Çok satanlar', 'yeni' => 'Yeni gelenler', 'firsat' => 'Fırsatlar'], 'limit' => 10]],
            ['banners', 'Kampanya alanı', []],
            ['brands', 'Markalar', []],
            ['products', 'İkinci el robotlar', ['filter' => 'used', 'limit' => 5]],
            ['why', 'Neden Süpürgeci?', []],
            ['faq', 'Sık sorulan sorular', []],
            ['newsletter', 'E-bülten', []],
        ];
        foreach ($sections as $i => [$type, $title, $config]) {
            $db->insert('home_sections', ['type' => $type, 'title' => $title, 'config' => json_encode($config, JSON_UNESCAPED_UNICODE), 'sort' => $i, 'active' => 1]);
        }
        $pages = [
            ['hakkimizda', 'Hakkımızda', 'kurumsal'], ['iletisim', 'İletişim', 'kurumsal'],
            ['mesafeli-satis-sozlesmesi', 'Mesafeli Satış Sözleşmesi', 'yardim'], ['on-bilgilendirme-formu', 'Ön Bilgilendirme Formu', 'yardim'],
            ['gizlilik-ve-kvkk', 'Gizlilik ve KVKK Aydınlatma Metni', 'yardim'], ['iade-ve-degisim', 'İade ve Değişim', 'yardim'],
            ['odeme-ve-kargo', 'Ödeme ve Kargo', 'yardim'], ['cerez-politikasi', 'Çerez Politikası', 'yardim'],
        ];
        foreach ($pages as $i => [$slug, $title, $grp]) {
            $db->insert('pages', ['slug' => $slug, 'title' => $title, 'body' => '', 'footer_group' => $grp, 'sort' => $i, 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        $faqs = [
            ['Ürünler', 'Robotum için doğru parçayı nasıl bulurum?', '<p>Robotunuzun altındaki etikette yazan model adını arama kutusuna yazın ya da menüden markanızı seçin. Emin olamazsanız WhatsApp hattımıza robotunuzun fotoğrafını gönderin, doğru parçayı biz bulalım.</p>'],
            ['Ürünler', 'Parça robotuma uymazsa ne olur?', '<p>Uymazsa ücretsiz değişim garantimiz var. Ürünü kullanmadan geri gönderin, doğru parçayı ek ücret almadan gönderelim.</p>'],
            ['Ürünler', 'İkinci el robotlar nasıl kontrol ediliyor?', '<p>Her ikinci el ilanın kondisyonu, kutu içeriği ve garanti durumu ürün sayfasında belirtilir. Sorunuz olursa WhatsApp hattımızdan bize yazın.</p>'],
            ['Siparişler', 'Siparişim ne zaman kargoya verilir?', '<p>Kargoya veriliş süresi her ürünün sayfasında yazar. Siparişiniz kargoya verildiğinde takip numarası e-postayla gönderilir.</p>'],
            ['Siparişler', 'Hangi ödeme yöntemlerini kullanabilirim?', '<p>Kredi kartı, banka kartı ve havale/EFT ile ödeme yapabilirsiniz. Kart ödemeleri 3D Secure ile korunur.</p>'],
            ['Siparişler', 'Siparişimi nasıl takip ederim?', '<p>Sipariş takip sayfasından sipariş numaranız ve e-posta adresinizle kargo durumunu görebilirsiniz.</p>'],
        ];
        foreach ($faqs as $i => [$g, $q, $a]) {
            $db->insert('faqs', ['grp' => $g, 'question' => $q, 'answer' => $a, 'sort' => $i, 'active' => 1]);
        }
    },
    'down' => function (Schema $schema) {
        foreach (['newsletter_subscribers', 'faqs', 'home_sections', 'pages', 'sliders'] as $t) {
            $schema->drop($t);
        }
    },
];
