<?php
declare(strict_types=1);

use Sp\Core\Database\Blueprint;
use Sp\Core\Database\Schema;

return [
    'up' => function (Schema $schema) {
        $schema->create('bb_brands', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('slug', 100)->unique();
            $t->boolean('active')->default(1);
            $t->integer('sort');
            $t->timestamps();
        });
        $schema->create('bb_models', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id');
            $t->string('name', 120);
            $t->integer('release_year');                  // 0: bilinmiyor
            $t->decimal('new_price');                     // sıfır fiyatı (TL), 0: girilmemiş
            $t->string('price_source', 190);              // fiyatın alındığı yer (ör. marka sitesi, mağaza)
            $t->date('price_date')->nullable();           // fiyatın kontrol edildiği gün
            $t->boolean('active')->default(1);
            $t->integer('sort');
            $t->timestamps();
        });
        $schema->create('bb_requests', function (Blueprint $t) {
            $t->id();
            $t->string('token', 48)->unique();
            $t->foreignId('model_id');
            $t->string('brand_text', 80);                 // listede yoksa müşterinin yazdığı
            $t->string('model_text', 120);
            $t->string('condition_code', 20);
            $t->text('options');                          // JSON: seçilen durum seçenekleri
            $t->text('note');
            $t->decimal('new_price_at');                  // teklif anındaki sıfır fiyatı
            $t->decimal('offer_min');
            $t->decimal('offer_max');
            $t->decimal('final_price');                   // inceleme sonrası net teklif
            $t->string('status', 20)->default('new');     // new | offered | accepted | received | inspected | paid | rejected | cancelled
            $t->string('name', 120);
            $t->string('email', 190);
            $t->string('phone', 30);
            $t->string('city', 60);
            $t->foreignId('customer_id');
            $t->text('admin_note');
            $t->string('ip', 45);
            $t->timestamps();
        });
        $schema->create('bb_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id');
            $t->string('kind', 10);                       // photo | video
            $t->string('path', 120);                      // storage/private altında, rastgele ad
            $t->integer('size');
            $t->string('original_name', 190);
            $t->dateTime('created_at')->nullable();
        });
    },
    'down' => function (Schema $schema) {
        foreach (['bb_files', 'bb_requests', 'bb_models', 'bb_brands'] as $t) {
            $schema->drop($t);
        }
    },
];
