<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        // Ziyaret (oturum): aynı ziyaretçinin 30 dakikadan kısa aralıklarla gezdiği sayfalar tek ziyarettir.
        // IP adresi saklanmaz; yalnızca IP'den çıkarılan il / ilçe yazılır.
        $schema->create('visitor_sessions', function (Blueprint $t) {
            $t->id();
            $t->string('visitor_id', 32)->index();        // tarayıcıdaki rastgele kimlik (sp_v çerezi)
            $t->foreignId('customer_id');                 // üye girişi yapmışsa
            $t->dateTime('started_at');
            $t->dateTime('last_seen_at');
            $t->string('landing_path', 190);
            $t->string('exit_path', 190);
            $t->string('referrer_host', 120);
            $t->string('source', 60);                     // google, instagram, (doğrudan) ...
            $t->string('medium', 30);                     // organik, reklam, sosyal, yönlendirme, doğrudan, e-posta, yapay-zeka
            $t->string('campaign', 120);
            $t->string('term', 120);
            $t->string('device', 12);                     // mobil, tablet, masaüstü
            $t->string('os', 20);
            $t->string('browser', 30);
            $t->string('country', 2);
            $t->string('region', 80);                     // il
            $t->string('city', 80);                       // ilçe / şehir
            $t->boolean('is_new');
            $t->integer('pageviews');
            $t->integer('product_views');
            $t->integer('cart_adds');
            $t->integer('favorites');
            $t->boolean('checkout');
            $t->foreignId('order_id');
            $t->decimal('revenue');
            $t->addIndex(['started_at']);
        });
        $schema->create('visitor_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id');
            $t->string('type', 20);                       // page_view, view_item, add_to_cart, remove_from_cart, favorite_add, favorite_remove, favorite_login, search, begin_checkout, purchase
            $t->string('path', 190);
            $t->foreignId('product_id');
            $t->integer('qty');
            $t->decimal('value');
            $t->string('meta', 120);                      // arama sözcüğü, sipariş numarası
            $t->dateTime('created_at');
            $t->addIndex(['type', 'created_at']);
        });
        // IP -> il eşlemesi (isteğe bağlı, DB-IP Lite'tan yalnızca Türkiye satırları). Adresler 32 haneli onaltılık metin (IPv6 biçimi) olarak tutulur.
        $schema->create('geo_ip', function (Blueprint $t) {
            $t->id();
            $t->integer('batch');
            $t->string('ip_from', 32);
            $t->string('ip_to', 32);
            $t->string('country', 2);
            $t->string('region', 80);
            $t->string('city', 80);
            $t->addIndex(['batch', 'ip_from']);
        });
    },
    'down' => function (Schema $schema) {
        $schema->drop('geo_ip');
        $schema->drop('visitor_events');
        $schema->drop('visitor_sessions');
    },
];
